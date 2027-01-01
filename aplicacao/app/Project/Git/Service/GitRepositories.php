<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use Illuminate\Validation\ValidationException;

/** Limita a descoberta à pasta cadastrada e às subpastas imediatas. Raízes internas mais profundas podem ser selecionadas pelo caminho. */
final class GitRepositories
{
    public function __construct(private readonly ProjectDirectory $directories) {}

    /** @return list<string> Pastas relativas. A raiz do projeto é a string vazia. */
    public function roots(string $project): array
    {
        clearstatcache(true);
        if (is_link($project) || realpath($project) !== $project) {
            throw new GitReadException('A raiz do projeto mudou ou não está acessível.');
        }
        $roots = [];
        if ($this->candidate($project)) {
            $roots[] = '';
        }
        $entries = @opendir($project);
        if (! $entries) {
            throw new GitReadException('A pasta do projeto não está acessível.');
        }
        try {
            for ($n = 0; $n < 1024 && ($name = readdir($entries)) !== false; $n++) {
                if (! $this->directories->projectEntryName($name) || strtolower($name) === '.git') {
                    continue;
                }
                $path = $this->directories->projectFolder($project, $name);
                if (! is_link($path) && is_dir($path) && realpath($path) === $path && $this->candidate($path)) {
                    $roots[] = $name;
                }
            }
        } finally {
            closedir($entries);
        }
        sort($roots, SORT_STRING);

        return $roots;
    }

    private function candidate(string $path): bool
    {
        return file_exists($path.'/.git') || (is_file($path.'/HEAD') && is_dir($path.'/objects') && is_dir($path.'/refs'));
    }

    /** Localiza o repositório mais próximo da pasta sem subir além da raiz autorizada. */
    public function rootFor(string $project, string $folder): string
    {
        $this->validatePath($folder);
        $root = '';
        $found = $this->candidate($project) ? '' : null;
        foreach ($folder === '' ? [] : explode('/', $folder) as $name) {
            $root = $root === '' ? $name : $root.'/'.$name;
            $directory = $this->directories->projectFolder($project, $root);
            if (is_link($directory) || realpath($directory) !== $directory || ! is_dir($directory)) {
                throw new GitReadException('A pasta não está disponível neste projeto.');
            }
            if ($this->candidate($directory)) {
                $found = $root;
            }
        }

        return $found ?? throw new GitReadException('Não há repositório Git nesta pasta do projeto.');
    }

    /** Impede que uma subpasta herde o repositório do pai ou que a seleção atravesse os metadados de outro Git. */
    public function open(string $project, string $root): GitReader
    {
        $this->validatePath($root);
        $path = $this->directories->projectFolder($project, $root);
        clearstatcache(true);
        if ($this->directories->validate($path) !== $path || ! $this->candidate($path)) {
            throw new GitReadException('Não há repositório Git nesta pasta do projeto.');
        }

        $metadata = $path.DIRECTORY_SEPARATOR.'.git';
        $bare = ! file_exists($metadata);
        if ($bare) {
            $metadata = $path;
        } elseif (is_link($metadata) || realpath($metadata) !== $metadata) {
            throw new GitReadException('A pasta .git redireciona a leitura para outro local.');
        } elseif (is_file($metadata)) {
            $metadata = $this->pointer($project, $metadata, 'gitdir: ');
        }
        $commonFile = $metadata.DIRECTORY_SEPARATOR.'commondir';
        $common = file_exists($commonFile) ? $this->pointer($project, $commonFile, '') : $metadata;
        $this->guardMetadata($metadata, ['HEAD', 'index', 'config.worktree', 'commondir', 'info', 'info/sparse-checkout', 'locked', 'gitdir']);
        $this->guardMetadata($common, ['worktrees', 'config.worktree']);
        $this->guardMetadata($common, ['config', 'objects', 'objects/info', 'objects/pack', 'refs', 'refs/heads', 'refs/remotes', 'refs/tags', 'packed-refs', 'info', 'shallow']);
        if (! is_file($metadata.'/HEAD') || ! is_file($common.'/config') || ! is_dir($common.'/objects') || ! is_dir($common.'/refs')
            || file_exists($common.'/objects/info/alternates') || file_exists($common.'/objects/info/http-alternates')) {
            throw new GitReadException('Metadados Git incompletos ou vinculados a um armazenamento externo.');
        }
        $git = new GitReader($path, $metadata, $bare, $common);
        $git->checkConfig($common.DIRECTORY_SEPARATOR.'config');

        return $git;
    }

    /** Permite gitdir e commondir somente dentro do projeto, recusando caminhos de rede antes de resolver. */
    private function pointer(string $project, string $file, string $prefix): string
    {
        if (is_link($file) || ! is_file($file) || realpath($file) !== $file) {
            throw new GitReadException('Metadados Git inacessíveis.');
        }
        $line = @file_get_contents($file, length: 4097);
        if ($line === false || strlen($line) > 4096 || ! str_starts_with($line, $prefix)) {
            throw new GitReadException('Referência de pasta Git inválida.');
        }
        $target = str_replace('\\', '/', rtrim(substr($line, strlen($prefix)), "\r\n"));
        $base = rtrim(str_replace('\\', '/', $project), '/').'/';
        if ($target === '' || str_starts_with($target, '//') || preg_match('/\p{Cc}/u', $target) !== 0) {
            throw new GitReadException('Referência de pasta Git inválida.');
        }
        if (! preg_match('~^(/|[a-zA-Z]:)~', $target)) {
            $target = str_replace('\\', '/', dirname($file)).'/'.$target;
        }
        if (! str_starts_with($target, $base)) {
            throw new GitReadException('A pasta de metadados Git fica fora do projeto.');
        }
        $segments = [];
        foreach (explode('/', substr($target, strlen($base))) as $part) {
            if ($part === '..' && $segments) {
                array_pop($segments);
            } elseif ($part !== '.' && $this->directories->projectEntryName($part)) {
                $segments[] = $part;
            } elseif ($part !== '.') {
                throw new GitReadException('A pasta de metadados Git fica fora do projeto.');
            }
        }

        $canonical = $this->directories->projectFolder($project, implode('/', $segments));
        if ($this->directories->validate($canonical) !== $canonical) {
            throw new GitReadException('A pasta de metadados Git contém um redirecionamento.');
        }

        return $canonical;
    }

    private function guardMetadata(string $base, array $names): void
    {
        foreach ($names as $entry) {
            $path = $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $entry);
            if (is_link($path) || (file_exists($path) && realpath($path) !== $path)) {
                throw new GitReadException('Os metadados do repositório contêm redirecionamentos.');
            }
        }
    }

    /** Valida inclusive nomes históricos sem exigir a existência atual do arquivo em disco. */
    public function validatePath(string $path): void
    {
        if ($path === '') {
            return;
        }
        foreach (explode('/', $path) as $part) {
            if ($part === '' || in_array(strtolower($part), ['.', '..', '.git'], true)
                || str_contains($part, "\0") || str_contains($part, '\\')
                || (PHP_OS_FAMILY === 'Windows' && ! $this->directories->projectEntryName($part))) {
                throw ValidationException::withMessages(['path' => 'Informe um caminho relativo dentro do repositório.']);
            }
        }
    }
}
