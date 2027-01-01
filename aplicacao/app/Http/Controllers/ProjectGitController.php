<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Git\Service\GitComparison;
use App\Project\Git\Service\GitHistory;
use App\Project\Git\Service\GitRepositories;
use App\Project\Git\Service\GitStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UnexpectedValueException;

/** Consultas Git do projeto selecionado. A interface escolhe a finalidade da leitura e nunca fornece argumentos de execução. */
final class ProjectGitController
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitStatus $status,
        private readonly GitHistory $history,
        private readonly GitComparison $comparison,
    ) {}

    /** Responde 404 para projeto ausente e 422 para consulta inválida ou repositório indisponível. */
    public function __invoke(Request $request, string $project, string $operation): JsonResponse
    {
        $record = Project::query()->find($project, ['id', 'path']);
        abort_unless($record && $record->id === $project, 404, 'Projeto não encontrado.');
        $path = ['nullable', 'string', 'max:4096'];
        $revision = ['required', 'string', 'max:90'];
        $input = $request->validate(['root' => $path] + match ($operation) {
            'status' => ['ignored' => ['sometimes', 'boolean:strict'], 'folder' => $path],
            'history' => GitHistory::filterRules() + [
                'offset' => ['sometimes', 'integer:strict', 'min:0', 'max:1000000'],
                'stashes' => ['sometimes', 'boolean:strict'],
            ],
            'tree' => ['ref' => $revision, 'path' => $path],
            'commit' => ['hash' => $revision, 'parent' => ['nullable', 'string', 'max:64']],
            'changes' => ['from' => $revision, 'to' => $revision],
            'compare' => ['from' => $revision, 'to' => $revision, 'path' => ['required', 'string', 'max:4096'], 'oldPath' => $path],
        }, [
            '*.required' => 'Informe o arquivo e as revisões a consultar.',
            '*.string' => 'O caminho e a revisão devem ser fornecidos como texto.',
            '*.max' => 'O valor informado ultrapassa o limite da consulta.',
            'mode.*' => 'Escolha o histórico local, a enviar ou a receber.',
            'offset.*' => 'A posição no histórico é inválida.',
        ]);
        foreach (['path', 'oldPath'] as $key) {
            $this->repositories->validatePath($input[$key] ?? '');
        }
        try {
            $roots = $operation === 'status' || ! array_key_exists('root', $input)
                ? $this->repositories->roots($record->path) : [];
            $root = array_key_exists('root', $input) ? ($input['root'] ?? '') : ($roots[0] ?? '');
            if (array_key_exists('folder', $input)) {
                $root = $this->repositories->rootFor($record->path, $input['folder'] ?? '');
            }
            if (! in_array($root, $roots, true)) {
                $roots[] = $root;
            }
            $git = $this->repositories->open($record->path, $root);
            $result = match ($operation) {
                'status' => compact('roots', 'root') + $this->status->snapshot($git, $input['ignored'] ?? false),
                'history' => $this->history->page($git, $input),
                'tree' => $this->history->tree($git, $input['ref'], $input['path'] ?? ''),
                'commit' => $this->history->commit($git, $input['hash'], $input['parent'] ?? null),
                'changes' => $this->history->changes($git, $input['from'], $input['to']),
                'compare' => $this->comparison->pair($git, $input) + (config('madhive.git.diff') ? ['external' => true] : []),
            };

            return response()->json($result, options: JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (GitReadException $error) {
            return response()->json(['message' => $error->getMessage()], 422);
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'A pasta do repositório não está disponível.'], 422);
        }
    }
}
