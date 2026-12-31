<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use finfo;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/**
 * Lê um intervalo de bytes sem separar caracteres ou CRLF. Os deslocamentos sempre identificam
 * bytes do arquivo original, inclusive o BOM, mesmo quando o texto precisa de conversão para UTF-8.
 */
final class ProjectTextPreview
{
    use ReadsPreviewBytes;

    private const PAGE_BYTES = 256 * 1024;

    /** O BOM UTF-32LE contém o de UTF-16LE e precisa ser testado primeiro. */
    private const BOM = [
        "\xff\xfe\0\0" => 'utf-32le', "\0\0\xfe\xff" => 'utf-32be',
        "\xef\xbb\xbf" => 'utf-8', "\xff\xfe" => 'utf-16le', "\xfe\xff" => 'utf-16be',
    ];

    /**
     * Markdown acima do limite usa o leitor de texto. Falta de paginação retorna 413, mudança de
     * versão retorna 409 e conteúdo binário ou com codificação inválida retorna 415. Somente texto sem BOM
     * com codificação ambígua oferece nova leitura com uma escolha manual.
     *
     * @param  array{paged?:bool,offset?:int,before?:int,version?:string,encoding?:string}  $options
     *
     * @throws UnexpectedValueException Quando o arquivo não estiver disponível (HTTP 404).
     * @throws ValidationException Quando o intervalo solicitado for inválido (HTTP 422).
     */
    public function read(string $file, string $path, string $kind, int $limit, array $options, ?Project $project = null): JsonResponse
    {
        $handle = @fopen($file, 'rb');
        if (! $handle) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        try {
            $stat = fstat($handle);
            if (! $stat) {
                throw new UnexpectedValueException('Arquivo indisponível.');
            }
            $size = $stat['size'];
            $paged = $options['paged'] ?? false;
            $split = $size > $limit;
            if ($split && (! $paged || $limit === 0)) {
                return response()->json(['message' => 'O arquivo excede o limite de visualização para este formato.'], 413);
            }

            $head = $this->bytes($handle, 0, min($size, self::SAMPLE_BYTES));
            if ($split || isset($options['version'])) {
                $version = $this->version($handle, $file, $stat, $head);
                if (isset($options['version']) && $options['version'] !== $version) {
                    return $this->changed();
                }
            }
            $bom = $this->bom($head);
            $encoding = $bom ?? $options['encoding'] ?? 'utf-8';
            if (! $bom && $this->binary($head, $size)) {
                return $this->unsupported();
            }
            $range = $this->range($handle, $size, $split ? min($limit, self::PAGE_BYTES) : $size,
                $encoding, $options);
            if ($range === null) {
                return $this->unsupported(! $bom);
            }
            [$start, $end, $bytes] = $range;
            clearstatcache(true, $file);
            $current = @stat($file);
            if (! $current || $this->identity($stat) !== $this->identity($current) || strlen($bytes) !== $end - $start) {
                return $this->changed();
            }
        } finally {
            fclose($handle);
        }

        if ($encoding === 'utf-8' && $this->controls($bytes)) {
            return $this->unsupported(! $bom && $this->possibleUtf16($bytes, $size));
        }
        if (! mb_check_encoding($bytes, $encoding)) {
            return $this->unsupported(! $bom);
        }
        $text = $encoding === 'utf-8' ? $bytes : mb_convert_encoding($bytes, 'UTF-8', $encoding);
        if ($encoding !== 'utf-8' && $this->controls($text)) {
            return $this->unsupported();
        }
        if ($split) {
            return response()->json([
                'kind' => 'text', 'text' => $text, 'encoding' => $encoding,
                'page' => compact('start', 'end', 'size', 'version'),
            ]);
        }
        $response = $this->document($path, $kind, $text, $paged ? $encoding : null);
        if ($project && $encoding === 'utf-8' && (! $bom || $this->editableText($text)) && ProjectFileWriter::canReplace($file)) {
            $response->headers->set('X-Edit-Version', $this->editVersion($project, $file, $text));
        }

        return $response;
    }

    /** A revisão para salvar cobre todos os bytes, inclusive o BOM, independentemente das amostras da paginação. */
    public function editVersion(Project $project, string $file, string $bytes): string
    {
        return hash_hmac('sha256', $project->id."\0".$project->path."\0".$file."\0".$bytes, config('app.key'));
    }

    /** A marca UTF-8 não pode mascarar a assinatura de um arquivo binário na edição. */
    public function editableText(string $text): bool
    {
        $start = str_starts_with($text, "\u{FEFF}") ? 3 : 0;

        return mb_check_encoding($text, 'UTF-8') && ! $this->controls($text)
            && ! $this->binary(substr($text, $start, self::SAMPLE_BYTES), strlen($text) - $start);
    }

    /** A abertura integral e o salvamento usam o mesmo renderizador, inclusive para links locais no Markdown. */
    public function document(string $path, string $kind, string $text, ?string $encoding = 'utf-8'): JsonResponse
    {
        $document = compact('kind', 'text');
        if ($kind === 'markdown') {
            $document['html'] = new ProjectMarkdownRenderer($path)->convert($text);
        }
        if ($encoding !== null) {
            $document['encoding'] = $encoding;
        }

        return response()->json($document);
    }

    /**
     * A posição dada pelo leitor é fixa. Só a borda calculada pelo servidor pode recuar ou avançar.
     *
     * @return array{int,int,string}|null Início, fim exclusivo e bytes. Um corte impossível indica texto inválido.
     */
    private function range($handle, int $size, int $length, string $encoding, array $options): ?array
    {
        $back = isset($options['before']);
        $fixed = $back ? $options['before'] : ($options['offset'] ?? 0);
        if ($fixed > $size || (! $back && $fixed === $size && $size > 0)
            || ($length === $size && $fixed !== ($back ? $size : 0))) {
            $this->invalidRange($back);
        }
        if ($length === $size) {
            return [0, $size, $this->bytes($handle, 0, $size)];
        }

        $cut = $back ? max(0, $fixed - $length) : min($size, $fixed + $length);
        // Oito bytes bastam para um CRLF em UTF-32, inclusive se o limite for menor que a quebra.
        $base = max(0, min($cut, $fixed) - 8);
        $last = min($size, max($cut, $fixed) + 8);
        $buffer = $this->bytes($handle, $base, $last - $base);
        $crlf = mb_convert_encoding("\r\n", $encoding, 'UTF-8');
        $width = intdiv(strlen($crlf), 2);
        $boundary = static function (int $position) use ($size, $base, $buffer, $encoding, $width, $crlf): bool {
            if ($position === 0 || $position === $size) {
                return true;
            }
            $i = $position - $base;
            if ($position % $width !== 0) {
                return false;
            }
            if ($encoding === 'utf-8' && (ord($buffer[$i] ?? "\0") & 0xC0) === 0x80) {
                return false;
            }
            if ($width === 2) {
                $high = ord($buffer[$i + ($encoding === 'utf-16le' ? 1 : 0)] ?? "\0");
                if (($high & 0xFC) === 0xDC) {
                    return false;
                }
            }

            return substr($buffer, $i - $width, 2 * $width) !== $crlf;
        };
        if (! $boundary($fixed)) {
            $this->invalidRange($back);
        }
        $step = $back ? 1 : -1;
        $target = $cut;
        while (! $boundary($cut)) {
            if (abs($cut - $target) >= 8) {
                return null;
            }
            $cut += $step;
            if ($cut === $fixed) {
                $step = -$step;
                $cut = $target + $step;
            }
        }
        $start = $back ? $cut : $fixed;
        $end = $back ? $fixed : $cut;

        return [$start, $end, substr($buffer, $start - $base, $end - $start)];
    }

    private function invalidRange(bool $back): never
    {
        throw ValidationException::withMessages([
            $back ? 'before' : 'offset' => 'Escolha uma posição entre caracteres dentro do arquivo.',
        ]);
    }

    private function bom(string $bytes): ?string
    {
        foreach (self::BOM as $prefix => $encoding) {
            if (str_starts_with($bytes, $prefix)) {
                return $encoding;
            }
        }

        return null;
    }

    /** Assinaturas de formatos binários têm precedência sobre a escolha de codificação. */
    private function binary(string $head, int $size): bool
    {
        $mime = new finfo(FILEINFO_MIME_TYPE)->buffer($head);
        if ($mime === false || ($mime !== 'image/svg+xml' && preg_match(
            '~^(?:image|video|audio|font)/|^application/(?:pdf|zip|gzip|x-dosexec|x-executable|x-7z-compressed|x-rar|vnd\.rar)~', $mime
        ))) {
            return true;
        }

        return $this->controls($head) && ! $this->possibleUtf16($head, $size);
    }

    /** A alternância entre caracteres e zeros permite oferecer UTF-16 sem BOM. */
    private function possibleUtf16(string $bytes, int $size): bool
    {
        return $size % 2 === 0 && preg_match('/(?:[\x09\x0a\x0d\x20-\x7e\xa0-\xff]\x00){2}|(?:\x00[\x09\x0a\x0d\x20-\x7e\xa0-\xff]){2}/', $bytes) === 1;
    }

    private function controls(string $text): bool
    {
        return preg_match('/[\x00-\x08\x0b\x0e-\x1a\x1c-\x1f\x7f]/', $text) === 1;
    }

    private function changed(): JsonResponse
    {
        return response()->json(['message' => 'O arquivo mudou. Use Atualizar para retomar a leitura.'], 409);
    }

    private function unsupported(bool $encoding = false): JsonResponse
    {
        return $encoding
            ? response()->json(['code' => 'encoding', 'message' => 'Escolha a codificação do arquivo para ler o texto.'], 415)
            : response()->json(['message' => 'O conteúdo não pôde ser lido como texto.'], 415);
    }
}
