<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/** Resolve as pontas de uma revisão sem trocar HEAD, o índice nem a pasta ativa do projeto. */
final class GitReview
{
    public const QUERIES = ['review-worktrees', 'review-range', 'review-pair', 'review-external'];

    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitHistory $history,
        private readonly GitComparison $comparison,
    ) {}

    public function execute(GitReader $git, string $action, array $input, Project $project): array
    {
        if ($action === 'review-worktrees') {
            $items = [];
            foreach ($this->worktrees($git, $project->path) as $id => $root) {
                $items[] = ['id' => $id, 'label' => 'Disco · '.($root === '' ? 'Raiz do projeto' : $root)];
            }

            return ['items' => $items];
        }
        $data = validator($input, [
            'from' => 'required|string|max:90', 'to' => 'required|string|max:90',
            'ancestor' => 'sometimes|boolean:strict', 'path' => 'sometimes|string|max:4096',
            'oldPath' => 'nullable|string|max:4096',
        ])->validate();
        $from = $data['from'];
        $to = $data['to'];
        $trees = str_starts_with($from, 'worktree:') || str_starts_with($to, 'worktree:')
            ? $this->worktrees($git, $project->path) : [];
        $left = $this->reader($git, $project->path, $trees, $from);
        $right = $this->reader($git, $project->path, $trees, $to);
        if ($action === 'review-range') {
            if ($data['ancestor'] ?? false) {
                $bases = trim($git->read(['merge-base', '--all', $git->commitId($from), $git->commitId($to)], true) ?? '');
                if (! $bases || str_contains($bases, "\n")) {
                    throw new GitReadException('Não há uma base comum única. Selecione a base diretamente.');
                }

                return ['base' => $bases] + $this->history->changes($git, $bases, $to);
            }
            if ($from === 'disk' && $to === 'disk') {
                return $this->disks($left, $right);
            }

            return $this->history->changes($from === 'disk' ? $left : $right, $from, $to);
        }
        $path = $data['path'] ?? '';
        $old = $data['oldPath'] ?? $path;
        if ($path === '' || $old === '') {
            throw new GitReadException('Escolha o arquivo a comparar.');
        }
        $this->repositories->validatePath($path);
        $this->repositories->validatePath($old);
        $pair = [
            'before' => $this->comparison->pair($left, ['from' => $from, 'to' => 'empty', 'path' => $old])['before'],
            'after' => $this->comparison->pair($right, ['from' => 'empty', 'to' => $to, 'path' => $path])['after'],
        ];
        if ($action === 'review-external') {
            return $pair + ['output' => app(GitExternalDiff::class)->compare($pair, $project->path)];
        }

        return $pair + ['external' => (bool) config('madhive.git.diff')];
    }

    /** O identificador vindo da tela só vale enquanto a pasta ainda for uma worktree deste Git e deste projeto. */
    private function reader(GitReader $git, string $project, array $trees, string &$revision): GitReader
    {
        if (! str_starts_with($revision, 'worktree:')) {
            return $git;
        }
        if (! isset($trees[$revision])) {
            throw new GitReadException('A pasta de trabalho não está disponível neste projeto.');
        }
        $reader = $this->repositories->open($project, $trees[$revision]);
        if ($reader->bare || $reader->common !== $git->common) {
            throw new GitReadException('A pasta de trabalho mudou de repositório.');
        }
        $revision = 'disk';

        return $reader;
    }

    private function worktrees(GitReader $git, string $project): array
    {
        $trees = [];
        $base = rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $project), '/');
        foreach (explode("\0\0", $git->read(['worktree', 'list', '--porcelain', '-z'])) as $entry) {
            $path = explode("\0", $entry, 2)[0];
            if (! str_starts_with($path, 'worktree ')) {
                continue;
            }
            $path = substr($path, 9);
            if (($path !== $base && ! str_starts_with($path, $base.'/')) || $path === str_replace(DIRECTORY_SEPARATOR, '/', $git->directory)) {
                continue;
            }
            $root = substr($path, strlen($base) + 1);
            try {
                $reader = $this->repositories->open($project, $root);
                if (! $reader->bare && $reader->common === $git->common) {
                    $trees['worktree:'.hash('sha256', $root)] = $root;
                }
            } catch (GitReadException|UnexpectedValueException|ValidationException) {
                // Uma entrada removida ou inacessível não deve ocultar as demais.
            }
            if (count($trees) >= 32) {
                break;
            }
        }

        return $trees;
    }

    /**
     * Ambas as pastas são comparadas com a mesma referência. A união dá os candidatos, inclusive
     * alterações preparadas. A leitura final descarta mudanças iguais nos dois discos sem gravar árvores.
     */
    private function disks(GitReader $left, GitReader $right): array
    {
        $head = trim($left->read(['rev-parse', '--verify', 'HEAD']));
        $paths = [];
        foreach ([$left, $right] as $side => $reader) {
            $raw = $reader->read(['diff', '--raw', '--no-ext-diff', '--no-textconv', '--no-renames', '-z', $head, '--']);
            $fields = explode("\0", $raw);
            for ($i = 0; isset($fields[$i + 1]); $i += 2) {
                if (! preg_match('/^:(\d{6}) (\d{6}) /', $fields[$i], $modes)) {
                    throw new GitReadException('Resolva os conflitos antes de comparar duas pastas de trabalho.');
                }
                $path = $fields[$i + 1];
                $paths[$path] ??= [$modes[1], $modes[1]];
                $paths[$path][$side] = $modes[2];
                if (count($paths) > 3000) {
                    throw new GitReadException('Há mais de 3.000 caminhos a verificar. Compare uma pasta por vez com uma revisão.');
                }
            }
        }
        ksort($paths, SORT_STRING);
        $files = [];
        $bytes = 0;
        $checked = 0;
        foreach ($paths as $name => [$beforeMode, $afterMode]) {
            if (++$checked > 500 || $bytes > 33554432) {
                return ['files' => $files, 'truncated' => true];
            }
            $path = (string) $name;
            $this->repositories->validatePath($path);
            $input = ['path' => $path, 'from' => 'disk', 'to' => 'empty'];
            $a = $this->comparison->pair($left, $input)['before'];
            $b = $this->comparison->pair($right, $input)['before'];
            $bytes += ($a['size'] ?? 0) + ($b['size'] ?? 0);
            $known = ! isset($a['notice']) || isset($a['image']);
            if ($a === $b && $known) {
                if ($beforeMode !== $afterMode && in_array($beforeMode, ['100644', '100755'], true)
                    && in_array($afterMode, ['100644', '100755'], true)) {
                    $files[] = ['path' => $path, 'status' => 'M', 'mode' => 'chmod'];
                }

                continue;
            }
            $status = match (true) {
                $a === $b => 'unknown',
                $a === ['text' => null] => 'A',
                $b === ['text' => null] => 'D',
                default => 'M',
            };
            $files[] = compact('path', 'status');
        }

        return ['files' => $files, 'truncated' => false];
    }
}
