<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Support\Facades\Validator;

/** Investiga apenas o histórico local. Não usa o conteúdo do disco, do índice ou de um rascunho como texto de um commit. */
final class GitInvestigation
{
    public const ACTIONS = ['investigation-links', 'investigation-lines', 'investigation-activity'];

    private const ROWS = 100;

    private const ACTIVITY = 500;

    public function __construct(
        private readonly GitHistory $history,
        private readonly GitComparison $comparison,
        private readonly GitRepositories $repositories,
    ) {}

    /** @throws GitReadException Quando o commit deixou de ser alcançável ou a seleção não existe na revisão. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        $hash = ['required', 'string', 'max:64'];
        $line = ['integer:strict', 'min:1', 'max:2097152'];
        $data = Validator::make($input, match ($action) {
            'investigation-links' => ['hash' => $hash],
            'investigation-lines' => [
                'hash' => $hash, 'path' => ['required', 'string', 'max:4096'],
                'view' => ['required', 'string', 'in:blame,selection'],
                'line' => ['sometimes', ...$line], 'endLine' => ['sometimes', ...$line],
                'offset' => ['sometimes', 'integer:strict', 'min:0', 'max:2097152'],
            ],
            'investigation-activity' => GitHistory::filterRules(),
        })->validate();
        $this->repositories->validatePath($data['path'] ?? '');

        return match ($action) {
            'investigation-links' => $this->links($git, $git->commitId($data['hash'])),
            'investigation-lines' => $this->lines($git, $data),
            'investigation-activity' => $this->activity($git, $data),
        };
    }

    /** Descendentes diretos podem estar fora da página carregada ou pertencer a uma branch diferente. */
    private function links(GitReader $git, string $hash): array
    {
        $contains = $git->read(['for-each-ref', '--contains='.$hash, '--format=%(refname)', '--count=101',
            'refs/heads', 'refs/remotes', 'refs/tags']);
        $refs = array_values(array_filter(explode("\n", trim($contains))));
        $head = $git->read(['rev-parse', '--verify', 'HEAD'], optional: true);
        $graph = $git->read(['rev-list', '--parents', '--ancestry-path='.$hash, '--branches', '--tags',
            '--remotes', ...($head ? [trim($head)] : []), '^'.$hash, '--']);
        $children = [];
        foreach (explode("\n", $graph) as $row) {
            if (str_contains($row, ' '.$hash)) {
                $children[] = explode(' ', $row, 2)[0];
            }
        }

        return ['children' => array_slice($children, 0, 100), 'refs' => array_slice($refs, 0, 100),
            'truncated' => count($refs) > 100 || count($children) > 100];
    }

    /** O número da primeira linha é 1. A mesma política de conteúdo do MadEditor vale para autoria e seleção. */
    private function lines(GitReader $git, array $input): array
    {
        $hash = $git->commitId($input['hash']);
        $path = $input['path'];
        $content = $this->comparison->pair($git, ['from' => 'empty', 'to' => $hash, 'path' => $path])['after'];
        if ($content['text'] === null) {
            throw new GitReadException($content['notice'] ?? 'O arquivo não existe nesta revisão.');
        }
        $total = substr_count($content['text'], "\n") + (int) ($content['text'] !== '' && ! str_ends_with($content['text'], "\n"));
        $line = $input['line'] ?? 1;
        $offset = $input['offset'] ?? 0;
        $end = $input['endLine'] ?? ($input['view'] === 'blame' ? $total : $line);
        if ($line > $end || $end > $total) {
            $rows = $total === 1 ? 'uma linha' : "$total linhas";
            throw new GitReadException("A revisão tem $rows. Escolha um intervalo válido no arquivo versionado.");
        }
        if ($input['view'] === 'selection') {
            return $this->history->selection($git, $hash, $path, $line, $end, $offset);
        }
        $start = $line + $offset;
        if ($start > $end) {
            throw new GitReadException('A posição de leitura ultrapassa o intervalo selecionado.');
        }
        $last = min($start + self::ROWS - 1, $end);
        $raw = $git->read(['-c', 'core.quotePath=false', 'blame', '--line-porcelain', '--no-textconv',
            '--ignore-revs-file', '', '-L', "$start,$last", $hash, '--', $path]);
        $lines = [];
        foreach (explode("\n", $raw) as $row) {
            if (preg_match('/^([a-f0-9]{40}|[a-f0-9]{64}) (\d+) (\d+)(?: \d+)?$/', $row, $match)) {
                $record = ['hash' => $match[1], 'origin' => (int) $match[2], 'line' => (int) $match[3]];
            } elseif (str_starts_with($row, 'author ')) {
                $record['author'] = substr($row, 7);
            } elseif (str_starts_with($row, 'author-time ')) {
                $record['date'] = gmdate('c', (int) substr($row, 12));
            } elseif (str_starts_with($row, 'summary ')) {
                $record['subject'] = substr($row, 8);
            } elseif (str_starts_with($row, 'filename ')) {
                $name = substr($row, 9);
                $record['path'] = str_starts_with($name, '"') ? stripcslashes(substr($name, 1, -1)) : $name;
            } elseif (str_starts_with($row, "\t")) {
                $lines[] = $record + ['text' => substr($row, 1)];
            }
        }

        return ['lines' => $lines, 'total' => $total, 'more' => $last < $end];
    }

    /** Mede alterações em commits sem merge. Um arquivo binário conta como toque, sem inventar uma quantidade de linhas. */
    private function activity(GitReader $git, array $input): array
    {
        $raw = $this->history->log($git, $input, ['--numstat', '--find-renames', '--no-merges',
            '--format=%H%x00%an%x00%cI', '--max-count='.(self::ACTIVITY + 1)]);
        if (substr_count($raw ?? '', "\0") > 50000) {
            throw new GitReadException('Há arquivos demais para calcular a atividade. Restrinja o período ou o caminho.');
        }
        $authors = $paths = $days = [];
        $count = $added = $removed = $binary = 0;
        $truncated = false;
        $rows = explode("\0", $raw ?? '');
        $volume = ['added' => 0, 'removed' => 0, 'binary' => 0];
        for ($i = 0; isset($rows[$i]) && $rows[$i] !== '';) {
            $row = ltrim($rows[$i++], "\n");
            if (preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $row)) {
                if ($count === self::ACTIVITY) {
                    $truncated = true;
                    break;
                }
                $count++;
                $author = $rows[$i++];
                $date = gmdate('Y-m-d', strtotime($rows[$i++]));
                $authors[$author] ??= ['name' => $author, 'commits' => 0] + $volume;
                $authors[$author]['commits']++;
                $days[$date] = ($days[$date] ?? 0) + 1;

                continue;
            }
            [$plus, $minus, $path] = explode("\t", $row, 3);
            if ($path === '') {
                // --numstat -z em uma renomeação emite um campo vazio, depois origem e destino.
                $i++;
                $path = $rows[$i++];
            }
            $paths[$path] ??= ['path' => $path, 'touches' => 0] + $volume;
            $paths[$path]['touches']++;
            $added += (int) $plus;
            $removed += (int) $minus;
            $binary += (int) ($plus === '-');
            foreach (['added' => (int) $plus, 'removed' => (int) $minus, 'binary' => (int) ($plus === '-')] as $field => $amount) {
                $authors[$author][$field] += $amount;
                $paths[$path][$field] += $amount;
            }
        }
        usort($authors, fn ($a, $b) => $b['commits'] <=> $a['commits']);
        usort($paths, fn ($a, $b) => $b['touches'] <=> $a['touches']);
        krsort($days);

        return compact('count', 'added', 'removed', 'binary', 'days', 'authors', 'truncated')
            + ['paths' => array_slice($paths, 0, 50), 'pathCount' => count($paths)];
    }
}
