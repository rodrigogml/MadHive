<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Knowledge\Service\KnowledgeCatalog;
use App\Project\Entity\Project;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFileAccess;
use App\Project\Service\ProjectFileOperations;
use App\Project\Service\ProjectLogo;
use ErrorException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use JsonException;
use Opis\JsonSchema\Exceptions\SchemaException;
use Opis\JsonSchema\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;
use UnexpectedValueException;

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

    public function briefingKnowledge(string $project, KnowledgeCatalog $catalog): JsonResponse
    {
        $record = $this->find($project);
        try {
            return response()->json($catalog->read(withMadHiveExtension: $record->usesMadHiveBriefing()));
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'O catálogo de definições está indisponível.'], 422);
        }
    }

    /** Lista ou pesquisa o projeto. Retorna 404 para projeto ausente, 422 para consulta inválida e 403 para pasta inacessível. */
    public function files(Request $request, string $project): JsonResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => ['nullable', 'string', 'max:4096'],
            'offset' => ['sometimes', 'required', 'integer', 'min:0'],
            'q' => ['nullable', 'string', 'max:255'],
            'scope' => ['sometimes', 'string', 'in:folder,project'],
            'sort' => ['sometimes', 'string', 'in:name,size,modifiedAt'],
            'direction' => ['sometimes', 'string', 'in:asc,desc'],
            'all' => ['sometimes', 'boolean'],
        ], [
            'path.*' => 'Informe um caminho relativo de até 4096 caracteres.',
            'offset.*' => 'A posição na lista de arquivos é inválida.',
            'q.*' => 'Pesquise por um nome de até 255 caracteres.',
            'scope.*' => 'Escolha entre a pasta atual e o projeto.',
            'sort.*' => 'Ordene por nome, tamanho ou data de modificação.',
            'direction.*' => 'Escolha a ordem crescente ou decrescente.',
            'all.*' => 'A opção de selecionar todos é inválida.',
        ]);

        try {
            return response()->json($this->directory->projectEntries(
                $record->path, $input['path'] ?? '', (int) ($input['offset'] ?? 0),
                $request->only(['q', 'scope', 'sort', 'direction', 'all']),
            ));
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'Não foi possível acessar esta pasta do projeto.'], 403);
        }
    }

    /** Entrega os bytes de um arquivo regular à PWA para o compartilhamento nativo (404 se indisponível). */
    public function shareFileContent(Request $request, string $project, ProjectFileAccess $files): BinaryFileResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => ['nullable', 'string', 'max:4096'],
            'name' => ['required', 'string', 'max:4096'],
        ]);
        $name = $input['name'];
        try {
            $paths = $files->paths($record, $input['path'] ?? '', [$name]);
        } catch (UnexpectedValueException) {
            abort(404, 'Arquivo indisponível.');
        }

        return response()->download($paths[$name], $name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Recebe nomes de uma pasta ou entradas de várias origens. Com progress, cada linha contém um resultado.
     * Conflitos sem resolução retornam JSON e HTTP 409 antes de iniciar a transmissão ou alterar o lote.
     */
    public function fileOperation(Request $request, string $project, ProjectFileOperations $operations): JsonResponse|StreamedResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'operation' => ['required', 'in:copy,move,delete'],
            'path' => ['nullable', 'string', 'max:4096', 'prohibits:entries'],
            'destination' => ['nullable', 'string', 'max:4096'],
            'items' => ['required_without:entries', 'prohibits:entries', 'array', 'list', 'min:1'],
            'entries' => ['required_without:items', 'array', 'list', 'min:1'],
            'conflict' => ['nullable', 'in:rename,skip,replace'],
            'progress' => ['sometimes', 'boolean'],
        ], [
            'operation.*' => 'Escolha uma operação de arquivo válida.',
            'path.*' => 'Informe a pasta da seleção ou as origens de cada item.',
            'destination.*' => 'Informe uma pasta de destino relativa à raiz do projeto.',
            'items.*' => 'Selecione os itens da pasta ou da busca.',
            'entries.*' => 'Selecione os itens da pasta ou da busca.',
            'conflict.*' => 'Escolha como resolver os conflitos de nome.',
            'progress.*' => 'A opção de progresso é inválida.',
        ]);
        $entries = $input['entries'] ?? array_map(static fn ($name) => [
            'path' => $input['path'] ?? '', 'name' => $name,
        ], $input['items']);
        $lock = Cache::lock('project-files:'.$record->id, 120);
        if (! $lock->get()) {
            return response()->json(['message' => 'Há outra operação de arquivos em andamento.'], 409);
        }
        $streaming = false;
        try {
            $plan = $operations->plan($record->path, $entries, $input['operation'],
                $input['destination'] ?? '', $input['conflict'] ?? null, $lock);
            if ($plan['conflicts'] !== []) {
                return response()->json($plan, 409);
            }
            if (! ($input['progress'] ?? false)) {
                $results = [];
                foreach ($plan['results'] as $result) {
                    if (isset($input['items'])) {
                        unset($result['path']);
                    }
                    $results[] = $result;
                }

                return response()->json(['conflicts' => [], 'results' => $results]);
            }

            // O Laravel envia o corpo depois que o controlador retorna. O bloqueio acompanha a execução.
            $response = response()->stream(static function () use ($plan, $lock): void {
                $previous = ignore_user_abort(true);
                try {
                    foreach ($plan['results'] as $result) {
                        echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                        if (ob_get_level() && ! app()->runningUnitTests()) {
                            ob_flush();
                        }
                        flush();
                    }
                } finally {
                    $lock->release();
                    ignore_user_abort((bool) $previous);
                }
            }, 200, ['Content-Type' => 'application/x-ndjson', 'X-Accel-Buffering' => 'no']);
            $streaming = true;

            return $response;
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'Não foi possível acessar uma das pastas do projeto.'], 403);
        } finally {
            if (! $streaming) {
                $lock->release();
            }
        }
    }

    public function briefing(string $project): JsonResponse
    {
        $record = $this->find($project);
        try {
            $path = $record->briefingPath();
            if ($path === null) {
                return response()->json(['message' => 'Briefing não encontrado.'], 404);
            }
            $document = json_decode(file_get_contents($path));
        } catch (UnexpectedValueException|ErrorException) {
            return response()->json(['message' => 'Não foi possível acessar o arquivo do Briefing.'], 403);
        }

        try {
            $schema = json_decode(file_get_contents(base_path('../docs/discovery/descoberta.schema.json')), flags: JSON_THROW_ON_ERROR);
            if (is_object($document) && (new Validator)->validate($document, $schema)->isValid()) {
                return response()->json($document);
            }
        } catch (ErrorException|JsonException|SchemaException $exception) {
            report($exception);

            return response()->json(['message' => 'Não foi possível validar o Briefing.'], 500);
        }

        return response()->json(['message' => 'Não foi possível ler o Briefing. Verifique o formato do documento.'], 422);
    }
}
