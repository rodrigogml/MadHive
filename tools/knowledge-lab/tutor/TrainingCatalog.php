<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use BigHeads\Executor\Exception\CatalogError;
use BigHeads\Executor\SpecialistCatalog;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Congela um único pacote público por catálogo. O controlador guarda o identificador e a
 * revisão fora da pasta entregue ao BigHeads e decide qual cópia retomar em cada etapa.
 */
final readonly class TrainingCatalog
{
    private function __construct(private string $path, private string $revision) {}

    /**
     * Copia os contratos declarados e as referências Markdown indicadas pelo especialista.
     *
     * @throws CatalogError Se o BigHeads não reconhecer o pacote.
     * @throws UnexpectedValueException Se houver redirecionamento, referência inválida ou sobreposição com a origem.
     * @throws RuntimeException Se a área privada não puder receber a cópia.
     */
    public static function create(string $privateRoot, string $sourcePackage): self
    {
        $package = self::directory($sourcePackage);
        $specialist = (new SpecialistCatalog)->loadDirectory($package);
        $names = ['specialist.toml', 'specialist.md', 'output-schema.json'];
        foreach ($specialist->works as $work) {
            $names[] = "input-schema.{$work->id}.json";
        }
        $references = self::references($specialist->instructions);
        if ($references) {
            self::directory($package.'/references');
        }
        $files = [];
        foreach ([...$names, ...$references] as $name) {
            $files[$name] = self::read($package.'/'.$name);
        }

        return self::write(self::directory($privateRoot, $package), $specialist->id, $files);
    }

    /**
     * @throws InvalidArgumentException Se o identificador não for o de uma cópia.
     * @throws UnexpectedValueException Se a cópia tiver desaparecido ou divergir do registro da aula.
     */
    public static function resume(string $privateRoot, string $id, string $expectedRevision): self
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            throw new InvalidArgumentException('Identificador de cópia inválido.');
        }
        $copy = new self(self::directory($privateRoot).DIRECTORY_SEPARATOR.$id, $expectedRevision);
        $copy->verify();

        return $copy;
    }

    public function id(): string
    {
        return basename($this->path);
    }

    /** @throws UnexpectedValueException Se o catálogo a entregar ao executor não corresponder à revisão. */
    public function catalog(): string
    {
        $this->verify();

        return $this->path;
    }

    /** @throws UnexpectedValueException Se algum arquivo da cópia tiver sido alterado. */
    public function revision(): string
    {
        $this->verify();

        return $this->revision;
    }

    /** @throws UnexpectedValueException Se a cópia não corresponder à revisão. */
    public function instructions(): string
    {
        [, $files] = $this->verify();

        return $files['specialist.md'];
    }

    /**
     * Gera uma nova cópia com uma única substituição literal em specialist.md.
     *
     * @throws InvalidArgumentException Se o trecho for ausente, ambíguo, inalterado ou produzir instruções inválidas.
     * @throws UnexpectedValueException Se houver revisão desatualizada, cópia adulterada ou referência fora do pacote.
     * @throws RuntimeException Se a candidata não puder ser gravada.
     */
    public function revise(string $expectedRevision, string $before, string $after): self
    {
        if (! hash_equals($this->revision, $expectedRevision)) {
            throw new UnexpectedValueException('A edição não corresponde à revisão de origem.');
        }
        [$specialist, $files] = $this->verify();
        $text = $files['specialist.md'];
        $offset = strpos($text, $before);
        if (! preg_match('/\S/u', $before) || $before === $after || $offset === false || $offset !== strrpos($text, $before)) {
            throw new InvalidArgumentException('Indique um único trecho literal das instruções e uma mudança efetiva.');
        }
        if (! preg_match('/\S/u', $after) || str_contains($after, "\0") || str_contains($after, "\xef\xbb\xbf")) {
            throw new InvalidArgumentException('A edição precisa preservar instruções não vazias em UTF-8.');
        }
        $files['specialist.md'] = substr_replace($text, $after, $offset, strlen($before));
        if (array_diff(self::references($files['specialist.md']), array_keys($files))) {
            throw new UnexpectedValueException('A edição depende de uma referência ausente na cópia.');
        }

        return self::write(dirname($this->path), $specialist, $files);
    }

    /** @return array{string, array<string, string>} Apenas os bytes conferidos podem servir de base à próxima edição. */
    private function verify(): array
    {
        $packages = self::entries(self::directory($this->path));
        if (count($packages) !== 1 || ! preg_match('/\A[a-z0-9][a-z0-9_-]*\z/', $packages[0])) {
            throw new UnexpectedValueException('O catálogo da aula deve conter um único especialista.');
        }
        $specialist = $packages[0];
        $package = $this->path.'/'.$specialist;
        $files = [];
        foreach (self::entries($package) as $name) {
            if ($name === 'references') {
                $references = self::entries($package.'/references');
                if (! $references) {
                    throw new UnexpectedValueException('Diretório de referências vazio na cópia.');
                }
                foreach ($references as $reference) {
                    $files['references/'.$reference] = self::read($package.'/references/'.$reference);
                }
            } else {
                $files[$name] = self::read($package.'/'.$name);
            }
        }
        if (! hash_equals($this->revision, self::digest($specialist, $files))) {
            throw new UnexpectedValueException('A cópia do especialista diverge da revisão registrada na aula.');
        }

        return [$specialist, $files];
    }

    private static function digest(string $specialist, array $files): string
    {
        ksort($files, SORT_STRING);

        return hash('sha256', serialize([$specialist, $files]));
    }

    /** Uma referência pode ter âncora e servir a mais de um trabalho. */
    private static function references(string $instructions): array
    {
        preg_match_all('~\]\((?:\./)?(references/[^)#]+)(?:#[^)]*)?\)~', $instructions, $links);
        $references = array_unique($links[1]);
        foreach ($references as $name) {
            if (! preg_match('~\Areferences/[a-zA-Z0-9][a-zA-Z0-9._-]*\.md\z~', $name)) {
                throw new UnexpectedValueException('A referência deve indicar um arquivo Markdown direto em references/.');
            }
        }

        return $references;
    }

    private static function write(string $root, string $specialist, array $files): self
    {
        $path = $root.DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));
        self::makeDirectory($path);
        try {
            $package = $path.'/'.$specialist;
            self::makeDirectory($package);
            if (array_any(array_keys($files), static fn ($name) => str_starts_with($name, 'references/'))) {
                self::makeDirectory($package.'/references');
            }
            foreach ($files as $name => $contents) {
                $handle = @fopen($package.'/'.$name, 'xb');
                if (! $handle) {
                    throw new RuntimeException('Falha ao reservar um arquivo de treinamento.');
                }
                try {
                    if (fwrite($handle, $contents) !== strlen($contents)) {
                        throw new RuntimeException('Falha ao gravar o pacote de treinamento.');
                    }
                } finally {
                    fclose($handle);
                }
            }

            return self::resume($root, basename($path), self::digest($specialist, $files));
        } catch (Throwable $error) {
            (new Filesystem)->deleteDirectory($path);
            throw $error;
        }
    }

    private static function read(string $path): string
    {
        $stat = @lstat($path);
        if (! $stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1 || ($data = @file_get_contents($path)) === false) {
            throw new UnexpectedValueException('O catálogo exige arquivos regulares, legíveis e sem vínculos.');
        }

        return $data;
    }

    private static function entries(string $path): array
    {
        self::checkDirectory($path);
        $entries = @scandir($path);
        if ($entries === false) {
            throw new UnexpectedValueException('Não foi possível conferir o catálogo de treinamento.');
        }

        return array_values(array_diff($entries, ['.', '..']));
    }

    /** Antes de criar a área privada, verifica os ancestrais existentes, inclusive junções do Windows. */
    private static function directory(string $path, ?string $outside = null): string
    {
        clearstatcache(true);
        $path = rtrim($path, '/\\');
        $local = PHP_OS_FAMILY === 'Windows' && preg_match('~^[A-Za-z]:[\\\\/]~', $path) ? substr($path, 2) : $path;
        if (trim($path) === '' || str_contains($path, "\0") || str_contains($local, ':') || preg_match('~^[\\\\/]{2}~', $local)) {
            throw new UnexpectedValueException('Informe uma pasta local para o treinamento.');
        }
        $missing = [];
        while ($outside !== null && ! @lstat($path)) {
            if (dirname($path) === $path || in_array(basename($path), ['.', '..'], true)) {
                throw new UnexpectedValueException('Caminho inválido para a área privada.');
            }
            array_unshift($missing, basename($path));
            $path = dirname($path);
        }
        for ($part = $path; dirname($part) !== $part; $part = dirname($part)) {
            self::checkDirectory($part);
        }
        $root = realpath($path) ?: throw new UnexpectedValueException('Pasta de treinamento indisponível.');
        if ($outside !== null && str_starts_with(mb_strtolower($root.DIRECTORY_SEPARATOR), mb_strtolower($outside.DIRECTORY_SEPARATOR))) {
            throw new UnexpectedValueException('A aula não pode gravar dentro do pacote de origem.');
        }
        foreach ($missing as $name) {
            $root .= DIRECTORY_SEPARATOR.$name;
            self::makeDirectory($root);
        }

        return $root;
    }

    private static function checkDirectory(string $path): void
    {
        $stat = @lstat($path);
        if (! $stat || ($stat['mode'] & 0170000) !== 0040000) {
            throw new UnexpectedValueException('A pasta de treinamento deve existir e não pode ser um vínculo.');
        }
    }

    private static function makeDirectory(string $path): void
    {
        if (! @mkdir($path, 0700)) {
            throw new RuntimeException('Não foi possível reservar uma pasta exclusiva para o treinamento.');
        }
    }
}
