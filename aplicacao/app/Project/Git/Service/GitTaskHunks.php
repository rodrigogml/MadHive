<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/**
 * Identifica trechos sobre o estado completo de HEAD até o disco. Um mesmo trecho pode pertencer
 * a uma única tarefa. A montagem aceita apenas dados que o próprio Git acabou de produzir.
 */
final class GitTaskHunks
{
    private const LIMIT = 1048576;

    public function __construct(private readonly GitReviewedPatch $patches) {}

    /** Um arquivo incompatível não deve impedir a organização dos demais. */
    public function catalog(GitReader $git, array $state): array
    {
        $blocked = $paths = $hunks = [];
        $truncated = $state['truncated'];
        // Antes de calcular patches inteiros, respeita o orçamento de leitura dos textos de GitStatus.
        $budget = 33554432;
        foreach ($state['changes'] as $change) {
            $path = $change['path'];
            $file = $git->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
            $size = is_file($file) && ! is_link($file) && realpath($file) === $file ? @filesize($file) : 0;
            if (isset($change['mode']) || $change['conflict'] || $change['oldPath'] || $change['y'] === 'A'
                || $size === false || $size > 2097152 || $change['x'] === 'D' && is_file($file) || isset($blocked[$path])) {
                $blocked[$path] = $path;

                continue;
            }
            if (count($paths) >= 50 || $size > $budget) {
                $truncated = true;
                break;
            }
            $budget -= $size;
            $paths[] = $path;
        }
        $blocked = array_values($blocked);
        $bytes = 0;
        foreach ($this->patches($git, $paths, $blocked) as $patch) {
            $bytes += strlen($patch);
            if ($bytes > self::LIMIT) {
                $truncated = true;
                break;
            }
            foreach (preg_split('/(?=^diff --git )/m', $patch, flags: PREG_SPLIT_NO_EMPTY) as $file) {
                $parts = preg_split('/(?=^@@ )/m', $file);
                $header = array_shift($parts);
                preg_match('/^(?:--- a\/|\+\+\+ b\/)([^\t\n]+)/m', $header, $match);
                $path = $match[1];
                $counts = [];
                $entries = [];
                foreach ($parts as $body) {
                    if (count($hunks) + count($entries) >= 2000) {
                        $truncated = true;
                        break 3;
                    }
                    preg_match('/\A@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@/', $body, $line);
                    if (! $line) {
                        $blocked[] = $path;

                        continue 2;
                    }
                    // Um commit de outro assunto pode deslocar as linhas sem mudar o trecho nem seu contexto.
                    $id = hash('sha256', $path."\0".substr($body, strpos($body, "\n")));
                    $counts[$id] = ($counts[$id] ?? 0) + 1;
                    $entries[] = compact('id', 'path', 'header', 'body') + [
                        'before' => (int) $line[1], 'after' => (int) $line[2],
                        'added' => preg_match_all('/^\+/m', $body), 'removed' => preg_match_all('/^-/m', $body),
                    ];
                }
                foreach ($entries as $entry) {
                    // Contextos repetidos só mantêm o vínculo se a posição também coincidir.
                    if ($counts[$entry['id']] > 1) {
                        $entry['id'] = hash('sha256', $entry['id']."\0".$entry['body']);
                    }
                    $hunks[] = $entry;
                }
            }
        }

        return compact('blocked', 'hunks', 'truncated');
    }

    /** A seleção parcial não pode reaproveitar as identificações de blobs de uma mudança integral. */
    public function select(array $hunks, array $owners, string $task): string
    {
        $patch = '';
        $last = null;
        foreach ($hunks as $entry) {
            if (($owners[$entry['id']] ?? null) !== $task) {
                continue;
            }
            if ($last !== $entry['path']) {
                $patch .= preg_replace('/^index [^\n]+\n/m', '', $entry['header']);
                $last = $entry['path'];
            }
            $patch .= $entry['body'];
        }
        if ($patch === '') {
            throw new GitReadException('A tarefa não possui trechos atuais. Escolha a seleção novamente.');
        }

        return $patch;
    }

    /** Divide apenas os lotes que falharam para isolar arquivos incompatíveis com o formato unificado. */
    private function patches(GitReader $git, array $paths, array &$blocked): iterable
    {
        if (! $paths) {
            return;
        }
        try {
            yield $this->patches->export($git, $paths, 'total')['patch'];
        } catch (GitReadException) {
            if (count($paths) === 1) {
                $blocked[] = $paths[0];
            } else {
                foreach (array_chunk($paths, (int) ceil(count($paths) / 2)) as $group) {
                    yield from $this->patches($git, $group, $blocked);
                }
            }
        }
    }
}
