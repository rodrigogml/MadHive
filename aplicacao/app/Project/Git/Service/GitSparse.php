<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/** Diagnostica a cópia local e calcula a seleção por diretórios antes de entregar a troca ao próprio Git. */
final class GitSparse
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitStatus $status,
    ) {}

    public function info(GitReader $git): array
    {
        $remotes = array_values(preg_grep('/\A[A-Za-z0-9_][A-Za-z0-9._-]{0,119}\z/', explode("\n", $git->read(['remote']))));
        $partial = [];
        if ($remotes) {
            $settings = $git->read(['config', '--local', '--no-includes', '-z', '--bool', '--get-regexp', '^remote\..*\.promisor$'], true);
            foreach (explode("\0", $settings ?? '') as $row) {
                if (preg_match('/\Aremote\.(.+)\.promisor\n(true|false)\z/', $row, $values)) {
                    $partial[$values[1]] = $values[2] === 'true';
                }
            }
        }
        $promisors = array_values(array_filter($remotes, static fn ($name) => $partial[$name] ?? false));
        $sparse = ! $git->bare && $this->enabled($git);
        $cone = $sparse && $this->flag($git, 'core.sparseCheckoutCone');
        $directories = $cone ? array_values(array_filter(explode("\n", rtrim($git->read(['-c', 'core.quotePath=false', 'sparse-checkout', 'list']), "\n")), 'strlen')) : [];
        $version = trim($git->read(['--version']));
        $counts = [];
        foreach (explode("\n", $git->read(['count-objects', '-v'])) as $row) {
            if (preg_match('/^(size|size-pack|count|in-pack): (\d+)$/', $row, $matches)) {
                $counts[$matches[1]] = (int) $matches[2];
            }
        }
        $objects = ($counts['count'] ?? 0) + ($counts['in-pack'] ?? 0);
        $kib = ($counts['size'] ?? 0) + ($counts['size-pack'] ?? 0);
        $external = (bool) config('madhive.git.diff');
        $hooks = (bool) config('madhive.git.hooks');
        $shallow = trim($git->read(['rev-parse', '--is-shallow-repository'])) === 'true';

        return compact('version', 'remotes', 'promisors', 'shallow', 'sparse', 'cone', 'directories', 'kib', 'objects', 'external', 'hooks');
    }

    private function flag(GitReader $git, string $name): bool
    {
        return trim($git->read(['config', '--bool', '--get', $name], true) ?? '') === 'true';
    }

    private function enabled(GitReader $git): bool
    {
        return $this->flag($git, 'core.sparseCheckout');
    }

    /** @throws GitReadException Quando a cópia não está limpa ou o impacto já não corresponde à confirmação. */
    public function execute(GitReader $git, array $input, bool $apply): array
    {
        $data = validator($input, [
            'directories' => ['present', 'list', 'max:80'],
            'directories.*' => ['required', 'string', 'distinct:strict', 'max:240', 'not_regex:~[\x00-\x1f\x7f"\\\\*?\[\]]~'],
        ])->validate();
        $state = $this->status->snapshot($git, true);
        if ($git->bare || ! $state['head'] || $state['operation'] || $state['truncated'] || $state['changes']) {
            throw new GitReadException('Use uma cópia limpa com commits, sem alterações nem arquivos ignorados. Para manter os arquivos locais, crie outra cópia.');
        }
        $active = $this->enabled($git);
        if ($active && ! $this->flag($git, 'core.sparseCheckoutCone')) {
            throw new GitReadException('Esta pasta usa padrões livres. Preserve as regras atuais em outra cópia antes de usar o modo de diretórios.');
        }
        $folders = $data['directories'];
        $selected = $parents = [];
        foreach ($folders as $folder) {
            $this->repositories->validatePath($folder);
            if (str_starts_with($folder, '-') || $folder !== trim($folder)) {
                throw new GitReadException('Use diretórios relativos sem padrões nem hífen inicial.');
            }
            $selected[$folder] = true;
            $parent = $folder;
            while (($end = strrpos($parent, '/')) !== false) {
                $parent = substr($parent, 0, $end);
                $parents[$parent] = true;
            }
        }
        if ($folders) {
            $paths = $git->read(['ls-tree', '-d', '-z', '--name-only', '--full-tree', $state['head'], '--', ...$folders]);
            if (array_diff($folders, explode("\0", $paths))) {
                throw new GitReadException('Há um diretório que não está presente na revisão atual.');
            }
        } elseif (! $active) {
            throw new GitReadException('Escolha ao menos uma pasta desta revisão.');
        }
        $hidden = $shown = 0;
        $sample = [];
        $index = $git->read(['ls-files', '-v', '--stage', '-z']);
        foreach (explode("\0", $index) as $row) {
            if ($row === '') {
                continue;
            }
            if (! in_array($row[0], ['H', 'S'], true) || ($row[0] === 'S' && ! $active) || substr($row, 2, 6) === '160000') {
                throw new GitReadException('A cópia usa submódulos ou marcações manuais de índice. Confira esses caminhos antes de alterar a seleção.');
            }
            [, $path] = explode("\t", $row, 2);
            $include = self::includes($path, $selected, $parents);
            if ($include === ($row[0] === 'H')) {
                continue;
            }
            if ($include) {
                $shown++;
            } else {
                $hidden++;
            }
            if (count($sample) < 20) {
                $sample[] = compact('path', 'include');
            }
        }
        $review = hash_hmac('sha256', serialize([auth()->id(), $state['version'], $folders, $hidden, $shown]), config('app.key'));
        if (! $apply) {
            return compact('hidden', 'shown', 'sample', 'review');
        }
        if (($input['confirmed'] ?? null) !== true || ($input['review'] ?? null) !== $review) {
            throw new GitReadException('A seleção ou os arquivos mudaram. Reveja as pastas e o efeito da troca.');
        }
        if ($folders) {
            $git->write(['sparse-checkout', 'set', '--cone', '--no-sparse-index', '--stdin'], implode("\n", $folders)."\n");
        } else {
            $git->write(['sparse-checkout', 'disable']);
        }

        return ['message' => $folders ? 'Seleção de pastas aplicada.' : 'Todos os diretórios foram restaurados.'];
    }

    /** No modo cone o Git inclui também os arquivos soltos na raiz e nos ancestrais da seleção. */
    private static function includes(string $path, array $selected, array $parents): bool
    {
        $end = strrpos($path, '/');
        if (! $selected || $end === false || isset($parents[substr($path, 0, $end)])) {
            return true;
        }
        while ($end !== false) {
            $path = substr($path, 0, $end);
            if (isset($selected[$path])) {
                return true;
            }
            $end = strrpos($path, '/');
        }

        return false;
    }
}
