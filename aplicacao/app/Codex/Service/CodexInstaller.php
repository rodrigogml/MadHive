<?php

declare(strict_types=1);

namespace App\Codex\Service;

use App\Codex\Installer\WindowsCodexPackage;
use Closure;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Throwable;

/**
 * A versão inicial identifica a instalação gerenciada. Atualizações substituem
 * o pacote nessa mesma pasta, preservando o caminho escolhido pelo operador.
 */
final readonly class CodexInstaller
{
    private const string VERSION = '/\A(?:0|[1-9][0-9]{0,5})(?:\.(?:0|[1-9][0-9]{0,5})){2}\z/';

    private const string MARKER = '.madhive-version';

    public function __construct(
        private WindowsCodexPackage $package = new WindowsCodexPackage,
        private ?string $localAppData = null,
    ) {}

    /**
     * @throws RuntimeException Se a consulta falhar ou a versão publicada não for estável.
     */
    public function latest(): string
    {
        return $this->temporary(function (string $work): string {
            $version = json_decode($this->package->npm(['view', '@openai/codex@latest', 'version', '--json'], $work));
            if (! is_string($version) || ! preg_match(self::VERSION, $version)) {
                throw new RuntimeException('O npm não informou uma versão estável do Codex CLI.');
            }

            return $version;
        });
    }

    /**
     * Instala a versão já confirmada pelo operador. Preserva versões anteriores
     * e recusa substituir uma pasta existente com conteúdo inválido.
     *
     * @param  ?Closure(string):void  $progress  Etapa iniciada. Cópias existentes passam somente pela verificação.
     * @return string Caminho absoluto do executável validado.
     *
     * @throws RuntimeException Se a versão, a instalação ou a assinatura forem inválidas.
     */
    public function install(string $version, ?Closure $progress = null): string
    {
        if (! preg_match(self::VERSION, $version)) {
            throw new RuntimeException('A versão do Codex CLI é inválida.');
        }

        $target = $this->versions(true).DIRECTORY_SEPARATOR.$version;
        if (file_exists($target) || is_link($target)) {
            $progress?->__invoke('verify');

            return $this->verified($version, $version);
        }

        return $this->temporary(function (string $work) use ($target, $version, $progress): string {
            $source = $this->prepare($work, $version, $progress);
            $progress?->__invoke('install');
            if (! @rename($source, $target)) {
                throw new RuntimeException('Não foi possível publicar a nova versão do Codex CLI.');
            }

            return $this->binary($target, $version) ?? throw new RuntimeException('O executável instalado está indisponível.');
        });
    }

    /**
     * Atualiza somente a instalação confirmada, mantendo a cópia anterior até
     * validar o executável e seus recursos no caminho definitivo.
     *
     * @param  ?Closure(string):void  $progress  Etapa iniciada após reconfirmar a instalação em uso.
     *
     * @throws RuntimeException Se a instalação mudou, o pacote falhou na validação ou a troca não foi possível.
     */
    public function upgrade(string $installation, string $current, string $version, ?Closure $progress = null): string
    {
        if (! preg_match(self::VERSION, $current) || ! preg_match(self::VERSION, $version)
            || version_compare($version, $current, '<=')) {
            throw new RuntimeException('Escolha uma versão mais recente do Codex CLI.');
        }

        $target = dirname($this->verified($installation, $current), 2);

        return $this->temporary(function (string $work) use ($target, $installation, $current, $version, $progress): string {
            $source = $this->prepare($work, $version, $progress);
            $progress?->__invoke('install');
            if (@file_put_contents($source.'/'.self::MARKER, $version) !== strlen($version)) {
                throw new RuntimeException('Não foi possível registrar a versão do Codex CLI.');
            }

            // Fora da pasta temporária para preservar o original mesmo se a restauração falhar.
            $backup = $work.'.previous';
            clearstatcache(true);
            if (($this->localPackage($installation)['version'] ?? null) !== $current || ! @rename($target, $backup)) {
                throw new RuntimeException('A instalação do Codex CLI mudou ou está em uso.');
            }

            $published = false;
            try {
                $published = @rename($source, $target);
                if (! $published) {
                    throw new RuntimeException('Não foi possível publicar a atualização do Codex CLI.');
                }
                $binary = $this->verified($installation, $version);
            } catch (Throwable $error) {
                if (($published && ! @rename($target, $source)) || ! @rename($backup, $target)) {
                    throw new RuntimeException('Restaure a instalação anterior do Codex CLI a partir da cópia .previous.', previous: $error);
                }
                throw $error;
            }

            (new Filesystem)->deleteDirectory($backup);

            return $binary;
        });
    }

    /**
     * Lista os metadados sem executar os binários. A seleção exige uma nova
     * verificação de integridade e assinatura em managed().
     *
     * @return list<array{id: string, version: string}>
     */
    public function installations(): array
    {
        try {
            $entries = @scandir($this->versions(false)) ?: [];
        } catch (RuntimeException) {
            return [];
        }

        $result = [];
        foreach ($entries as $id) {
            $package = $this->localPackage($id);
            if ($package !== null) {
                $result[] = ['id' => $id, 'version' => $package['version']];
            }
        }

        return $result;
    }

    /**
     * Exclui o pacote identificado no catálogo sem iniciar seu executável.
     * O chamador mantém o bloqueio de seleção e confere se a cópia está em uso.
     *
     * @throws RuntimeException Se a versão mudou, houver links ou a cópia estiver inacessível.
     */
    public function remove(string $id, string $version): void
    {
        clearstatcache(true);
        $package = $this->localPackage($id);
        if ($package === null || $package['version'] !== $version) {
            throw new RuntimeException('A cópia mudou ou não está disponível. Confira a lista de instalações.');
        }

        $directory = dirname($package['binary'], 2);
        // Começar pelo executável evita apagar os recursos se o Windows o mantiver em uso.
        $entries = [$package['binary'] => false];
        $this->collectRemovalEntries($directory, $entries);
        foreach ($entries as $path => $folder) {
            clearstatcache(true);
            if (is_link($path) || realpath($path) !== $path || ! ($folder ? @rmdir($path) : @unlink($path))) {
                throw new RuntimeException('Não foi possível excluir a cópia. Confira se os arquivos estão em uso.');
            }
        }
    }

    /**
     * Valida a árvore inteira antes da primeira exclusão. No Windows is_link()
     * pode ser falso para junções, por isso cada caminho deve permanecer canônico.
     *
     * @param  array<string, bool>  $entries  Pastas após seus conteúdos.
     */
    private function collectRemovalEntries(string $path, array &$entries): void
    {
        if (is_link($path) || realpath($path) !== $path || ! is_writable($path)) {
            throw new RuntimeException('A cópia contém um link ou um arquivo sem permissão de exclusão.');
        }
        if (is_file($path)) {
            $entries[$path] = false;

            return;
        }
        if (! is_dir($path) || ($children = @scandir($path)) === false) {
            throw new RuntimeException('Não foi possível verificar todos os arquivos da cópia.');
        }
        foreach ($children as $child) {
            if ($child !== '.' && $child !== '..') {
                $this->collectRemovalEntries($path.DIRECTORY_SEPARATOR.$child, $entries);
            }
        }
        $entries[$path] = true;
    }

    /** Uma instalação interna nunca deve ser atualizada pelo fluxo do sistema compartilhado. */
    public function owns(string $executable): bool
    {
        try {
            $directory = $this->versions(false).DIRECTORY_SEPARATOR;
        } catch (RuntimeException) {
            return false;
        }

        return PHP_OS_FAMILY === 'Windows'
            ? strncasecmp($executable, $directory, strlen($directory)) === 0
            : str_starts_with($executable, $directory);
    }

    /** Consulta uma instalação local sem acessar o npm. Retorna null se ela não puder ser validada. */
    public function managed(string $version): ?string
    {
        try {
            return $this->verified($version);
        } catch (RuntimeException) {
            return null;
        }
    }

    private function verified(string $installation, ?string $expected = null): string
    {
        $package = $this->localPackage($installation);
        if ($package === null || ($expected !== null && $package['version'] !== $expected)) {
            throw new RuntimeException('A instalação gerenciada não corresponde à versão esperada do Codex CLI.');
        }
        $this->package->verify($package['binary'], $package['version'], dirname($package['binary']));

        return $package['binary'];
    }

    /** @return array{version: string, binary: string}|null */
    private function localPackage(string $installation): ?array
    {
        if (! preg_match(self::VERSION, $installation)) {
            return null;
        }
        $directory = $this->versions(false).DIRECTORY_SEPARATOR.$installation;
        $marker = $directory.DIRECTORY_SEPARATOR.self::MARKER;
        $version = $installation;
        if (file_exists($marker) || is_link($marker)) {
            if (! is_file($marker) || is_link($marker) || realpath($marker) !== $marker) {
                return null;
            }
            $version = (string) @file_get_contents($marker, length: 32);
            if (! preg_match(self::VERSION, $version) || version_compare($version, $installation, '<=')) {
                return null;
            }
        }
        $binary = $this->binary($directory, $version);

        return $binary === null ? null : ['version' => $version, 'binary' => $binary];
    }

    private function prepare(string $work, string $version, ?Closure $progress): string
    {
        $progress?->__invoke('download');
        $this->package->npm(['install', '@openai/codex@'.$version, '--include=optional', '--no-save', '--no-package-lock', '--no-bin-links'], $work);
        $progress?->__invoke('verify');
        foreach (['x64' => 'x86_64', 'arm64' => 'aarch64'] as $cpu => $architecture) {
            $source = $work."/node_modules/@openai/codex-win32-$cpu/vendor/$architecture-pc-windows-msvc";
            $binary = $this->binary($source, $version);
            if ($binary !== null && ! file_exists($source.'/'.self::MARKER) && ! is_link($source.'/'.self::MARKER)) {
                $this->package->verify($binary, $version, $work);

                return $source;
            }
        }

        throw new RuntimeException('O npm não forneceu o pacote nativo do Codex CLI para este Windows.');
    }

    /** Os recursos de sandbox e de busca devem acompanhar o executável mesmo após a renomeação. */
    private function binary(string $directory, string $version): ?string
    {
        $directory = str_replace('/', DIRECTORY_SEPARATOR, $directory);
        if (is_link($directory) || realpath($directory) !== $directory) {
            return null;
        }

        $files = [
            'codex-package.json', 'bin/codex.exe', 'bin/codex-code-mode-host.exe', 'codex-path/rg.exe',
            'codex-resources/codex-command-runner.exe', 'codex-resources/codex-windows-sandbox-setup.exe',
        ];
        foreach ($files as $file) {
            $path = $directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $file);
            if (! is_file($path) || is_link($path) || realpath($path) !== $path) {
                return null;
            }
        }

        $manifest = json_decode((string) @file_get_contents($directory.'/codex-package.json', length: 65536));
        if (($manifest->version ?? null) !== $version || ($manifest->variant ?? null) !== 'codex'
            || ($manifest->entrypoint ?? null) !== 'bin/codex.exe'
            || ! in_array($manifest->target ?? null, ['x86_64-pc-windows-msvc', 'aarch64-pc-windows-msvc'], true)) {
            return null;
        }

        return $directory.DIRECTORY_SEPARATOR.'bin'.DIRECTORY_SEPARATOR.'codex.exe';
    }

    private function versions(bool $create): string
    {
        $local = $this->localAppData ?? getenv('LOCALAPPDATA');
        if (! $local || (PHP_OS_FAMILY === 'Windows' && ! preg_match('~\A[A-Za-z]:[\\\\/]~', $local))
            || ! is_dir($local) || ! ($path = realpath($local))) {
            throw new RuntimeException('A pasta de dados locais do Windows está indisponível.');
        }

        foreach (['MadHive', 'codex', 'versions'] as $component) {
            $path .= DIRECTORY_SEPARATOR.$component;
            if ($create && ! is_dir($path)) {
                @mkdir($path, 0700);
            }
            if (! is_dir($path) || is_link($path) || realpath($path) !== $path) {
                throw new RuntimeException('A pasta de versões do Codex CLI está indisponível.');
            }
        }

        return $path;
    }

    /** Mantém a preparação no volume de destino para permitir renomeações sem copiar os arquivos. */
    private function temporary(Closure $operation): string
    {
        $work = $this->versions(true).DIRECTORY_SEPARATOR.'.npm-'.bin2hex(random_bytes(10));
        if (! @mkdir($work, 0700)) {
            throw new RuntimeException('Não foi possível preparar a instalação do Codex CLI.');
        }

        try {
            return $operation($work);
        } finally {
            (new Filesystem)->deleteDirectory($work);
        }
    }
}
