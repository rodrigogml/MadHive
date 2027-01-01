<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/**
 * Organiza as mudanças sem alterar o disco. Cada tarefa agrupa identificadores de trechos atuais
 * de uma branch. A publicação do preparo exige uma confirmação separada da escolha de trechos.
 */
final class GitTasks
{
    public const QUERIES = ['task-list', 'task-preview', 'stack-list', 'stack-preview'];

    public const ACTIONS = [
        ...self::QUERIES, 'task-create', 'task-delete', 'task-assign', 'task-prepare',
        'task-restore', 'stack-link', 'stack-detach', 'stack-update',
    ];

    public function __construct(
        private readonly GitStatus $status,
        private readonly GitTaskHunks $hunks,
        private readonly GitTaskIndex $index,
        private readonly GitBranchStack $stack,
    ) {}

    /** @throws GitReadException Para seleção obsoleta, tarefa de outra pasta ou preparo incompatível. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        if ($git->bare) {
            throw new GitReadException('Escolha uma pasta de trabalho para organizar tarefas.');
        }
        $state = $current ?? $this->status->snapshot($git, false);
        if (str_starts_with($action, 'stack-')) {
            return $this->stack->execute($git, $action, $input, $state, $project);
        }
        if (! $state['head'] || $state['branch'] === null || $state['operation']) {
            throw new GitReadException('Escolha uma branch com commits e sem operação em andamento.');
        }
        $store = new GitTaskStore($project->id, $git->directory, 'groups', $state['branch']);
        $backup = new GitTaskStore($project->id, $git->directory, 'index');
        $board = $store->load(['tasks' => [], 'owners' => []]);
        $revision = $store->revision($board);
        if ($action === 'task-list') {
            $catalog = $this->hunks->catalog($git, $state);
            $tasks = array_values($board['tasks']);
            $point = $this->index->restorePoint($git, $backup, $state);
            $restore = $point ? ['task' => $point['task'], 'previous' => $point['previous'], 'token' => $backup->revision($point)] : null;
            foreach ($catalog['hunks'] as &$hunk) {
                unset($hunk['header']);
                $hunk['task'] = $board['owners'][$hunk['id']] ?? '';
            }
            unset($hunk);

            return $catalog + compact('tasks', 'revision', 'restore');
        }
        if ($revision !== ($input['revision'] ?? null)) {
            throw new GitReadException('A organização desta branch mudou. Atualize a seleção.');
        }
        if (in_array($action, ['task-prepare', 'task-restore', 'task-delete'], true) && ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confira e confirme esta operação.');
        }
        $task = ['required', 'string', 'regex:/\A[a-f0-9]{32}\z/'];
        $review = ['required', 'string', 'size:64'];
        $data = validator($input, match ($action) {
            'task-create' => ['name' => ['required', 'string', 'max:100', 'not_regex:/[\p{Cc}]/u']],
            'task-assign' => ['task' => ['present', 'string', 'max:32'], 'ids' => ['required', 'list', 'min:1', 'max:2000'],
                'ids.*' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']],
            'task-delete', 'task-preview' => ['task' => $task],
            'task-prepare' => ['task' => $task, 'review' => $review],
            'task-restore' => ['review' => $review],
        }, ['*' => 'Confira o nome, a tarefa e os trechos escolhidos.'])->validate();
        $id = $data['task'] ?? '';
        if ($id !== '' && ! isset($board['tasks'][$id])) {
            throw new GitReadException('A tarefa não existe nesta branch.');
        }
        if ($action === 'task-restore') {
            return $this->index->restore($git, $backup, $state, $data['review']);
        }
        if ($action === 'task-create') {
            $name = trim($data['name']);
            if ($name === '' || mb_strtolower($name) === 'sem tarefa'
                || in_array($name, array_column($board['tasks'], 'name'), true) || count($board['tasks']) >= 50) {
                throw new GitReadException('Informe um nome distinto. O limite é de 50 tarefas por branch.');
            }
            $id = bin2hex(random_bytes(16));
            $board['tasks'][$id] = compact('id', 'name');
            $message = 'Tarefa criada nesta branch.';
        } elseif ($action === 'task-delete') {
            unset($board['tasks'][$id]);
            $board['owners'] = array_filter($board['owners'], static fn ($owner) => $owner !== $id);
            $message = 'Tarefa removida. Os trechos voltaram a ficar livres.';
        } else {
            $catalog = $this->hunks->catalog($git, $state);
            $currentIds = array_fill_keys(array_column($catalog['hunks'], 'id'), true);
            if ($action !== 'task-assign') {
                if ($catalog['truncated'] && in_array($id, array_diff_key($board['owners'], $currentIds), true)) {
                    throw new GitReadException('Há trechos da tarefa fora da consulta. Reduza o conjunto e confira a seleção completa.');
                }
                $patch = $this->hunks->select($catalog['hunks'], $board['owners'], $id);

                return $this->index->build($git, $backup, $state, $board['tasks'][$id]['name'], $patch, $data['review'] ?? null);
            }
            if (! $catalog['truncated']) {
                $board['owners'] = array_intersect_key($board['owners'], $currentIds);
            }
            foreach ($data['ids'] as $hunk) {
                if (! isset($currentIds[$hunk])) {
                    throw new GitReadException('Um dos trechos mudou ou deixou de existir. Confira novamente.');
                }
                if ($id === '') {
                    unset($board['owners'][$hunk]);
                } else {
                    $board['owners'][$hunk] = $id;
                }
            }
            if (count($board['owners']) > 2000) {
                throw new GitReadException('Reduza a seleção para até 2.000 trechos.');
            }
            $message = 'Organização salva. O preparo e o disco foram preservados.';
        }
        $store->save($board);

        return compact('id', 'message');
    }
}
