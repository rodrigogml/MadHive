<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Git\Service\GitCommit;
use App\Project\Git\Service\GitIndex;
use App\Project\Git\Service\GitIntegration;
use App\Project\Git\Service\GitInvestigation;
use App\Project\Git\Service\GitLargeFiles;
use App\Project\Git\Service\GitLocalFiles;
use App\Project\Git\Service\GitLocalRefs;
use App\Project\Git\Service\GitPortfolio;
use App\Project\Git\Service\GitReader;
use App\Project\Git\Service\GitRecovery;
use App\Project\Git\Service\GitRemotes;
use App\Project\Git\Service\GitRepositories;
use App\Project\Git\Service\GitReview;
use App\Project\Git\Service\GitShelves;
use App\Project\Git\Service\GitStatus;
use App\Project\Git\Service\GitTasks;
use App\Project\Git\Service\GitWorktrees;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use UnexpectedValueException;

/** Coordena alterações no repositório com o explorador. Apenas a rota de remotos pode iniciar conexões. */
final class ProjectGitLocalController
{
    private const FILES = ['init', 'ignore-preview', 'ignore', 'untrack', 'clean'];

    private const INDEX = ['stage', 'unstage', 'restore', 'index-text', 'restore-text', 'disk-review'];

    private const COMMIT = ['commit-preview', 'commit', 'identity'];

    private const REFS = [
        'checkout', 'branch-create', 'branch-checkout', 'branch-rename', 'branch-delete',
        'tag-create', 'tag-delete', 'tag-verify', 'stash-list', 'stash-files',
        'stash-push', 'stash-apply', 'stash-pop', 'stash-drop',
    ];

    public const REMOTE = [
        ...GitLargeFiles::REMOTE,
        ...GitPortfolio::REMOTE,
        ...GitRemotes::ACTIONS,
    ];

    private const REMOTE_QUERIES = [
        ...GitLargeFiles::REMOTE_QUERIES, ...GitPortfolio::REMOTE_QUERIES, ...GitRemotes::QUERIES,
    ];

    private const QUERIES = [
        'commit-preview', 'tag-verify', 'stash-list', 'stash-files', 'ignore-preview', 'disk-review',
        ...GitIntegration::QUERIES, ...GitReview::QUERIES, ...GitWorktrees::QUERIES,
        ...GitTasks::QUERIES, ...GitLargeFiles::QUERIES, ...GitPortfolio::QUERIES,
        ...GitRecovery::QUERIES, ...GitShelves::QUERIES, ...GitInvestigation::ACTIONS,
    ];

    public const ACTIONS = [
        ...self::FILES, ...self::INDEX, ...self::COMMIT, ...self::REFS, ...GitIntegration::ACTIONS,
        ...GitReview::QUERIES,
        ...GitWorktrees::ACTIONS,
        ...GitTasks::ACTIONS,
        ...GitLargeFiles::ACTIONS,
        ...GitPortfolio::ACTIONS,
        ...GitRecovery::ACTIONS,
        ...GitShelves::ACTIONS,
        ...GitInvestigation::ACTIONS,
    ];

    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitStatus $status,
    ) {}

    public function remote(Request $request, string $project, string $action): JsonResponse
    {
        return $this($request, $project, 'remote-'.$action);
    }

    /** Retorna 409 quando o estado mudou e 422 para instruções inválidas ou recusadas pelo Git local. */
    public function __invoke(Request $request, string $project, string $action): JsonResponse
    {
        $record = Project::query()->find($project, ['id', 'path']);
        abort_unless($record && $record->id === $project, 404, 'Projeto não encontrado.');
        $query = str_starts_with($action, 'remote-')
            ? in_array(substr($action, 7), self::REMOTE_QUERIES, true)
            : in_array($action, self::QUERIES, true);
        $request->validate([
            'root' => ['present', 'string', 'max:4096'],
            'version' => [$query || in_array($action, ['init', 'remote-clone'], true) ? 'nullable' : 'required', 'string', 'max:64'],
        ]);
        $input = $request->all();
        $root = $request->input('root');
        try {
            if ($query) {
                $git = $this->repositories->open($record->path, $root);
                $result = $this->dispatch($git, $action, $input, $record);
            } else {
                $result = Cache::lock('project-files:'.$record->id, 300)->get(function () use ($record, $root, $action, $input) {
                    if ($action === 'remote-clone') {
                        return app(GitRemotes::class)->cloneInto($record, $root, $input);
                    }
                    if ($action === 'init') {
                        return app(GitLocalFiles::class)->initialize($record, $root, $input);
                    }
                    $git = $this->repositories->open($record->path, $root);
                    if ($git->bare) {
                        throw new GitReadException('Este repositório sem cópia de trabalho permite somente consultas.');
                    }
                    $lock = Cache::lock('project-git:'.hash('sha256', $git->common ?? $git->metadata), 300);

                    return $lock->get(function () use ($git, $action, $input, $record) {
                        $current = $this->status->snapshot($git, false);
                        if (! hash_equals($current['version'], $input['version'])) {
                            abort(409, 'O estado do Git mudou. Atualize o painel e confira a operação novamente.');
                        }
                        if ($action === 'stash-push' && $current['truncated']) {
                            throw new GitReadException('A lista de alterações está incompleta. Reduza as mudanças antes de guardar o stash.');
                        }
                        if ($action === 'clean' || $action === 'restore') {
                            $disk = app(GitIndex::class)->diskReview($git, $action === 'clean' ? [$input['path'] ?? null] : ($input['paths'] ?? null));
                            if ($disk !== ($input['diskVersion'] ?? null)) {
                                abort(409, 'O destino mudou. Confira o arquivo no disco antes de confirmar novamente.');
                            }
                        }

                        if ($current['operation'] !== null && in_array($action, [
                            'checkout', 'branch-checkout', 'branch-rename', 'stash-push', 'stash-apply', 'stash-pop',
                            'commit', 'remote-push', 'integrate',
                        ], true)) {
                            throw new GitReadException('Conclua a operação em andamento antes de alterar a área de trabalho.');
                        }

                        return $this->dispatch($git, $action, $input, $record, $current);
                    });
                });
            }
            if ($result === false) {
                abort(409, 'Há outra operação em andamento. Aguarde e tente novamente.');
            }

            return response()->json($result, options: JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (GitReadException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'A pasta do repositório não está disponível.'], 422);
        }
    }

    private function dispatch(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        return match (true) {
            in_array($action, GitWorktrees::ACTIONS, true) => app(GitWorktrees::class)->execute($git, $action, $input, $project),
            in_array($action, GitTasks::ACTIONS, true) => app(GitTasks::class)->execute($git, $action, $input, $project, $current),
            in_array($action, GitLargeFiles::ACTIONS, true)
                || (str_starts_with($action, 'remote-') && in_array(substr($action, 7), GitLargeFiles::REMOTE, true)) => app(GitLargeFiles::class)->execute($git, $action, $input, $project, $current),
            in_array($action, GitPortfolio::ACTIONS, true)
                || (str_starts_with($action, 'remote-') && in_array(substr($action, 7), GitPortfolio::REMOTE, true)) => app(GitPortfolio::class)->execute($git, $action, $input, $project, $current),
            in_array($action, GitReview::QUERIES, true) => app(GitReview::class)->execute($git, $action, $input, $project),
            in_array($action, GitRecovery::ACTIONS, true) => app(GitRecovery::class)->execute($git, $action, $input, $project, $current),
            in_array($action, GitShelves::ACTIONS, true) => app(GitShelves::class)->execute($git, $action, $input, $project, $current),
            in_array($action, GitInvestigation::ACTIONS, true) => app(GitInvestigation::class)->execute($git, $action, $input, $project, $current),
            str_starts_with($action, 'remote-') => app(GitRemotes::class)->execute($git, $project, substr($action, 7), $input),
            in_array($action, GitIntegration::ACTIONS, true) => app(GitIntegration::class)->execute($git, $action, $input, $project, $current),
            in_array($action, self::INDEX, true) => app(GitIndex::class)->execute($git, $action, $input, $project, $current),
            in_array($action, self::COMMIT, true) => app(GitCommit::class)->execute($git, $action, $input),
            in_array($action, self::REFS, true) => app(GitLocalRefs::class)->execute($git, $action, $input),
            default => app(GitLocalFiles::class)->execute($git, $action, $input, $project, $current),
        };
    }
}
