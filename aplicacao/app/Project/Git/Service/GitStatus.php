<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

/** Estado da cópia de trabalho e referências já disponíveis no servidor. Não consulta os remotos. */
final class GitStatus
{
    private const OPERATIONS = [
        'rebase-merge' => 'Rebase', 'rebase-apply' => 'Rebase', 'MERGE_HEAD' => 'Merge',
        'CHERRY_PICK_HEAD' => 'Cherry-pick', 'REVERT_HEAD' => 'Revert', 'BISECT_START' => 'Bisect',
    ];

    public function snapshot(GitReader $git, bool $ignored): array
    {
        $bare = $git->bare;
        $head = $branch = $upstream = $push = $operation = null;
        $changes = [];
        $truncated = false;
        if ($bare) {
            $head = trim($git->read(['rev-parse', '--verify', 'HEAD'], optional: true) ?? '') ?: null;
            $branch = trim($git->read(['symbolic-ref', '--short', '-q', 'HEAD'], optional: true) ?? '') ?: null;
        } else {
            $args = ['status', '--porcelain=v2', '-z', '--branch', '--untracked-files=all', '--ignore-submodules=dirty', '--renames'];
            if ($ignored) {
                $args[] = '--ignored=matching';
            }
            $records = explode("\0", $git->read($args));
            for ($i = 0; isset($records[$i]) && $records[$i] !== ''; $i++) {
                $row = $records[$i];
                if ($row[0] === '#') {
                    [, $key, $value] = explode(' ', $row, 3);
                    if ($key === 'branch.oid' && $value !== '(initial)') {
                        $head = $value;
                    } elseif ($key === 'branch.head' && $value !== '(detached)') {
                        $branch = $value;
                    }

                    continue;
                }
                if (! in_array($row[0], ['1', '2', 'u', '?', '!'], true)) {
                    continue;
                }
                if (count($changes) === 3000) {
                    $truncated = true;
                    break;
                }
                $conflict = $row[0] === 'u';
                $oldPath = null;
                $mode = null;
                if ($row[0] === '?' || $row[0] === '!') {
                    $x = $y = $row[0];
                    $path = substr($row, 2);
                } else {
                    $parts = explode(' ', $row, match ($row[0]) {
                        '2' => 10, 'u' => 11, default => 9,
                    });
                    $x = $parts[1][0];
                    $y = $parts[1][1];
                    $path = end($parts);
                    $modes = array_diff(array_slice($parts, 3, $conflict ? 4 : 3), ['000000']);
                    $mode = match (true) {
                        $parts[2][0] === 'S', in_array('160000', $modes, true) => 'submodule',
                        $x === 'T', $y === 'T' => 'type',
                        in_array('120000', $modes, true) => 'symlink',
                        count(array_unique($modes)) > 1 => 'chmod',
                        default => null,
                    };
                    if ($row[0] === '2') {
                        $oldPath = $records[++$i];
                    }
                }
                $changes[] = compact('path', 'oldPath', 'x', 'y', 'conflict');
                if ($mode) {
                    $changes[array_key_last($changes)]['mode'] = $mode;
                }
            }
            foreach (self::OPERATIONS as $file => $label) {
                if (file_exists($git->metadata.DIRECTORY_SEPARATOR.$file)) {
                    $operation = $label;
                    break;
                }
            }
        }

        $refs = [];
        $format = '--format=%(objectname)%00%(refname)%00%(symref)%00%(upstream)%00%(push)%00%(objecttype)%00%(*objecttype)%00%(*objectname)';
        $records = $git->read(['for-each-ref', $format, 'refs/heads', 'refs/tags', 'refs/remotes']);
        foreach (explode("\n", rtrim($records, "\n")) as $record) {
            if ($record === '') {
                continue;
            }
            [$hash, $ref, $symbolic, $tracking, $target, $kind, $object, $peeled] = explode("\0", $record);
            if ($symbolic !== '' || ($kind !== 'commit' && $object !== 'commit')) {
                continue;
            }
            if ($kind === 'tag') {
                $hash = $peeled;
            }
            [, $category, $name] = explode('/', $ref, 3);
            $type = match ($category) {
                'heads' => 'local', 'remotes' => 'remote', 'tags' => 'tag',
            };
            $refs[] = compact('name', 'hash', 'type');
            if ($type === 'local' && $name === $branch) {
                $upstream = preg_replace('~^refs/(remotes|heads)/~', '', $tracking) ?: null;
                $push = preg_replace('~^refs/(remotes|heads)/~', '', $target) ?: null;
            }
        }
        $remote = trim($git->read(['remote'])) !== '';
        $shallow = trim($git->read(['rev-parse', '--is-shallow-repository'])) === 'true';
        $ahead = $head && $push ? $this->count($git, '@{push}..HEAD') : null;
        $behind = $head && $upstream ? $this->count($git, 'HEAD..@{upstream}') : null;

        // Inclui o objeto da tag anotada mesmo se ela for recriada sobre o mesmo commit.
        $version = $this->version($git, [$branch, $head, $operation, $records], $changes);

        return compact('branch', 'head', 'bare', 'shallow', 'remote', 'upstream', 'push', 'ahead', 'behind', 'operation', 'refs', 'changes', 'truncated', 'version');
    }

    /** O mesmo par de letras pode ocultar uma nova edição. Inclui os bytes dos textos e limita o custo das leituras de binários. */
    private function version(GitReader $git, array $state, array $changes): string
    {
        clearstatcache(true);
        $hash = hash_init('sha256');
        hash_update($hash, serialize([$git->directory, $state]));
        $common = $git->common ?? $git->metadata;
        foreach ([$git->metadata.'/index', $git->metadata.'/config.worktree', $git->metadata.'/info/sparse-checkout',
            $common.'/config', $common.'/shallow', $common.'/logs/refs/stash'] as $file) {
            if (is_file($file) && ! is_link($file) && realpath($file) === str_replace('/', DIRECTORY_SEPARATOR, $file)) {
                hash_update($hash, hash_file('sha256', $file) ?: '-');
            }
        }
        $budget = 33554432;
        foreach ($changes as $change) {
            if ($change['x'] === '!') {
                continue;
            }
            hash_update($hash, serialize($change));
            $file = $git->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $change['path']);
            if (! is_file($file) || is_link($file) || realpath($file) !== $file) {
                continue;
            }
            $size = @filesize($file);
            if ($size !== false && $size <= min(2097152, $budget)) {
                $budget -= $size;
                hash_update($hash, @hash_file('sha256', $file) ?: '-');
            } else {
                hash_update($hash, serialize([$size, @filemtime($file)]));
            }
        }

        return hash_final($hash);
    }

    /** Uma referência sem objetos locais ou com destino ambíguo não equivale a zero commits. */
    private function count(GitReader $git, string $range): ?int
    {
        $result = $git->read(['rev-list', '--count', $range, '--'], optional: true);

        return $result === null ? null : (int) $result;
    }
}
