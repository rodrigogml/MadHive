<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/** Separa a inspeção de arquivos locais das ações explícitas sobre objetos, travas e o espelho SVN. */
final class GitLargeFiles
{
    public const QUERIES = ['large-list', 'large-inspect', 'large-svn'];

    public const ACTIONS = [...self::QUERIES, 'large-stage', 'large-checkout', 'large-collapse'];

    public const REMOTE_QUERIES = ['lfs-locks'];

    public const REMOTE = [...self::REMOTE_QUERIES, 'lfs-fetch', 'lfs-push', 'lfs-lock', 'lfs-unlock', 'svn-fetch'];

    public function __construct(
        private readonly GitLfsObjects $objects,
        private readonly GitLfsTransfer $transfer,
        private readonly GitSvnBridge $svn,
    ) {}

    /** @throws GitReadException Se o objeto ou o destino mudou desde a inspeção ou o recurso não está habilitado. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        if ($git->bare) {
            throw new GitReadException('Selecione uma cópia de trabalho para consultar arquivos grandes.');
        }
        if ($action === 'large-list') {
            $data = validator($input, ['query' => ['nullable', 'string', 'max:4096'], 'offset' => ['sometimes', 'integer:strict', 'min:0']])->validate();

            return $this->objects->inventory($git, $data['query'] ?? '', $data['offset'] ?? 0)
                + ['targets' => $this->transfer->targets($git, $project), 'svn' => $this->svn->availability($project, $input['root'])];
        }
        if (! in_array($action, [...self::QUERIES, 'remote-lfs-locks'], true)) {
            if (($input['confirmed'] ?? null) !== true || $current === null || $current['operation'] !== null) {
                throw new GitReadException('Conclua a operação em andamento e confirme a seleção.');
            }
            $git->guardWrite();
        }
        if ($action === 'large-svn' || $action === 'remote-svn-fetch') {
            return $this->svn->execute($git, $project, $input, $action === 'remote-svn-fetch');
        }
        $path = validator($input, ['path' => ['required', 'string', 'max:4096']])->validate()['path'];
        $item = $this->objects->inspect($git, $path);
        if ($action === 'large-inspect') {
            return $item;
        }
        if (($input['review'] ?? null) !== $item['review']) {
            throw new GitReadException('O arquivo ou o objeto Git LFS mudou. Confira a seleção novamente.');
        }
        if (str_starts_with($action, 'remote-')) {
            return $this->transfer->execute($git, $project, $action, $input, $item);
        }

        return $this->objects->change($git, $action, $item);
    }
}
