<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * A ponte usa exclusivamente um espelho git-svn administrado fora dos projetos.
 * O projeto recebe uma referência remota sem alterar o índice ou a branch ativa.
 */
final class GitSvnBridge
{
    private const SOURCE = 'refs/remotes/git-svn';

    private const TARGET = 'refs/remotes/svn/trunk';

    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitTransport $transport,
        private readonly ProjectDirectory $directories,
    ) {}

    public function availability(Project $project, string $root): array
    {
        try {
            [$mirror, $url] = $this->mirror($project, $root);

            return ['enabled' => true, 'url' => $url, 'tip' => $this->tip($mirror)];
        } catch (GitReadException $error) {
            return ['enabled' => false, 'message' => $error->getMessage()];
        }
    }

    /** @throws GitReadException Quando o espelho não estiver autorizado, disponível ou atualizado. */
    public function execute(GitReader $git, Project $project, array $input, bool $fetch): array
    {
        [$mirror, $url] = $this->mirror($project, $input['root']);
        if (! $fetch) {
            $revision = validator($input, ['revision' => ['required', 'integer:strict', 'min:1', 'max:2147483647']])->validate()['revision'];
            $hash = trim($mirror->read(['svn', 'find-rev', 'r'.$revision, self::SOURCE], optional: true) ?? '');
            if (! preg_match('/\A[a-f0-9]{40}\z/', $hash) || $git->read(['merge-base', '--is-ancestor', $hash, self::TARGET], true) === null) {
                throw new GitReadException('Revisão SVN ausente no histórico importado. Confira o número e a referência.');
            }

            return ['hash' => $git->commitId($hash)];
        }
        if (($input['url'] ?? null) !== $url || ! is_bool($input['refresh'] ?? null)) {
            throw new GitReadException('Confirme novamente a origem da ponte SVN.');
        }
        $lock = Cache::lock('git-svn:'.hash('sha256', $mirror->directory), 240);
        $result = $lock->get(function () use ($mirror, $git, $input) {
            $tip = $this->tip($mirror);
            if (($input['tip'] ?? '') !== $tip) {
                throw new GitReadException('O espelho SVN mudou. Atualize o painel e confira a origem.');
            }
            if ($git->read(['symbolic-ref', '--quiet', self::TARGET], true) !== null
                || $git->read(['config', '--local', '--get-regexp', '^remote\.svn\.'], true) !== null) {
                throw new GitReadException('O nome svn já está em uso neste repositório. Revise os remotos antes de importar.');
            }
            $previous = trim($git->read(['rev-parse', '--verify', self::TARGET], true) ?? '');
            if ($input['refresh']) {
                try {
                    $mirror->write(['svn', 'fetch', '--no-auth-cache', '--config-dir', $mirror->metadata.DIRECTORY_SEPARATOR.'subversion']);
                } catch (GitReadException) {
                    throw new GitReadException('Não foi possível atualizar o espelho SVN. Confira o acesso no servidor.');
                }
            }
            $tip = $this->tip($mirror);
            if ($tip === '') {
                throw new GitReadException('Ainda não há revisões para importar do espelho SVN.');
            }
            // Buscar objetos sem publicar refs permite conferir a continuidade do histórico primeiro.
            $git->transfer(['fetch', '--no-tags', '--no-recurse-submodules', '--no-write-fetch-head',
                '--upload-pack=git -c core.hooksPath=/dev/null -c core.fsmonitor=false -c maintenance.auto=false upload-pack',
                '--', str_replace('\\', '/', $mirror->directory), self::SOURCE], 'file', []);
            if ($this->tip($mirror) !== $tip || ($previous !== '' && $git->read(['merge-base', '--is-ancestor', $previous, $tip], true) === null)) {
                throw new GitReadException('O histórico SVN mudou ou divergiu de svn/trunk. A referência anterior foi mantida.');
            }
            $git->write(['update-ref', '--no-deref', self::TARGET, $tip, $previous]);

            return ['message' => 'Referência svn/trunk atualizada. Confira a revisão em Referências antes de integrar.'];
        });
        if (! $result) {
            throw new GitReadException('O espelho está em uso. Aguarde a atualização atual.');
        }

        return $result;
    }

    private function tip(GitReader $mirror): string
    {
        $tip = trim($mirror->read(['rev-parse', '--verify', self::SOURCE.'^{commit}'], true) ?? '');
        if ($tip !== '' && ! preg_match('/\A[a-f0-9]{40}\z/', $tip)) {
            throw new GitReadException('A referência do espelho Git SVN não é compatível.');
        }

        return $tip;
    }

    /** O navegador nunca informa a pasta do espelho e nenhum comando git-svn roda no projeto. */
    private function mirror(Project $project, string $root): array
    {
        $file = config('madhive.git.svn_mirrors');
        if (! $file) {
            throw new GitReadException('Ponte Git SVN desativada no servidor.');
        }
        $error = 'Espelho Git SVN indisponível ou não autorizado para esta conta e repositório.';
        try {
            $this->guardPath($file);
            if (! is_file($file) || filesize($file) > 262144) {
                throw new GitReadException($error);
            }
            $entries = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $directory = $entries[auth()->id()][$project->id][$root] ?? null;
            $this->guardPath($directory);
            $mirror = $this->repositories->open($directory, '');
            $mirror->guardTransport();
            if ($mirror->bare || $mirror->metadata !== $mirror->common || $mirror->metadata !== $directory.DIRECTORY_SEPARATOR.'.git') {
                throw new GitReadException($error);
            }
            $keys = $mirror->read(['config', '--local', '--no-includes', '--name-only', '--get-regexp', '^svn-remote\.']);
            $names = explode("\n", trim($keys));
            sort($names);
            if ($names !== ['svn-remote.svn.fetch', 'svn-remote.svn.url']
                || trim($mirror->read(['config', '--local', '--get', 'svn-remote.svn.fetch'])) !== ':'.self::SOURCE) {
                throw new GitReadException($error);
            }
            $url = $this->transport->normalize($project, trim($mirror->read(['config', '--local', '--get', 'svn-remote.svn.url'])));
            if (! str_starts_with($url, 'https://')) {
                throw new GitReadException($error);
            }
        } catch (Throwable) {
            throw new GitReadException($error);
        }
        if (! str_contains($mirror->read(['svn', '--version'], optional: true) ?? '', 'git-svn version')) {
            throw new GitReadException('O servidor não dispõe do comando git svn.');
        }

        return [$mirror, $url];
    }

    private function guardPath(mixed $path): void
    {
        if (! is_string($path) || ! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/(?!/))~', $path) || realpath($path) !== $path
            || is_link($path) || $this->directories->validate(dirname($path)) !== dirname($path)) {
            throw new GitReadException('Caminho de espelho inválido.');
        }
        foreach ([public_path(), ...Project::query()->pluck('path')] as $project) {
            $prefix = mb_strtolower(rtrim($project, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR);
            $candidate = mb_strtolower($path.DIRECTORY_SEPARATOR);
            if (str_starts_with($candidate, $prefix) || str_starts_with($prefix, $candidate)) {
                throw new GitReadException('Mantenha o espelho SVN fora dos projetos.');
            }
        }
    }
}
