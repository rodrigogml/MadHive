<?php

declare(strict_types=1);

namespace App\Project\Service;

use FilesystemIterator;
use Illuminate\Cache\Lock;
use Illuminate\Validation\ValidationException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use UnexpectedValueException;

/** Planeja a operação inteira antes de efetuar alterações e informa o resultado de cada item. */
final class ProjectFileOperations
{
    public function __construct(private ProjectDirectory $directories, private ProjectFileSelection $selection) {}

    /**
     * A leitura de results aplica o plano. O chamador mantém o bloqueio do projeto
     * desde o início do planejamento até o consumo do último resultado.
     *
     * @param  list<array{path:string,name:string}>  $entries
     * @return array{conflicts:list<string>,results:iterable<array{path:string,name:string,status:string,destinationName?:string}>}
     *
     * @throws ValidationException Se o destino ou os nomes forem inválidos (HTTP 422).
     * @throws UnexpectedValueException Se uma pasta for inacessível (HTTP 403).
     */
    public function plan(string $root, array $entries, string $operation, string $destination, ?string $conflict, Lock $lock): array
    {
        $selection = $this->selection->resolve($root, $entries);
        $target = $root;
        $targets = [];
        if ($operation !== 'delete') {
            $target = $this->directories->projectFolder($root, $destination);
            foreach ($this->directories->entriesAt($target) as $entry) {
                $targets[$this->comparable($entry['name'])] = true;
            }
        }

        $prefix = $this->child($this->comparable($target), '');
        $conflicts = $reserved = $protected = [];
        $plan = [];
        foreach ($selection as ['path' => $path, 'name' => $name, 'type' => $type]) {
            $source = $this->directories->projectFolder($root, $path);
            $from = $this->child($source, $name);
            $to = $this->child($target, $name);
            $directory = $type === 'directory';
            if ($operation !== 'delete') {
                if ($operation === 'move' && $this->comparable($source) === $this->comparable($target)) {
                    throw ValidationException::withMessages(['destination' => 'Escolha uma pasta diferente da pasta de origem.']);
                }
                if ($directory && ($this->comparable($target) === $this->comparable($from)
                    || str_starts_with($this->comparable($target), $this->comparable($from).DIRECTORY_SEPARATOR))) {
                    throw ValidationException::withMessages(['destination' => 'Escolha um destino fora das pastas selecionadas.']);
                }
                $key = $this->comparable($name);
                if (isset($reserved[$key]) && $conflict === 'replace') {
                    throw ValidationException::withMessages(['items' => 'Há nomes repetidos na seleção. Use nomes novos ou pule os conflitos.']);
                }
                if (isset($reserved[$key]) || $this->exists($to)) {
                    $conflicts[$key] = $name;
                }
                $reserved[$key] = true;
                // Uma pasta do destino pode conter a origem de outro item selecionado.
                $canonical = $this->comparable($from);
                if (str_starts_with($canonical, $prefix)) {
                    $protected[explode(DIRECTORY_SEPARATOR, substr($canonical, strlen($prefix)), 2)[0]] = true;
                }
            }
            $plan[] = compact('path', 'name', 'from', 'to', 'directory');
        }

        if ($conflicts !== [] && $conflict === null) {
            return ['conflicts' => array_values($conflicts), 'results' => []];
        }
        $replaceable = array_diff_key($targets, $protected);

        return ['conflicts' => [], 'results' => $this->execute($plan, $operation, $conflict, $replaceable, $reserved, $lock)];
    }

    private function execute(array $plan, string $operation, ?string $conflict, array $replaceable, array $reserved, Lock $lock): iterable
    {
        $owned = true;
        $renew = 0;
        foreach ($plan as $item) {
            // O envio pode começar depois de o bloqueio expirar. Um plano antigo nunca retoma a escrita.
            if ($owned && time() >= $renew) {
                $owned = $lock->refresh();
                $renew = time() + 30;
            }
            try {
                $result = $owned ? $this->apply($operation, $item['from'], $item['to'], $item['directory'], $conflict,
                    isset($replaceable[$this->comparable($item['name'])]), $reserved) : ['status' => 'failed'];
            } catch (RuntimeException|ValidationException) {
                $result = ['status' => 'failed'];
            }
            yield ['name' => $item['name']] + $result + ['path' => $item['path']];
        }
    }

    private function apply(string $operation, string $from, string $to, bool $directory, ?string $conflict, bool $replaceable, array $reserved): array
    {
        $this->assertPlain($from);
        if ($operation === 'delete') {
            $this->verifyTree($from, $directory);
            $this->remove($from);

            return ['status' => 'done'];
        }

        $replace = false;
        if ($this->exists($to)) {
            if ($conflict === 'skip') {
                return ['status' => 'skipped'];
            }
            if ($conflict === 'rename') {
                $to = $this->availableName($to, $directory, $reserved);
            } elseif ($conflict === 'replace' && $replaceable) {
                $this->assertPlain($to);
                $this->verifyTree($to, is_dir($to));
                $replace = true;
            } else {
                return ['status' => 'failed'];
            }
        }

        $this->verifyTree($from, $directory);
        if ($operation === 'move' && ! $replace) {
            $this->publish($from, $to);

            // O nome definitivo só é conhecido após resolver também os conflitos entre origens do lote.
            return $conflict === 'rename' ? ['status' => 'done', 'destinationName' => basename($to)] : ['status' => 'done'];
        }

        $stage = $this->child(dirname($to), '.madhive-'.bin2hex(random_bytes(12)));
        if (! @mkdir($stage, 0700)) {
            throw new RuntimeException;
        }
        $backup = $this->child($stage, 'previous');
        $copy = $this->child($stage, 'copy');
        try {
            if ($operation === 'copy') {
                $this->copy($from, $copy);
            }
            if ($replace && ! @rename($to, $backup)) {
                throw new RuntimeException;
            }
            try {
                $this->publish($operation === 'copy' ? $copy : $from, $to);
            } catch (RuntimeException $failure) {
                if ($this->exists($backup) && ! $this->exists($to)) {
                    @rename($backup, $to);
                }
                throw $failure;
            }
            if ($this->exists($backup)) {
                $this->remove($backup);
            }

            return ['status' => 'done'];
        } finally {
            if ($this->exists($copy)) {
                $this->remove($copy);
            }
            // Se a restauração falhou, a cópia anterior permanece recuperável na pasta temporária.
            @rmdir($stage);
        }
    }

    private function verifyTree(string $path, bool $directory): void
    {
        if (! $directory) {
            return;
        }
        $this->directories->verifyWindowsTree($path);
        $tree = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );
        foreach ($tree as $item) {
            $this->assertPlain($item->getPathname());
        }
    }

    private function assertPlain(string $path): void
    {
        clearstatcache(true, $path);
        $canonical = @realpath($path);
        if ($canonical === false || $this->comparable($canonical) !== $this->comparable($path)
            || is_link($path) || (! is_file($path) && ! is_dir($path))) {
            throw new RuntimeException;
        }
    }

    private function copy(string $from, string $to): void
    {
        $this->assertPlain($from);
        if (! is_dir($from)) {
            $permissions = @fileperms($from);
            if ($permissions === false || ! @copy($from, $to) || ! @chmod($to, $permissions & 0777)) {
                throw new RuntimeException;
            }

            return;
        }
        if (! @mkdir($to, 0700)) {
            throw new RuntimeException;
        }
        foreach (new FilesystemIterator($from, FilesystemIterator::SKIP_DOTS) as $item) {
            $this->copy($item->getPathname(), $this->child($to, $item->getFilename()));
        }
        $permissions = @fileperms($from);
        if ($permissions === false || ! @chmod($to, $permissions & 0777)) {
            throw new RuntimeException;
        }
    }

    private function remove(string $path): void
    {
        $this->assertPlain($path);
        if (! is_dir($path)) {
            if (! @unlink($path)) {
                throw new RuntimeException;
            }

            return;
        }
        foreach (new FilesystemIterator($path, FilesystemIterator::SKIP_DOTS) as $item) {
            $this->remove($item->getPathname());
        }
        if (! @rmdir($path)) {
            throw new RuntimeException;
        }
    }

    private function availableName(string $path, bool $directory, array $reserved): string
    {
        $name = basename($path);
        $dot = $directory ? false : strrpos($name, '.');
        $stem = $dot ? substr($name, 0, $dot) : $name;
        $extension = $dot ? substr($name, $dot) : '';
        for ($index = 1; $index <= 10000; $index++) {
            $name = $stem.' ('.$index.')'.$extension;
            $candidate = $this->child(dirname($path), $name);
            if (! isset($reserved[$this->comparable($name)]) && ! $this->exists($candidate)) {
                return $candidate;
            }
        }
        throw new RuntimeException;
    }

    private function publish(string $from, string $to): void
    {
        if ($this->exists($to) || ! @rename($from, $to)) {
            throw new RuntimeException;
        }
    }

    private function exists(string $path): bool
    {
        clearstatcache(true, $path);

        return @lstat($path) !== false;
    }

    private function comparable(string $path): string
    {
        return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($path) : $path;
    }

    private function child(string $path, string $name): string
    {
        return rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name;
    }
}
