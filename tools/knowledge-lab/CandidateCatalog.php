<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Knowledge\Service\DefinitionFiles;
use App\Knowledge\Service\KnowledgeCatalog;
use FilesystemIterator;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use RuntimeException;
use UnexpectedValueException;

/** Avalia uma revisão experimental de um cartão na cópia privada da base, sem publicar. */
final readonly class CandidateCatalog
{
    private const FIELDS = ['question', 'probes', 'sufficiency', 'intent', 'recommendation'];

    public function __construct(private string $root = __DIR__.'/../../definitions') {}

    /**
     * A operação recebe a raiz temporária das definições, válida apenas durante a chamada.
     *
     * @param  array  $original  Cartão completo da revisão corporativa usada pela curadoria.
     * @param  array  $changes  Substituições integrais de campos editoriais do cartão.
     *
     * @throws InvalidArgumentException Se a mudança for vazia, inválida ou extrapolar o cartão.
     * @throws UnexpectedValueException Se a base estiver inconsistente ou a referência estiver desatualizada.
     * @throws RuntimeException Se o diretório temporário não puder ser preparado ou descartado.
     */
    public function evaluate(string $cardId, array $original, array $changes, callable $operation): mixed
    {
        if (! $changes || array_diff(array_keys($changes), self::FIELDS) || array_replace($original, $changes) === $original) {
            throw new InvalidArgumentException('Proponha uma mudança efetiva apenas nos campos editoriais permitidos.');
        }
        foreach ($changes as $key => $value) {
            $texts = in_array($key, ['probes', 'sufficiency'], true) ? $value : [$value];
            if (! is_array($texts) || ! array_all($texts, static fn ($text) => is_string($text)
                && mb_check_encoding($text, 'UTF-8') && ! str_contains($text, "\0") && mb_trim($text) !== '')) {
                throw new InvalidArgumentException("Verifique os textos de $key.");
            }
        }

        $source = realpath($this->root);
        if ($this->root === '' || ! $source || ! is_file($source.'/knowledge.json') || is_link(rtrim($this->root, '/\\'))) {
            throw new UnexpectedValueException('A pasta de definições corporativas está indisponível.');
        }
        $copy = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh-candidate-'.bin2hex(random_bytes(16));
        if (! mkdir($copy, 0700)) {
            throw new RuntimeException('Não foi possível reservar a pasta da candidata.');
        }

        try {
            $this->copy($source, $copy, realpath($copy) ?: throw new RuntimeException('Pasta temporária indisponível.'));
            $this->apply($copy, $cardId, $original, $changes);

            return $operation($copy);
        } finally {
            (new Filesystem)->deleteDirectory($copy);
            if (file_exists($copy)) {
                throw new RuntimeException('Não foi possível descartar a pasta da candidata.');
            }
        }
    }

    private function apply(string $copy, string $cardId, array $original, array $changes): void
    {
        $catalog = new KnowledgeCatalog($copy);
        $before = $catalog->read();
        if ($before['warnings']) {
            throw new UnexpectedValueException('Resolva os alertas do catálogo antes do ensaio.');
        }
        $modules = $before['modules'];
        foreach ($modules as $i => $module) {
            $index = array_search($cardId, array_column($module['cards'], 'id'), true);
            if ($index === false) {
                continue;
            }
            if ($module['cards'][$index] !== $original) {
                throw new UnexpectedValueException('O cartão original mudou desde a proposta.');
            }
            $modules[$i]['cards'][$index] = array_replace($original, $changes);
            $file = 'cards/'.$module['id'].'.json';
            $content = isset($original['answer']) ? $modules[$i]['cards'][$index] : $modules[$i];
            $json = json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
            (new DefinitionFiles($copy))->parse($file, 'module', $json);
            if (file_put_contents($copy.'/'.$file, $json) !== strlen($json)) {
                throw new RuntimeException('Não foi possível preparar o módulo candidato.');
            }
            $after = $catalog->read();
            if ($after['warnings'] || $after['modules'] !== $modules) {
                throw new UnexpectedValueException('A revisão candidata diverge do recorte autorizado.');
            }

            return;
        }

        throw new UnexpectedValueException('O cartão indicado não existe na base corporativa.');
    }

    /** Não seguir links nem incluir o próprio ensaio se o temporário estiver dentro da origem. */
    private function copy(string $source, string $target, string $root): void
    {
        foreach (new FilesystemIterator($source) as $item) {
            if ($item->isLink() || $item->getRealPath() === $root) {
                throw new UnexpectedValueException('A cópia exige uma árvore de definições sem links ou ciclos.');
            }
            $destination = $target.DIRECTORY_SEPARATOR.$item->getFilename();
            if ($item->isDir() && mkdir($destination, 0700)) {
                $this->copy($item->getPathname(), $destination, $root);
            } elseif (! $item->isFile() || ! copy($item->getPathname(), $destination)) {
                throw new RuntimeException('Não foi possível copiar a base de conhecimento.');
            }
        }
    }
}
