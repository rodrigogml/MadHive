<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Lista e verifica pastas com as permissões do servidor. A seleção nunca cria a pasta nem arquivos de teste. */
final class ProjectDirectory
{
    private const PAGE_SIZE = 80;

    /**
     * O PHP não identifica todas as junções do Windows com is_link(). Confira a unidade e
     * os componentes antes de resolver o caminho, para não seguir redirecionamentos à rede.
     * O caminho é um dado de ambiente, separado do código executado.
     */
    private const WINDOWS_DIRECTORIES = <<<'POWERSHELL'
        $ErrorActionPreference = 'Stop'
        [Console]::OutputEncoding = [Text.UTF8Encoding]::new($false)
        $local = 'Fixed', 'Removable', 'CDRom', 'Ram'
        $target = $env:MADHIVE_DIRECTORY
        if (!$target) {
            foreach ($drive in [IO.DriveInfo]::GetDrives()) {
                if ($drive.DriveType -in $local -and $drive.IsReady) { [Console]::WriteLine($drive.Name) }
            }
            exit 0
        }
        $target = [IO.Path]::GetFullPath($target)
        $part = [IO.Path]::GetPathRoot($target)
        if ([IO.DriveInfo]::new($part).DriveType -notin $local) { exit 1 }
        foreach ($segment in $target.Substring($part.Length).Split('\')) {
            if (!$segment) { continue }
            $part = [IO.Path]::Combine($part, $segment)
            if ([IO.File]::GetAttributes($part) -band [IO.FileAttributes]::ReparsePoint) { exit 1 }
        }
        [Console]::WriteLine($part)
        if ($env:MADHIVE_LIST_CHILDREN -eq '1') {
            foreach ($child in [IO.DirectoryInfo]::new($part).EnumerateDirectories()) {
                if (!($child.Attributes -band [IO.FileAttributes]::ReparsePoint)) { [Console]::WriteLine($child.Name) }
            }
        }
        POWERSHELL;

    /** @throws ValidationException Se o caminho não indicar uma pasta absoluta, local e acessível. */
    public function validate(string $path): string
    {
        return $this->inspect($path, false)[0];
    }

    /**
     * Um caminho nulo abre as raízes. O deslocamento conta apenas pastas legíveis.
     *
     * @return array{path:?string, name:string, parent:?string, entries:list<array{name:string,path:string}>, nextOffset:?int}
     *
     * @throws ValidationException Se o caminho ou o deslocamento for inválido.
     */
    public function browse(?string $path, int $offset = 0): array
    {
        if ($offset < 0 || ($path === null && $offset !== 0)) {
            throw ValidationException::withMessages(['offset' => 'A posição na lista de pastas é inválida.']);
        }
        if ($path === null) {
            $roots = PHP_OS_FAMILY === 'Windows' ? $this->windows(null) : ['/'];
            $entries = [];
            foreach ($roots as $root) {
                if ($this->readable($root)) {
                    $entries[] = ['name' => $root, 'path' => $root];
                }
            }

            return ['path' => null, 'name' => 'Raízes', 'parent' => null, 'entries' => $entries, 'nextOffset' => null];
        }

        [$path, $children] = $this->inspect($path, true);
        $parent = dirname($path);
        $name = $parent === $path ? $path : basename($path);
        $parent = $parent !== $path && $this->readable($parent) ? $parent : null;
        $prefix = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        $entries = [];
        $nextOffset = null;
        $seen = 0;
        usort($children, static fn (string $a, string $b) => strcmp(mb_strtolower($a), mb_strtolower($b)) ?: strcmp($a, $b));
        foreach ($children as $child) {
            $candidate = $prefix.$child;
            if ($child === '.' || $child === '..' || ! $this->printable($candidate)
                || @is_link($candidate) || ! $this->readable($candidate)) {
                continue;
            }
            if (++$seen <= $offset) {
                continue;
            }
            if (count($entries) === self::PAGE_SIZE) {
                $nextOffset = $offset + self::PAGE_SIZE;
                break;
            }
            $entries[] = ['name' => $child, 'path' => $candidate];
        }

        return compact('path', 'name', 'parent', 'entries', 'nextOffset');
    }

    /** @return array{string, list<string>} Caminho canônico e nomes de candidatos à navegação. */
    private function inspect(string $path, bool $list): array
    {
        $absolute = PHP_OS_FAMILY === 'Windows'
            ? preg_match('~\A[A-Za-z]:[\\\\/][^<>:"|?*]*\z~D', $path)
            : str_starts_with($path, '/') && ! str_starts_with($path, '//');
        if (! $absolute || ! $this->printable($path)) {
            throw ValidationException::withMessages(['path' => 'Informe o caminho absoluto de uma pasta local do servidor.']);
        }

        clearstatcache(true);
        $children = [];
        if (PHP_OS_FAMILY === 'Windows') {
            $children = $this->windows($path, $list);
            $path = array_shift($children) ?? $this->unavailable();
        }
        $resolved = @realpath($path);
        if ($resolved === false || ! $this->printable($resolved) || ! $this->readable($resolved)) {
            $this->unavailable();
        }
        if ($list && PHP_OS_FAMILY !== 'Windows') {
            $children = @scandir($resolved, SCANDIR_SORT_NONE);
            if ($children === false) {
                $this->unavailable();
            }
        }

        return [$resolved, $children];
    }

    private function printable(string $path): bool
    {
        return mb_strlen($path) <= 4096 && preg_match('/\p{Cc}/u', $path) === 0;
    }

    private function readable(string $path): bool
    {
        if (! @is_dir($path) || (PHP_OS_FAMILY !== 'Windows' && ! @is_executable($path))) {
            return false;
        }
        $handle = @opendir($path);
        if ($handle === false) {
            return false;
        }
        closedir($handle);

        return true;
    }

    /** @return list<string> Unidades locais ou caminho normalizado seguido de suas subpastas. */
    private function windows(?string $path, bool $list = false): array
    {
        $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
        $process = new Process([$powershell, '-NoProfile', '-NonInteractive', '-Command', self::WINDOWS_DIRECTORIES],
            dirname($powershell), [
                'MADHIVE_DIRECTORY' => $path ?? '',
                'MADHIVE_LIST_CHILDREN' => $list ? '1' : '0',
                'SystemRoot' => getenv('SystemRoot', true),
                'WINDIR' => getenv('WINDIR', true),
            ], timeout: 10);
        try {
            $process->mustRun();
        } catch (ExceptionInterface) {
            $this->unavailable();
        }

        return preg_split('/\r?\n/', $process->getOutput(), flags: PREG_SPLIT_NO_EMPTY);
    }

    private function unavailable(): never
    {
        throw ValidationException::withMessages(['path' => 'A pasta não existe ou o servidor não consegue acessá-la. Confira o caminho e as permissões de leitura.']);
    }
}
