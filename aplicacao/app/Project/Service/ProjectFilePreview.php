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
     * Entrega a resposta do leitor escolhido pelo nome ou pelos bytes nos sufixos
     * automáticos e nos arquivos sem extensão que não tenham leitor próprio.
     * A primeira leitura automática usa hexadecimal se o leitor recusar o conteúdo ou,
     * com paginação habilitada, exceder os limites. X-Preview-Fallback informa a recusa inicial.
     * Uma escolha explícita de texto ou hexadecimal tem precedência sobre a detecção.
     * Retorna HTTP 413 acima do limite sem paginação,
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

        $automatic = $kind === 'auto';
        if ($automatic) {
            [$kind, $extension] = $this->detect($file);
            $limit = $this->limit($kind);
            // Um leitor sem páginas nunca pode continuar a versão de uma leitura paginada.
            if (isset($options['version']) && in_array($kind, ['pdf', 'image', 'font', 'media'], true)) {
                return response()->json(['message' => 'O arquivo mudou. Atualize para ler a nova versão.'], 409);
            }
        }

        $response = match ($kind) {
            'text', 'markdown' => $this->texts->read($file, $path, $kind, $limit, $options, $project),
            'image', 'font', 'media' => $this->media->read($file, $extension ?? mb_strtolower(pathinfo($name, PATHINFO_EXTENSION)), $kind),
            'pdf' => $this->pdf($file, $limit),
            default => $this->binaries->read($file, $kind, $options),
        };
        $status = $response->getStatusCode();
        if ($automatic && ($status === 415 || ($status === 413 && ($options['paged'] ?? false)))
            && ! array_intersect(['encoding', 'version', 'offset', 'before', 'sheet'], array_keys($options))) {
            $bytes = $this->binaries->read($file, 'binary', $options);
            $bytes->headers->set('X-Preview-Fallback', (string) $status);

            return $bytes;
        }

        return $response;
    }

    /**
     * Examina somente o prefixo de um arquivo autorizado. A assinatura sugere o leitor,
     * que ainda valida a estrutura e os limites do seu formato. O leitor de texto trata
     * os arquivos vazios, marcas de codificação e a distinção final entre texto e bytes.
     *
     * @return array{string, ?string} Leitor e, para mídia, extensão correspondente à assinatura.
     *
     * @throws UnexpectedValueException Quando o arquivo deixa de estar disponível.
     */
    private function detect(string $file): array
    {
        $head = @file_get_contents($file, length: 16);
        if ($head === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        $magic = substr($head, 0, 4);
        $riff = $magic === 'RIFF' ? substr($head, 8, 4) : null;

        return match (true) {
            str_starts_with($head, '%PDF-') => ['pdf', null],
            $head === "SQLite format 3\0" => ['sqlite', null],
            $magic === "PK\x03\x04", $magic === "PK\x05\x06" => ['archive', null],
            str_starts_with($head, "\x89PNG\r\n\x1a\n") => ['image', 'png'],
            str_starts_with($head, "\xff\xd8\xff") => ['image', 'jpeg'],
            str_starts_with($head, 'GIF87a'), str_starts_with($head, 'GIF89a') => ['image', 'gif'],
            str_starts_with($head, 'BM') && substr($head, 6, 4) === "\0\0\0\0" => ['image', 'bmp'],
            $magic === "\0\0\1\0" => ['image', 'ico'],
            $riff === 'WEBP' => ['image', 'webp'],
            $riff === 'WAVE' => ['media', 'wav'],
            str_starts_with($head, "OggS\0") => ['media', 'ogg'],
            $magic === "\x1a\x45\xdf\xa3" => ['media', 'webm'],
            substr($head, 4, 4) === 'ftyp' && ord($head[0]) < 32 => ['media', 'mp4'],
            in_array($magic, ["ID3\2", "ID3\3", "ID3\4"], true),
            str_starts_with($head, "\xff") && isset($head[1]) && (ord($head[1]) & 0xE6) === 0xE2 => ['media', 'mp3'],
            $magic === 'wOFF' && str_contains($head, "\0") => ['font', 'woff'],
            $magic === 'wOF2' && str_contains($head, "\0") => ['font', 'woff2'],
            $magic === 'OTTO' && str_contains($head, "\0") => ['font', 'otf'],
            $magic === "\0\1\0\0", $magic === 'true' && str_contains($head, "\0") => ['font', 'ttf'],
            default => ['text', null],
        };
    }

    private function pdf(string $file, int $limit): JsonResponse|BinaryFileResponse
    {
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

        return [$kind, $this->limit($kind)];
    }

    private function limit(?string $kind): int
    {
        return max(0, (int) config('madhive.preview.'.$kind));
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

        if (! $asText && ! $namedText && in_array($extension, $rules['auto'], true)) {
            return 'auto';
        }
        if ($asText || $namedText || in_array($extension, $rules['text'], true)
            || preg_match('/^dockerfile\.[^.]+$|\.log\.\d+$/D', $name)) {
            return 'text';
        }

        // Pontos iniciais, por si só, não separam uma extensão do nome.
        return preg_match('/^\.*[^.]+$/D', $name) ? 'auto' : null;
    }
}
