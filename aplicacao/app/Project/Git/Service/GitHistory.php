<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/** Lê histórico e árvores sob demanda. Nomes de arquivos passam como pathspecs literais e são lidos até NUL. */
final class GitHistory
{
    private const PAGE = 50;

    private const FILES = 3000;

    public function page(GitReader $git, array $input): array
    {
        $range = match ($input['mode'] ?? 'local') {
            'in' => 'HEAD..@{upstream}',
            'out' => '@{push}..HEAD',
            default => isset($input['ref']) ? $git->commitId($input['ref']) : 'HEAD',
        };
        if ($range === 'HEAD' && $git->read(['rev-parse', '--verify', 'HEAD'], optional: true) === null) {
            return ['commits' => [], 'more' => false];
        }
        $args = ['log', '-z', '--no-notes', '--no-show-signature', '--topo-order', '--format=%H%x00%P%x00%aI%x00%an%x00%s',
            '--max-count='.(self::PAGE + 1), '--skip='.($input['offset'] ?? 0), '-i', '--fixed-strings'];
        if (isset($input['q'])) {
            $args[] = '--grep='.$input['q'];
        }
        if (isset($input['author'])) {
            $args[] = '--author='.$input['author'];
        }
        $args[] = $range;
        $args[] = '--';
        if (($input['path'] ?? '') !== '') {
            $args[] = $input['path'];
        }
        $rows = explode("\0", $git->read($args));
        $commits = [];
        for ($i = 0; isset($rows[$i + 4]) && count($commits) < self::PAGE; $i += 5) {
            [$hash, $parents, $date, $author, $subject] = array_slice($rows, $i, 5);
            $parents = $parents === '' ? [] : explode(' ', $parents);
            $commits[] = compact('hash', 'parents', 'date', 'author', 'subject');
        }

        return ['commits' => $commits, 'more' => isset($rows[$i + 4])];
    }

    /** A primeira revisão parte do vazio. Um merge admite qualquer um de seus pais explícitos. */
    public function commit(GitReader $git, string $hash, ?string $parent): array
    {
        $git->commitId($hash);
        $parents = explode(' ', trim($git->read(['rev-list', '--parents', '--max-count=1', $hash, '--'])));
        array_shift($parents);
        if ($parent !== null && ! in_array($parent, $parents, true)) {
            throw new GitReadException('A revisão não é um dos pais deste commit.');
        }

        return $this->files($git, $parents
            ? ['diff', $parent ?? $parents[0], $hash]
            : ['diff-tree', '--root', '-r', '--no-commit-id', $hash]);
    }

    public function changes(GitReader $git, string $from, string $to): array
    {
        if ($git->bare && ($from === 'disk' || $to === 'disk')) {
            throw new GitReadException('Este repositório não tem cópia de trabalho.');
        }
        if ($from === 'disk' && $to === 'disk') {
            return ['files' => [], 'truncated' => false];
        }
        $args = match (true) {
            $from === 'disk' => ['diff', '-R', $git->commitId($to)],
            $to === 'disk' => ['diff', $git->commitId($from)],
            default => ['diff', $git->commitId($from), $git->commitId($to)],
        };

        return $this->files($git, $args);
    }

    /** Interpreta o diff de revisões já resolvidas pelo histórico ou pela pilha local de stashes. */
    public function files(GitReader $git, array $args): array
    {
        $raw = $git->read([...$args, '-z', '-M', '-C', '--no-ext-diff', '--no-textconv', '--ignore-submodules=dirty', '--name-status', '--']);
        $items = explode("\0", $raw);
        $files = [];
        for ($i = 0; isset($items[$i + 1]);) {
            if (count($files) === self::FILES) {
                return ['files' => $files, 'truncated' => true];
            }
            $status = $items[$i++][0];
            $oldPath = ($status === 'R' || $status === 'C') ? $items[$i++] : null;
            $path = $items[$i++];
            $files[] = compact('path', 'oldPath', 'status');
        }

        return ['files' => $files, 'truncated' => false];
    }

    public function tree(GitReader $git, string $ref, string $folder): array
    {
        $tree = $git->commitId($ref).($folder === '' ? '' : ':'.$folder);
        $rows = $git->read(['ls-tree', '-z', $tree]);
        $entries = [];
        foreach (explode("\0", $rows) as $row) {
            if ($row === '') {
                continue;
            }
            if (count($entries) === self::FILES) {
                return ['entries' => $entries, 'truncated' => true];
            }
            [$header, $name] = explode("\t", $row, 2);
            $path = ($folder === '' ? '' : $folder.'/').$name;
            $type = str_contains($header, ' tree ') ? 'directory' : 'file';
            $entries[] = compact('path', 'name', 'type');
        }

        return ['entries' => $entries, 'truncated' => false];
    }
}
