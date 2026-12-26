<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Project\Entity\Project;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectLogo;
use ErrorException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Opis\JsonSchema\Validator;

/** O seletor recebe apenas a identidade. Só a edição consulta o diretório e só a rota de imagem entrega os pixels. */
final class ProjectController
{
    public function __construct(private ProjectDirectory $directory, private ProjectLogo $logos) {}

    public function index(): JsonResponse
    {
        $projects = Project::query()->orderBy('name')->orderBy('id')->get(['id', 'name', 'logo']);

        return response()->json($projects);
    }

    public function show(string $project): JsonResponse
    {
        return response()->json($this->find($project));
    }

    public function store(Request $request): JsonResponse
    {
        $project = new Project;
        $project->id = (string) Str::uuid();

        return $this->save($request, $project);
    }

    public function update(Request $request, string $project): JsonResponse
    {
        return $this->save($request, $this->find($project));
    }

    public function destroy(string $project): Response
    {
        $this->find($project)->delete();

        return response()->noContent();
    }

    public function logo(string $project): Response
    {
        $record = $this->find($project, withLogo: true);
        abort_if($record->logo_data === null, 404);
        [$header, $base64] = explode(',', $record->logo_data, 2);

        return response(base64_decode($base64, true), 200, [
            'Content-Type' => substr($header, strlen('data:'), -strlen(';base64')),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function find(string $id, bool $withLogo = false): Project
    {
        $columns = ['id', 'name', 'logo', 'path'];
        if ($withLogo) {
            $columns[] = 'logo_data';
        }
        $project = Project::query()->find($id, $columns);
        // Impede que uma collation permissiva do MySQL aceite outra grafia na URL.
        abort_unless($project && $project->id === $id, 404, 'Projeto não encontrado.');

        return $project;
    }

    private function save(Request $request, Project $project): JsonResponse
    {
        $input = $request->validate([
            'name' => ['bail', 'required', 'string', 'max:160', 'not_regex:/[\x00-\x1f\x7f]/'],
            'path' => ['bail', 'required', 'string', 'max:4096'],
            'logo' => ['present', 'nullable', 'string'],
        ], [
            'name.*' => 'Informe um nome de projeto com até 160 caracteres.',
            'path.*' => 'Informe o caminho da pasta do projeto no servidor.',
            'logo.*' => 'Escolha uma imagem ou remova o logo.',
        ]);

        $project->name = $input['name'];
        $project->assignDirectory($this->directory->validate($input['path']));
        $this->logos->apply($project, $input['logo']);

        try {
            $project->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['path' => 'Esta pasta já está cadastrada em outro projeto.']);
        }

        return response()->json($this->find($project->id), $project->wasRecentlyCreated ? 201 : 200);
    }

    public function briefing(string $project): JsonResponse
    {
        $path = $this->find($project)->briefingPath();
        if ($path === null) {
            return response()->json(['message' => 'Briefing não encontrado.'], 404);
        }

        try {
            $document = json_decode(file_get_contents($path), flags: JSON_THROW_ON_ERROR);
            $schema = json_decode(file_get_contents(base_path('../docs/discovery/descoberta.schema.json')), flags: JSON_THROW_ON_ERROR);
            if ((new Validator)->validate($document, $schema)->isValid()) {
                return response()->json($document);
            }
        } catch (ErrorException|JsonException $exception) {
            report($exception);
        }

        return response()->json(['message' => 'Não foi possível ler o Briefing. Verifique o formato do documento.'], 500);
    }
}
