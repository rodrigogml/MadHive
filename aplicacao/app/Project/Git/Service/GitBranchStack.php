<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/** Guarda dependências privadas entre branches locais. Desvincular altera apenas a árvore da conta. */
final class GitBranchStack
{
    public function __construct(private readonly GitIntegration $integration) {}

    /** @throws GitReadException Para ciclos, dependências ausentes, alteração concorrente ou rebase sem revisão. */
    public function execute(GitReader $git, string $action, array $input, array $state, Project $project): array
    {
        $store = new GitTaskStore($project->id, $git->common ?? $git->metadata, 'branches');
        $links = $store->load();
        $revision = $store->revision($links);
        $refs = [];
        foreach ($state['refs'] as $item) {
            if ($item['type'] === 'local') {
                $refs[$item['name']] = $item['hash'];
            }
        }
        if ($action === 'stack-list') {
            $items = [];
            foreach ($links as $child => $link) {
                $child = (string) $child;
                $parent = $link['parent'];
                $ahead = $behind = null;
                if (isset($refs[$parent], $refs[$child])) {
                    $counts = $git->read(['rev-list', '--left-right', '--count', $refs[$child].'...'.$refs[$parent], '--'], true);
                    if ($counts !== null) {
                        [$ahead, $behind] = array_map('intval', explode("\t", trim($counts)));
                    }
                }
                $items[] = compact('child', 'parent', 'ahead', 'behind');
            }

            return compact('items', 'revision');
        }
        if (($input['revision'] ?? null) !== $revision) {
            throw new GitReadException('A pilha mudou. Atualize a árvore de branches.');
        }
        $name = ['required', 'string', 'max:240', 'not_regex:/[\x00-\x20\x7f]/'];
        $data = validator($input, ['child' => $name] + match ($action) {
            'stack-link' => ['parent' => $name],
            'stack-update' => ['review' => ['required', 'string', 'size:64'], 'typed' => $name],
            default => [],
        }, ['*' => 'Confira os nomes das branches e a confirmação.'])->validate();
        $child = $data['child'];
        if ($action === 'stack-detach') {
            if (! isset($links[$child]) || ($input['confirmed'] ?? null) !== true) {
                throw new GitReadException('Confirme a remoção do vínculo da branch.');
            }
            unset($links[$child]);
            $store->save($links);

            return ['message' => 'Vínculo removido. A branch e os commits foram mantidos.'];
        }
        $parent = $data['parent'] ?? $links[$child]['parent'] ?? null;
        if (! isset($refs[$child], $refs[$parent])) {
            throw new GitReadException('Escolha duas branches locais existentes.');
        }
        $head = $refs[$child];
        $hash = $refs[$parent];
        $common = trim($git->read(['merge-base', '--all', $head, $hash], true) ?? '');
        if (! $common || str_contains($common, "\n")) {
            throw new GitReadException('A pilha exige uma única base comum disponível.');
        }
        if ($action === 'stack-link') {
            if (isset($links[$child]) || count($links) >= 30) {
                throw new GitReadException('Remova primeiro o vínculo anterior. Cada repositório aceita até 30 vínculos por conta.');
            }
            for ($candidate = $parent; $candidate !== null; $candidate = $links[$candidate]['parent'] ?? null) {
                if ($candidate === $child) {
                    throw new GitReadException('Essa dependência criaria um ciclo na pilha.');
                }
            }
            $links[$child] = ['parent' => $parent, 'base' => $common];
            $store->save($links);

            return ['message' => 'Dependência registrada. As branches foram preservadas.'];
        }
        if ($child !== $state['branch'] || $state['truncated'] || $state['head'] !== $head) {
            throw new GitReadException('Abra a branch filha e confira todas as alterações antes de atualizá-la.');
        }
        $preview = $this->integration->execute($git, 'integration-preview', ['strategy' => 'rebase', 'hash' => $hash], $project, $state);
        if (! $preview['canIntegrate']) {
            throw new GitReadException($preview['reason']);
        }
        if (preg_match('/(?:^|\x00)[a-zS] /', $git->read(['ls-files', '-v', '-z']))) {
            throw new GitReadException('Confira os arquivos ocultos do índice antes de atualizar a branch.');
        }

        // Só usar a base salva se ela estiver na filha e for posterior à bifurcação encontrada agora.
        $base = $common;
        foreach ([$links[$child]['base'], $links[$child]['pending'] ?? null] as $anchor) {
            if ($anchor && $anchor !== $base && $git->read(['merge-base', '--is-ancestor', $anchor, $head], true) !== null
                && $git->read(['merge-base', '--is-ancestor', $base, $anchor], true) !== null) {
                $base = $anchor;
            }
        }
        $commits = [];
        $raw = $git->read(['log', '--no-notes', '--no-show-signature', '-z', '--max-count=101',
            '--format=%H%x00%P%x00%s', $base.'..'.$head, '--']);
        $rows = explode("\0", $raw);
        for ($i = 0; isset($rows[$i + 2]); $i += 3) {
            if (str_contains($rows[$i + 1], ' ') || count($commits) >= 100) {
                throw new GitReadException('Atualize até 100 commits por vez, em uma sequência sem merges.');
            }
            $commits[] = ['hash' => $rows[$i], 'parent' => $rows[$i + 1], 'subject' => $rows[$i + 2]];
        }
        $commits = array_reverse($commits);
        // Na sequência linear, uma referência que contenha qualquer commit a reescrever também contém o primeiro.
        $published = $commits && $git->read(['for-each-ref', '--count=1', '--contains='.$commits[0]['hash'], '--format=%(refname)', 'refs/remotes']) !== '';
        $review = $store->revision([$revision, $state['version'], $child, $parent, $preview['review'], $base, $published]);
        if ($action === 'stack-preview') {
            return compact('child', 'parent', 'commits', 'published', 'review', 'base', 'common') + $preview;
        }
        if (($input['confirmed'] ?? null) !== true || $data['typed'] !== $child || ! hash_equals($review, $data['review'])) {
            throw new GitReadException('Confira a sequência e digite a branch filha para atualizar.');
        }
        // Uma pausa por conflito pode terminar em continuação ou cancelamento. Conferimos a ancestralidade na próxima atualização.
        $links[$child]['base'] = $base;
        $links[$child]['pending'] = $hash;
        $store->save($links);

        return $this->integration->updateStack($git, $preview, $base);
    }
}
