<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

/** Lista e verifica pastas com as permissões do servidor. A seleção nunca cria a pasta nem arquivos de teste. */
final class ProjectDirectory
{
    private const FOLDER_PICKER_PAGE_SIZE = 80;

    private const PROJECT_FILES_PAGE_SIZE = 2000;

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
        if ($env:MADHIVE_LIST_CHILDREN -eq 'directories') {
            foreach ($child in [IO.DirectoryInfo]::new($part).EnumerateDirectories()) {
                if (!($child.Attributes -band [IO.FileAttributes]::ReparsePoint)) { [Console]::WriteLine($child.Name) }
            }
        }
        $mode = $env:MADHIVE_LIST_CHILDREN
        if ($mode -in 'entries', 'tree', 'strict-tree', 'verify-tree') {
            if ($part -cne $env:MADHIVE_DIRECTORY) { exit 1 }
            $start = $part.TrimEnd('\').Length + 1
            $strict = $mode -in 'strict-tree', 'verify-tree'
            $pending = [Collections.Generic.Stack[IO.DirectoryInfo]]::new()
            $pending.Push([IO.DirectoryInfo]::new($part))
            while ($pending.Count) {
                $current = $pending.Pop()
                try {
                    foreach ($child in $current.EnumerateFileSystemInfos()) {
                        if (($child.Attributes -band [IO.FileAttributes]::ReparsePoint) -or $child.Name -match '[\p{Cc}]|[. ]$') {
                            if ($strict) { exit 1 }
                            continue
                        }
                        $kind = 'F'
                        if ($child -is [IO.DirectoryInfo]) {
                            $kind = 'D'
                            if ($mode -ne 'entries') { $pending.Push($child) }
                        }
                        if ($mode -ne 'verify-tree') { [Console]::WriteLine($kind + $child.FullName.Substring($start)) }
                    }
                } catch {
                    if ($mode -ne 'tree' -or $current.FullName -ceq $part) { exit 1 }
                }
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
            if (count($entries) === self::FOLDER_PICKER_PAGE_SIZE) {
                $nextOffset = $offset + self::FOLDER_PICKER_PAGE_SIZE;
                break;
            }
            $entries[] = ['name' => $child, 'path' => $candidate];
        }

        return compact('path', 'name', 'parent', 'entries', 'nextOffset');
    }

    /**
     * Ordena os resultados antes de paginar. A busca no projeto parte da raiz, mas sem termo
     * sempre lista apenas a pasta atual. A seleção completa considera o mesmo filtro.
     *
     * @param  array{q?:?string,scope?:string,sort?:string,direction?:string,all?:string|bool}  $options
     * @return array{entries:list<array{name:string,type:string,path?:string,size?:?int,modifiedAt?:int}>,nextOffset:?int,totals:array{directories:int,files:int}}
     *
     * @throws ValidationException Se o caminho relativo ou a posição for inválida (HTTP 422).
     * @throws UnexpectedValueException Se a pasta já não puder ser acessada dentro do projeto (HTTP 403).
     */
    public function projectEntries(string $root, string $relative, int $offset, array $options = []): array
    {
        $folder = $this->projectFolder($root, $relative);
        if ($offset < 0) {
            throw ValidationException::withMessages(['offset' => 'A posição na lista de arquivos é inválida.']);
        }
        $query = trim($options['q'] ?? '');
        $recursive = $query !== '' && ($options['scope'] ?? 'folder') === 'project';
        $candidates = $recursive ? $this->projectTree($root) : $this->entriesAt($folder);
        $entries = [];
        $directories = 0;
        foreach ($candidates as $entry) {
            if ($query !== '' && mb_stripos($entry['name'], $query) === false) {
                continue;
            }
            if ($options !== []) {
                $entry['path'] ??= $relative;
                $parent = $recursive ? $this->projectFolder($root, $entry['path']) : $folder;
                $stat = @lstat(rtrim($parent, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$entry['name']);
                if ($stat === false) {
                    continue;
                }
                $entry['size'] = $entry['type'] === 'file' ? $stat['size'] : null;
                $entry['modifiedAt'] = $stat['mtime'];
            }
            if ($entry['type'] === 'directory') {
                $directories++;
            }
            $entries[] = $entry;
        }
        $sort = $options['sort'] ?? 'name';
        $order = ($options['direction'] ?? 'asc') === 'desc' ? -1 : 1;
        usort($entries, static function (array $a, array $b) use ($sort, $order): int {
            if ($a['type'] !== $b['type']) {
                return strcmp($a['type'], $b['type']);
            }
            if ($sort !== 'name' && $a[$sort] !== $b[$sort]) {
                return $order * ($a[$sort] <=> $b[$sort]);
            }
            $name = strcmp(mb_strtolower($a['name']), mb_strtolower($b['name'])) ?: strcmp($a['name'], $b['name']);

            return ($sort === 'name' ? $order * $name : $name) ?: strcmp($a['path'] ?? '', $b['path'] ?? '');
        });

        $all = (bool) ($options['all'] ?? false);
        $total = count($entries);

        return [
            'entries' => $all ? $entries : array_slice($entries, $offset, self::PROJECT_FILES_PAGE_SIZE),
            'nextOffset' => ! $all && $total - $offset > self::PROJECT_FILES_PAGE_SIZE
                ? $offset + self::PROJECT_FILES_PAGE_SIZE : null,
            'totals' => ['directories' => $directories, 'files' => $total - $directories],
        ];
    }

    /** Monta um endereço local a partir de uma raiz cadastrada e de segmentos relativos. */
    public function projectFolder(string $root, string $relative): string
    {
        $segments = $relative === '' ? [] : explode('/', $relative);
        foreach ($segments as $segment) {
            if (! $this->projectEntryName($segment)) {
                throw ValidationException::withMessages(['path' => 'Informe uma pasta relativa à raiz do projeto.']);
            }
        }

        return $segments === [] ? $root : rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, $segments);
    }

    /** @return list<array{name:string,type:'directory'|'file'}> Itens diretos em uma pasta canônica e acessível. */
    public function entriesAt(string $folder): array
    {
        clearstatcache(true);
        $children = PHP_OS_FAMILY === 'Windows'
            ? $this->windowsProjectEntries($folder, 'entries')
            : $this->localProjectEntries($folder);
        $entries = [];
        foreach ($children as $child) {
            $name = substr($child, 1);
            if ($this->projectEntryName($name)) {
                $entries[] = ['name' => $name, 'type' => $child[0] === 'D' ? 'directory' : 'file'];
            }
        }

        return $entries;
    }

    /**
     * Percorre a árvore sem seguir links, com o caminho do pai relativo à pasta fornecida.
     * Pesquisas omitem subpastas inacessíveis. Uma exportação estrita exige todos os itens.
     *
     * @return iterable<array{path:string,name:string,type:'directory'|'file'}>
     *
     * @throws UnexpectedValueException Se a raiz for inacessível ou a leitura estrita encontrar um item inválido.
     */
    public function projectTree(string $folder, bool $strict = false): iterable
    {
        clearstatcache(true);
        if (PHP_OS_FAMILY === 'Windows') {
            // O mesmo processo inspeciona as junções em todos os níveis da árvore.
            foreach ($this->windowsProjectEntries($folder, $strict ? 'strict-tree' : 'tree') as $child) {
                $item = str_replace('\\', '/', substr($child, 1));
                $separator = strrpos($item, '/');
                $path = $separator === false ? '' : substr($item, 0, $separator);
                $name = $separator === false ? $item : substr($item, $separator + 1);
                if (! $this->projectEntryName($name) || ! $this->printable($path)) {
                    if ($strict) {
                        throw new UnexpectedValueException('Item do projeto inválido.');
                    }

                    continue;
                }
                yield ['path' => $path, 'name' => $name, 'type' => $child[0] === 'D' ? 'directory' : 'file'];
            }

            return;
        }

        $pending = [''];
        while ($pending !== []) {
            $path = array_pop($pending);
            try {
                $children = $this->localProjectEntries($this->projectFolder($folder, $path), $strict);
            } catch (UnexpectedValueException $failure) {
                if ($strict || $path === '') {
                    throw $failure;
                }

                continue;
            }
            foreach ($children as $child) {
                $name = substr($child, 1);
                if ($child[0] === 'D') {
                    $pending[] = $path === '' ? $name : $path.'/'.$name;
                }
                yield ['path' => $path, 'name' => $name, 'type' => $child[0] === 'D' ? 'directory' : 'file'];
            }
        }
    }

    /** @return list<string> Checa a raiz antes de expor caminhos relativos precedidos por D ou F. */
    private function windowsProjectEntries(string $folder, string $mode): array
    {
        try {
            $children = $this->windows($folder, $mode);
        } catch (ValidationException $exception) {
            throw new UnexpectedValueException('Pasta do projeto inacessível.', previous: $exception);
        }
        $canonical = @realpath($folder);
        if (array_shift($children) !== $folder || $canonical === false
            || mb_strtolower($canonical) !== mb_strtolower($folder)) {
            throw new UnexpectedValueException('Pasta do projeto inacessível.');
        }

        return $children;
    }

    /** Verifica se o nome pode identificar um único item dentro da pasta. */
    public function projectEntryName(string $name): bool
    {
        return $name !== '' && $name !== '.' && $name !== '..' && $this->printable($name)
            && ! str_contains($name, '/') && ! str_contains($name, '\\')
            && (PHP_OS_FAMILY !== 'Windows' || (strpbrk($name, '<>:"|?*') === false
                && ! str_ends_with($name, '.') && ! str_ends_with($name, ' ')));
    }

    /** Verifica as junções de toda a árvore no Windows antes de uma operação recursiva. */
    public function verifyWindowsTree(string $folder): void
    {
        if (PHP_OS_FAMILY === 'Windows' && $this->windows($folder, 'verify-tree') !== [$folder]) {
            $this->unavailable();
        }
    }

    /** @return list<string> Nomes precedidos por D (pasta) ou F (arquivo regular). */
    private function localProjectEntries(string $folder, bool $strict = false): array
    {
        if (@realpath($folder) !== $folder || ! $this->readable($folder)) {
            throw new UnexpectedValueException('Pasta do projeto inacessível.');
        }
        $names = @scandir($folder, SCANDIR_SORT_NONE);
        if ($names === false) {
            throw new UnexpectedValueException('Pasta do projeto inacessível.');
        }
        $entries = [];
        $prefix = rtrim($folder, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
        foreach ($names as $name) {
            if ($name === '.' || $name === '..') {
                continue;
            }
            $path = $prefix.$name;
            if ($this->projectEntryName($name) && ! @is_link($path)) {
                if (@is_dir($path)) {
                    $entries[] = 'D'.$name;

                    continue;
                }
                if (@is_file($path)) {
                    $entries[] = 'F'.$name;

                    continue;
                }
            }
            if ($strict) {
                throw new UnexpectedValueException('Item do projeto inválido ou inacessível.');
            }
        }
        clearstatcache(true);
        if (@realpath($folder) !== $folder) {
            throw new UnexpectedValueException('Pasta do projeto inacessível.');
        }

        return $entries;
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
            $children = $this->windows($path, $list ? 'directories' : '');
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

    /** @return list<string> Unidades locais ou caminho normalizado seguido dos itens solicitados. */
    private function windows(?string $path, string $list = ''): array
    {
        $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
        $process = new Process([$powershell, '-NoProfile', '-NonInteractive', '-Command', self::WINDOWS_DIRECTORIES],
            dirname($powershell), [
                'MADHIVE_DIRECTORY' => $path ?? '',
                'MADHIVE_LIST_CHILDREN' => $list,
                'SystemRoot' => getenv('SystemRoot', true),
                'WINDIR' => getenv('WINDIR', true),
            ], timeout: in_array($list, ['tree', 'strict-tree'], true) ? 60 : 10);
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
