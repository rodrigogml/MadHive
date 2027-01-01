<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/**
 * Coordena as listas de trabalho, prateleiras e a linha do tempo privada. A gravação do acervo
 * não afeta o Git. A aplicação em disco e a troca de branch exigem confirmação independente.
 */
final class GitShelves
{
    public const QUERIES = ['shelf-list', 'shelf-read', 'patch-export', 'patch-preview', 'version-preview'];

    public const ACTIONS = [...self::QUERIES, 'shelf-save', 'shelf-delete', 'patch-apply', 'version-recover', 'stash-branch'];

    public function __construct(
        private readonly GitReviewedPatch $patches,
        private readonly GitFileRecovery $recovery,
        private readonly GitLocalRefs $refs,
    ) {}

    /** @throws GitReadException Para prévias obsoletas, operações simultâneas ou entradas indisponíveis. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        if ($git->bare) {
            throw new GitReadException('Selecione uma cópia de trabalho para acessar as prateleiras.');
        }
        $store = new GitShelfStore($project->id, $git);
        if (in_array($action, ['patch-apply', 'version-recover', 'stash-branch', 'shelf-delete'], true)
            && ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confira e confirme a operação antes de continuar.');
        }
        if (in_array($action, ['patch-apply', 'version-recover', 'stash-branch'], true)
            && ($current === null || $current['operation'] !== null || $current['truncated']
                || in_array(true, array_column($current['changes'], 'conflict'), true))) {
            throw new GitReadException('Conclua a operação em andamento e confira a lista completa de alterações.');
        }
        if ($action === 'stash-branch') {
            return $this->refs->execute($git, $action, $input);
        }
        if ($action === 'shelf-list') {
            return ['items' => $store->catalog()];
        }

        $id = ['string', 'regex:/\A[a-f0-9]{32}\z/'];
        $paths = ['paths' => ['required', 'list', 'min:1', 'max:50'], 'paths.*' => ['required', 'string', 'max:4096']];
        $path = ['required', 'string', 'max:4096'];
        $patch = ['required', 'string', 'max:1048576'];
        $confirm = ['review' => ['required', 'string', 'size:64'], ...$paths];
        $data = validator($input, match ($action) {
            'shelf-read', 'shelf-delete' => ['id' => ['required', ...$id]],
            'shelf-save' => [
                'name' => ['required', 'string', 'max:120', 'not_regex:/[\x00-\x1f]/'],
                'kind' => ['required', 'in:list,patch,snapshot'],
                ...match ($input['kind'] ?? null) {
                    'list' => $paths,
                    'patch' => ['patch' => $patch],
                    'snapshot' => ['path' => $path],
                    default => [],
                },
            ],
            'patch-export' => ['source' => ['required', 'in:disk,staged,total'], ...$paths],
            'patch-preview', 'patch-apply' => [
                'patch' => $patch, 'reverse' => ['required', 'boolean:strict'],
                ...($action === 'patch-apply' ? $confirm : []),
            ],
            'version-preview', 'version-recover' => [
                'path' => $path, 'copy' => ['sometimes', ...$path],
                'id' => ['required_without:hash', 'prohibits:hash', ...$id],
                'hash' => ['required_without:id', 'string', 'max:64'],
                ...($action === 'version-recover' ? $confirm : []),
            ],
            default => throw new GitReadException('Operação de prateleiras desconhecida.'),
        }, ['*' => 'Confira os dados, a origem e a seleção de arquivos.'])->validate();

        return match ($action) {
            'shelf-read' => $store->get($data['id']),
            'shelf-delete' => $this->remove($store, $data['id']),
            'shelf-save' => $this->save($git, $store, $data),
            'patch-export' => $this->patches->export($git, $data['paths'], $data['source']),
            'patch-preview', 'patch-apply' => $this->patches->apply($git, $data['patch'], $data['reverse'],
                $action === 'patch-apply' ? $data : null),
            'version-preview', 'version-recover' => $this->recovery->recover($git, $store, $data, $action === 'version-recover'),
        };
    }

    private function save(GitReader $git, GitShelfStore $store, array $data): array
    {
        $kind = $data['kind'];
        $name = trim($data['name']);
        if ($kind === 'snapshot') {
            $id = $this->recovery->snapshot($git, $store, $data['path'], $name);
        } elseif ($kind === 'patch') {
            $files = $this->patches->inspect($git, $data['patch']);
            $id = $store->put($kind, $name, array_column($files, 'path'), $data['patch']);
        } else {
            $this->patches->guardPaths($git, $data['paths']);
            $id = $store->put($kind, $name, $data['paths']);
        }

        return ['id' => $id, 'message' => 'Entrada guardada. O disco e a preparação foram preservados.'];
    }

    private function remove(GitShelfStore $store, string $id): array
    {
        $store->delete($id);

        return ['message' => 'Entrada removida da coleção privada.'];
    }
}
