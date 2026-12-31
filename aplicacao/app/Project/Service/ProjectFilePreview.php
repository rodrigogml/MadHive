<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;

/** Lê documentos e artefatos do projeto, sem alterar o arquivo. */
final class ProjectFilePreview
{
    public function __construct(
        private ProjectFileAccess $access,
        private ProjectDirectory $directories,
        private ProjectTextPreview $texts,
        private ProjectMediaPreview $media,
        private ProjectBinaryPreview $binaries,
    ) {}

    /**
     * Entrega texto em UTF-8 ou os bytes do arquivo. A abertura manual como texto se aplica
     * apenas aos nomes desconhecidos. Retorna HTTP 413 acima do limite sem paginação,
     * HTTP 415 para um tipo bloqueado ou incompatível e HTTP 409 se a versão mudou.
     *
     * @throws ValidationException Quando a pasta relativa ou o nome do item for inválido (HTTP 422).
     * @throws UnexpectedValueException Quando o arquivo não estiver disponível para leitura direta (HTTP 404).
     */
    public function read(Project $project, string $path, string $name, array $options = []): JsonResponse|BinaryFileResponse
    {
        [$file, $kind, $limit] = $this->resolve($project, $path, $name, $options['asText'] ?? false, $options['asHex'] ?? false);
        if ($kind === null) {
            return response()->json(['message' => 'Este formato não tem visualização disponível.'], 415);
        }

        if ($kind === 'text' || $kind === 'markdown') {
            return $this->texts->read($file, $path, $kind, $limit, $options, $project);
        }

        if (in_array($kind, ['image', 'font', 'media'], true)) {
            return $this->media->read($file, mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)), $kind);
        }
        if ($kind !== 'pdf') {
            return $this->binaries->read($file, $kind, $options);
        }

        $size = @filesize($file);
        if ($size === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        if ($size > $limit) {
            return response()->json(['message' => 'O arquivo excede o limite de visualização para este formato.'], 413);
        }

        if (@file_get_contents($file, length: 5) !== '%PDF-') {
            return response()->json(['message' => 'O arquivo não contém um cabeçalho PDF válido.'], 415);
        }

        return response()->file($file, ['Content-Type' => 'application/pdf', 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array{string, ?string, int} Arquivo, leitor e limite integral compartilhados pela abertura e pela gravação. */
    public function resolve(Project $project, string $path, string $name, bool $asText, bool $asHex = false): array
    {
        if (! $this->directories->projectEntryName($name)) {
            throw ValidationException::withMessages(['name' => 'Informe apenas o nome do arquivo.']);
        }
        $file = $this->access->paths($project, $path, [$name])[$name];

        return [$file, ...$this->reader($name, $asText, $asHex)];
    }

    /** @return array{?string, int} Leitor e limite em bytes, inclusive para um destino que ainda não existe. */
    public function reader(string $name, bool $asText, bool $asHex = false): array
    {
        $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $kind = $this->format(mb_strtolower($name), $extension, $asText, $asHex);

        return [$kind, max(0, (int) config('madhive.preview.'.$kind))];
    }

    /** Aplica o catálogo compartilhado com a interface sem aceitar uma troca de extensão para contornar uma restrição. */
    private function format(string $name, string $extension, bool $asText, bool $asHex): ?string
    {
        $rules = json_decode(file_get_contents(resource_path('document-formats.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach ($rules['blockedPrefixes'] as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return null;
            }
        }
        // O nome convencional tokens.css identifica a folha de estilos do tema. Cópias genéricas continuam restritas.
        $namedText = in_array($name, $rules['names'], true);
        foreach ($rules['blockedNames'] as $blocked) {
            if ($name === $blocked || (! $namedText && str_starts_with($name, $blocked.'.'))) {
                return null;
            }
        }
        if (array_intersect(array_slice(explode('.', $name), 1), $rules['blockedExtensions'])) {
            return null;
        }
        if ($asHex) {
            return 'binary';
        }
        foreach (['pdf', 'image', 'media', 'font', 'archive', 'spreadsheet', 'sqlite', 'binary'] as $kind) {
            if (in_array($extension, $rules[$kind], true)) {
                return $asText ? null : $kind;
            }
        }
        if (in_array($extension, $rules['markdown'], true)) {
            return 'markdown';
        }

        if ($asText || $namedText || in_array($extension, $rules['text'], true)
            || preg_match('/^dockerfile\.[^.]+$|\.log\.\d+$/D', $name)) {
            return 'text';
        }

        return null;
    }
}
