<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Project\Entity\Project;
use App\Project\Service\ProjectFileDownload;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;
use App\Project\Service\ProjectTextEditor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;

/** Visualização, criação, renomeação e transferência de arquivos da pasta cadastrada do projeto. */
final class ProjectFileController
{
    private const PATH = ['nullable', 'string', 'max:4096'];

    /**
     * Lê um item da pasta ou da busca. O modo paginado aceita uma posição em bytes ou o fim
     * exclusivo do trecho anterior. Retorna HTTP 404 se indisponível e 422 para opções inválidas.
     */
    public function preview(Request $request, string $project, ProjectFilePreview $preview): JsonResponse|BinaryFileResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => self::PATH,
            'name' => ['required', 'string', 'max:4096'],
            'paged' => ['sometimes', 'boolean:strict'],
            'asText' => ['sometimes', 'boolean:strict'],
            'asHex' => ['sometimes', 'boolean:strict', 'prohibits:asText,encoding,before,sheet'],
            'sheet' => ['sometimes', 'prohibited_unless:paged,true', 'integer:strict', 'min:0'],
            'encoding' => ['sometimes', 'string', 'in:utf-8,windows-1252,iso-8859-1,utf-16le,utf-16be'],
            'offset' => ['sometimes', 'prohibited_unless:paged,true', 'integer:strict', 'min:0', 'prohibits:before'],
            'before' => ['sometimes', 'prohibited_unless:paged,true', 'integer:strict', 'min:1'],
            'version' => ['sometimes', 'prohibited_unless:paged,true', 'string', 'max:128'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'name.*' => 'Informe o nome do arquivo a visualizar.',
            'paged.*' => 'Informe se aceita a leitura por trechos.',
            'asText.*' => 'Informe se deseja abrir como texto.',
            'asHex.*' => 'Escolha somente a leitura hexadecimal.',
            'sheet.*' => 'Escolha uma aba válida da planilha.',
            'encoding.*' => 'Escolha uma codificação de texto suportada.',
            'offset.*' => 'Informe somente a posição inicial ou o fim do trecho.',
            'before.*' => 'Informe uma posição final positiva em bytes.',
            'version.*' => 'Informe a versão recebida na leitura anterior.',
        ]);

        try {
            return $preview->read($record, $input['path'] ?? '', $input['name'], $input);
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'Arquivo indisponível. Atualize a lista e tente novamente.'], 404);
        }
    }

    /** Uma gravação só substitui o documento integral identificado pela versão recebida na abertura. */
    public function save(Request $request, string $project, ProjectTextEditor $editor): JsonResponse
    {
        return $this->writeDocument($request, $project, $editor, create: false);
    }

    /** Cria um arquivo em uma pasta existente. A substituição exige confirmação separada pelo endpoint de gravação. */
    public function create(Request $request, string $project, ProjectTextEditor $editor): JsonResponse
    {
        return $this->writeDocument($request, $project, $editor, create: true);
    }

    private function writeDocument(Request $request, string $project, ProjectTextEditor $editor, bool $create): JsonResponse
    {
        $record = $this->find($project);
        $input = Validator::make($request->json()->all(), [
            'path' => self::PATH,
            'name' => ['required', 'string', $create ? 'max:255' : 'max:4096'],
            'text' => ['present', 'string'],
            'version' => $create ? ['missing'] : ['required', 'string', 'max:128'],
            'asText' => ['sometimes', 'required', 'boolean:strict'],
            'offset' => ['missing'],
            'before' => ['missing'],
            'page' => ['missing'],
            'paged' => ['missing'],
            'encoding' => ['missing'],
            'asHex' => ['missing'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'name.*' => $create ? 'Informe um nome de arquivo com até 255 caracteres.' : 'Informe o nome do arquivo a salvar.',
            'text.*' => 'Informe o texto completo do arquivo.',
            'version.*' => $create ? 'A criação não aceita uma versão anterior.' : 'Informe a versão recebida ao abrir o arquivo.',
            'asText.*' => 'Informe se o arquivo foi aberto como texto.',
            '*.missing' => 'Envie somente o texto integral em UTF-8.',
        ])->validate();

        return $this->write($record, function () use ($record, $input, $editor, $create) {
            // Uma troca de raiz ou remoção do cadastro precisa aguardar a publicação no disco.
            return DB::transaction(function () use ($record, $input, $editor, $create) {
                $current = Project::query()->sharedLock()->find($record->id, ['id', 'path']);
                if (! $current || $current->id !== $record->id || $current->path !== $record->path) {
                    return response()->json(['message' => 'O projeto mudou. Confira a pasta antes de salvar.'], 409);
                }
                if ($create) {
                    return $editor->create($current, $input['path'] ?? '', $input['name'], $input['text'], $input['asText'] ?? false);
                }
                try {
                    return $editor->save($current, $input['path'] ?? '', $input['name'], $input['text'],
                        $input['version'], $input['asText'] ?? false);
                } catch (UnexpectedValueException) {
                    return response()->json(['message' => 'Arquivo indisponível. Confira se ele foi movido ou removido.'], 404);
                }
            });
        });
    }

    public function folder(Request $request, string $project, ProjectFileWriter $writer): JsonResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => self::PATH,
            'name' => ['required', 'string', 'max:255'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'name.*' => 'Informe um nome de pasta com até 255 caracteres.',
        ]);

        return $this->write($record, fn () => $writer->folder($record->path, $input['path'] ?? '', $input['name']), 201);
    }

    public function rename(Request $request, string $project, ProjectFileWriter $writer): JsonResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => self::PATH,
            'name' => ['required', 'string', 'max:4096'],
            'newName' => ['required', 'string', 'max:255'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'name.*' => 'Selecione o item a renomear.',
            'newName.*' => 'Informe um novo nome com até 255 caracteres.',
        ]);

        return $this->write($record, fn () => $writer->rename(
            $record->path, $input['path'] ?? '', $input['name'], $input['newName'],
        ));
    }

    public function upload(Request $request, string $project, ProjectFileWriter $writer): JsonResponse
    {
        $record = $this->find($project);
        $file = $request->file('file');
        if ($file instanceof UploadedFile && in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return response()->json(['message' => 'O arquivo excede o limite de envio do servidor.'], 413);
        }
        $input = $request->validate([
            'path' => self::PATH,
            'file' => ['required', 'file'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'file.*' => 'Escolha um arquivo e tente enviá-lo novamente.',
        ]);

        return $this->write($record, fn () => $writer->upload($record->path, $input['path'] ?? '', $input['file']), 201);
    }

    public function download(Request $request, string $project, ProjectFileDownload $download): BinaryFileResponse
    {
        $record = $this->find($project);
        $input = $request->validate([
            'path' => [...self::PATH, 'prohibits:entries'],
            'items' => ['required_without:entries', 'prohibits:entries', 'array', 'list', 'min:1'],
            'entries' => ['required_without:items', 'array', 'list', 'min:1'],
        ], [
            'path.*' => 'Informe uma pasta relativa à raiz do projeto.',
            'items.*' => 'Selecione os itens da pasta ou da busca para baixar.',
            'entries.*' => 'Selecione os itens da pasta ou da busca para baixar.',
        ]);

        try {
            if (isset($input['entries'])) {
                return $download->prepare($record->path, $input['entries']);
            }
            $path = $input['path'] ?? '';
            $entries = array_map(static fn ($name) => ['path' => $path, 'name' => $name], $input['items']);

            return $download->prepare($record->path, $entries, preserveParents: false);
        } catch (UnexpectedValueException) {
            abort(403, 'Não foi possível ler toda a seleção. Verifique os arquivos, os atalhos e as permissões.');
        }
    }

    private function find(string $id): Project
    {
        $project = Project::query()->find($id, ['id', 'path']);
        abort_unless($project && $project->id === $id, 404, 'Projeto não encontrado.');

        return $project;
    }

    /** Compartilha o bloqueio do projeto com as operações de cópia, movimentação e exclusão. */
    private function write(Project $project, callable $operation, int $status = 200): JsonResponse
    {
        try {
            $result = Cache::lock('project-files:'.$project->id, 120)->get($operation);
        } catch (UnexpectedValueException) {
            return response()->json(['message' => 'Não foi possível acessar a pasta do projeto.'], 403);
        }
        if ($result === false) {
            return response()->json(['message' => 'Há outra operação de arquivos em andamento.'], 409);
        }

        return $result instanceof JsonResponse ? $result : response()->json(['name' => $result], $status);
    }
}
