<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/**
 * Constrói o histórico linear como objetos Git sem executar um editor de sequência nem tocar nas referências.
 * Uma falha de combinação deixa a referência original intacta. As divisões usam um índice temporário por operação.
 */
final class GitRewrite
{
    /** @throws GitReadException Se o intervalo estiver incompleto ou contiver merges. */
    public function entries(GitReader $git, string $base, string $head): array
    {
        $range = $git->commitId($base).'..'.$head;
        $rows = explode("\0", $git->read(['log', '--no-notes', '--no-show-signature', '--reverse', '-31', '-z',
            '--format=%H%x00%P%x00%an%x00%ae%x00%aI%x00%s%x00%B', $range, '--']));
        $items = [];
        $previous = $base;
        for ($i = 0; isset($rows[$i + 6]); $i += 7) {
            [$hash, $parent, $name, $email, $date, $subject, $message] = array_slice($rows, $i, 7);
            if (count($items) >= 30 || $parent !== $previous) {
                throw new GitReadException('Escolha uma base da branch atual e um intervalo linear de até 30 commits, sem merges.');
            }
            $items[$hash] = compact('hash', 'parent', 'name', 'email', 'date', 'subject', 'message');
            $previous = $hash;
        }
        if (! $items || $previous !== $head) {
            throw new GitReadException('Escolha como base um ancestral anterior à ponta da branch.');
        }

        return $items;
    }

    /** Cada commit deve aparecer uma vez, inclusive os descartados explicitamente. */
    public function plan(GitReader $git, string $base, string $head, array $steps): array
    {
        $entries = $this->entries($git, $base, $head);
        if (count($entries) !== count($steps)) {
            throw new GitReadException('O intervalo mudou. Confira a sequência novamente.');
        }
        $plan = [];
        $kept = false;
        foreach ($steps as $step) {
            $item = $entries[$step['hash']] ?? throw new GitReadException('Commit repetido ou fora da sequência.');
            unset($entries[$step['hash']]);
            $action = $step['step'];
            if (! $kept && in_array($action, ['fixup', 'squash'], true)) {
                throw new GitReadException('É preciso um commit anterior para juntar ou corrigir.');
            }
            if (in_array($action, ['edit', 'split'], true)) {
                $item['message'] = trim($step['message'] ?? '')."\n";
                if ($item['message'] === "\n") {
                    throw new GitReadException('Preencha a nova mensagem do commit.');
                }
            }
            if ($action === 'split') {
                $item['second'] = trim($step['second'] ?? '')."\n";
                $item['paths'] = $step['paths'] ?? [];
                if ($item['second'] === "\n" || ! $item['paths']) {
                    throw new GitReadException('Escolha os arquivos da primeira parte e preencha as duas mensagens.');
                }
                $this->partition($git, $item['parent'], $item['hash'], $item['paths']);
            }
            $kept = $kept || $action !== 'drop';
            $plan[] = ['step' => $action] + $item;
        }

        return $plan;
    }

    /** Reaplica cada diferença sobre a nova ponta. Não conserva assinaturas de commits reescritos. */
    public function replay(GitReader $git, string $base, array $plan): string
    {
        $tip = $base;
        $last = null;
        $env = $this->identity($git);
        foreach ($plan as $item) {
            $action = $item['step'];
            if ($action === 'drop') {
                continue;
            }
            $parent = $tip;
            if ($tip === $item['parent'] && $action === 'pick') {
                $tip = $item['hash'];
            } else {
                $tree = $this->merge($git, $tip, $item['hash'], $item['parent']);
                if ($action === 'squash' || $action === 'fixup') {
                    $parent = $last['parent'];
                    $message = $item['message'];
                    $item = $last;
                    if ($action === 'squash') {
                        $item['message'] = rtrim($last['message'])."\n\n".$message;
                    }
                }
                if ($action === 'split') {
                    $partial = $this->split($git, $tip, $tree, $item['paths']);
                    $parent = $this->commit($git, $partial, $parent, $item, $env);
                    $item['message'] = $item['second'];
                }
                $tip = $this->commit($git, $tree, $parent, $item, $env);
            }
            $last = ['parent' => $parent] + $item;
        }

        return $tip;
    }

    private function commit(GitReader $git, string $tree, string $parent, array $item, array $env): string
    {
        $author = ['GIT_AUTHOR_NAME' => $item['name'], 'GIT_AUTHOR_EMAIL' => $item['email'], 'GIT_AUTHOR_DATE' => $item['date']];

        return trim($git->write(['commit-tree', $tree, '-p', $parent, '-F', '-'], $item['message'], $author + $env));
    }

    /** @throws GitReadException Se as mudanças se sobrepuserem e exigirem resolução manual. */
    public function merge(GitReader $git, string $left, string $right, ?string $base = null): string
    {
        try {
            $tree = trim($git->write(['merge-tree', '--write-tree', '--no-messages',
                ...($base ? ['--merge-base='.$base] : []), $left, $right]));
        } catch (GitReadException) {
            throw new GitReadException('Não foi possível combinar os commits automaticamente. Confira os conflitos, a sequência e a versão do Git. As referências foram mantidas.');
        }
        if (! preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $tree)) {
            throw new GitReadException('O Git não retornou uma árvore válida para a nova revisão.');
        }

        return $tree;
    }

    /** Seleciona apenas caminhos do diff real e mantém os dois lados de uma renomeação no mesmo commit. */
    private function partition(GitReader $git, string $parent, string $target, array $paths): array
    {
        $rows = explode("\0", $git->read(['diff', '-M', '--name-status', '--no-textconv', '--no-ext-diff', '-z', $parent, $target, '--']));
        $parts = [];
        for ($i = 0; isset($rows[$i + 1]);) {
            $rename = $rows[$i++][0] === 'R';
            $before = $rename ? $rows[$i++] : null;
            $path = $rows[$i++];
            $parts[$path] = $rename ? [$before, $path] : [$path];
        }
        if (! $paths || array_diff($paths, array_keys($parts)) || ! array_diff(array_keys($parts), $paths)) {
            throw new GitReadException('A divisão precisa deixar pelo menos um arquivo alterado em cada parte.');
        }

        return array_merge(...array_map(static fn (string $path) => $parts[$path], $paths));
    }

    private function split(GitReader $git, string $parent, string $tree, array $paths): string
    {
        $paths = $this->partition($git, $parent, $tree, $paths);
        $temp = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh-rebase-'.bin2hex(random_bytes(16));
        if (! @mkdir($temp, 0700)) {
            throw new GitReadException('Não foi possível criar o índice temporário para a divisão.');
        }
        $index = $temp.DIRECTORY_SEPARATOR.'index';
        $env = ['GIT_INDEX_FILE' => $index];
        try {
            $git->write(['-c', 'core.splitIndex=false', 'read-tree', $parent], env: $env);
            $git->write(['-c', 'core.splitIndex=false', 'reset', '--quiet', '--pathspec-from-file=-',
                '--pathspec-file-nul', $tree], implode("\0", $paths)."\0", $env);

            return trim($git->write(['-c', 'core.splitIndex=false', 'write-tree'], env: $env));
        } finally {
            @unlink($index);
            @unlink($index.'.lock');
            @rmdir($temp);
        }
    }

    /** Identidade do repositório, com a conta autenticada para os campos ausentes. */
    public function identity(GitReader $git): array
    {
        $env = [];
        foreach (['name', 'email'] as $field) {
            if (! trim($git->read(['config', '--local', '--get', 'user.'.$field], optional: true) ?? '')) {
                $value = preg_replace('/[<>\x00-\x1f\x7f]/', '', auth()->user()->$field);
                $env['GIT_AUTHOR_'.strtoupper($field)] = $env['GIT_COMMITTER_'.strtoupper($field)] = $value;
            }
        }

        return $env;
    }
}
