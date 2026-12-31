<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Http\JsonResponse;
use UnexpectedValueException;

/** Vincula as páginas de bytes, catálogos e planilhas à mesma versão do arquivo de origem. */
final class ProjectBinaryPreview
{
    private const PAGE_BYTES = 4096;

    use ReadsPreviewBytes;

    public function __construct(
        private ProjectPackagePreview $packages,
        private ProjectSqlitePreview $sqlite,
    ) {}

    /**
     * O deslocamento conta bytes no hexadecimal e registros nos demais leitores.
     * Retorna 409 em caso de mudança e 422 para uma posição inexistente.
     *
     * @throws UnexpectedValueException Quando não for possível abrir o arquivo (HTTP 404).
     */
    public function read(string $file, string $kind, array $options): JsonResponse
    {
        [$size, $version] = $this->snapshot($file);
        if (isset($options['version']) && $options['version'] !== $version) {
            return $this->changed();
        }
        $offset = $options['offset'] ?? 0;
        $response = match ($kind) {
            'archive', 'spreadsheet' => $this->packages->read($file, $kind, $options),
            'sqlite' => $this->sqlite->read($file, $size, $offset),
            'binary' => $this->hexadecimal($file, $size, $offset),
        };
        if ($response->isSuccessful()) {
            if ($this->snapshot($file)[1] !== $version) {
                return $this->changed();
            }
            $response->headers->set('X-Preview-Version', $version);
        }

        return $response;
    }

    private function snapshot(string $file): array
    {
        clearstatcache(true, $file);
        $handle = @fopen($file, 'rb');
        if (! $handle) {
            throw new UnexpectedValueException;
        }
        try {
            $stat = fstat($handle);
            if (! $stat) {
                throw new UnexpectedValueException;
            }
            $head = $this->bytes($handle, 0, self::SAMPLE_BYTES);

            return [$stat['size'], $this->version($handle, $file, $stat, $head)];
        } finally {
            fclose($handle);
        }
    }

    private function hexadecimal(string $file, int $size, int $offset): JsonResponse
    {
        if ($offset < 0 || ($offset && $offset >= $size)) {
            return new JsonResponse(['message' => 'Escolha uma posição dentro do arquivo.'], 422);
        }
        $limit = self::PAGE_BYTES;
        $data = @file_get_contents($file, offset: $offset, length: $limit);
        if ($data === false || strlen($data) !== min($size - $offset, $limit)) {
            return $this->changed();
        }

        return new JsonResponse(['kind' => 'binary', 'bytes' => bin2hex($data)] + compact('offset', 'size', 'limit'));
    }

    private function changed(): JsonResponse
    {
        return new JsonResponse(['message' => 'O arquivo mudou. Atualize para ler a nova versão.'], 409);
    }
}
