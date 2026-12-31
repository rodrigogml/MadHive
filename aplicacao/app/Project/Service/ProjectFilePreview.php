<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;

/** Lê um documento do projeto ou uma imagem local referenciada por Markdown, sem alterar o arquivo. */
final class ProjectFilePreview
{
    private const IMAGES = [
        'png' => IMAGETYPE_PNG,
        'jpg' => IMAGETYPE_JPEG,
        'jpeg' => IMAGETYPE_JPEG,
        'gif' => IMAGETYPE_GIF,
        'webp' => IMAGETYPE_WEBP,
    ];

    public function __construct(
        private ProjectFileAccess $access,
        private ProjectDirectory $directories,
        private ProjectTextPreview $texts,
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
        if (! $this->directories->projectEntryName($name)) {
            throw ValidationException::withMessages(['name' => 'Informe apenas o nome do arquivo.']);
        }
        $file = $this->access->paths($project, $path, [$name])[$name];
        $extension = mb_strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $kind = $this->format(mb_strtolower($name), $extension, $options['asText'] ?? false);
        if ($kind === null) {
            return response()->json(['message' => 'Este formato não tem visualização disponível.'], 415);
        }

        $limit = max(0, (int) config('madhive.preview.'.$kind));
        if ($kind === 'text' || $kind === 'markdown') {
            return $this->texts->read($file, $path, $kind, $limit, $options);
        }

        $size = @filesize($file);
        if ($size === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        if ($size > $limit) {
            return response()->json(['message' => 'O arquivo excede o limite de visualização para este formato.'], 413);
        }

        return $this->binary($file, $extension);
    }

    /** Aplica o catálogo compartilhado com a interface sem aceitar uma troca de extensão para contornar uma restrição. */
    private function format(string $name, string $extension, bool $asText): ?string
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
        if (in_array($extension, $rules['pdf'], true)) {
            return $asText ? null : 'pdf';
        }
        if (isset(self::IMAGES[$extension])) {
            return $asText ? null : 'image';
        }
        if (in_array($extension, $rules['binary'], true)) {
            return null;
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

    private function binary(string $file, string $extension): JsonResponse|BinaryFileResponse
    {
        if ($extension === 'pdf') {
            if (@file_get_contents($file, length: 5) !== '%PDF-') {
                return response()->json(['message' => 'O arquivo não contém um cabeçalho PDF válido.'], 415);
            }
            $mime = 'application/pdf';
        } else {
            $type = self::IMAGES[$extension];
            if ((@getimagesize($file)[2] ?? null) !== $type) {
                return response()->json(['message' => 'A imagem não corresponde ao formato indicado.'], 415);
            }
            $mime = image_type_to_mime_type($type);
        }

        return response()->file($file, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff']);
    }
}
