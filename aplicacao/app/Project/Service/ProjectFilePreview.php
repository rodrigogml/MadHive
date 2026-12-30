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

    public function __construct(private ProjectFileAccess $access, private ProjectDirectory $directories) {}

    /**
     * Entrega o texto UTF-8 original ou os bytes do arquivo. Retorna HTTP 413 acima do limite
     * da categoria e HTTP 415 para extensão, conteúdo ou codificação incompatível.
     *
     * @throws ValidationException Quando a pasta relativa ou o nome do item for inválido (HTTP 422).
     * @throws UnexpectedValueException Quando o arquivo não estiver disponível para leitura direta (HTTP 404).
     */
    public function read(Project $project, string $path, string $name): JsonResponse|BinaryFileResponse
    {
        if (! $this->directories->projectEntryName($name)) {
            throw ValidationException::withMessages(['name' => 'Informe apenas o nome do arquivo.']);
        }
        $file = $this->access->paths($project, $path, [$name])[$name];
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $kind = match ($extension) {
            'txt' => 'text',
            'md', 'markdown' => 'markdown',
            'pdf' => 'pdf',
            default => isset(self::IMAGES[$extension]) ? 'image' : null,
        };
        if ($kind === null) {
            return response()->json(['message' => 'Este formato não tem visualização disponível.'], 415);
        }

        $limit = max(0, (int) config('madhive.preview.'.$kind));
        $size = @filesize($file);
        if ($size === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        if ($size > $limit) {
            return $this->tooLarge();
        }
        if ($kind === 'pdf' || $kind === 'image') {
            return $this->binary($file, $extension);
        }

        $text = @file_get_contents($file, length: $limit + 1);
        if ($text === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        if (strlen($text) > $limit) {
            return $this->tooLarge();
        }
        if (! mb_check_encoding($text, 'UTF-8') || str_contains($text, "\0")) {
            return response()->json(['message' => 'A visualização de texto requer um arquivo em UTF-8.'], 415);
        }
        $document = compact('kind', 'text');
        if ($kind === 'markdown') {
            $document['html'] = new ProjectMarkdownRenderer($path)->convert($text);
        }

        return response()->json($document);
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

    private function tooLarge(): JsonResponse
    {
        return response()->json(['message' => 'O arquivo excede o limite de visualização para este formato.'], 413);
    }
}
