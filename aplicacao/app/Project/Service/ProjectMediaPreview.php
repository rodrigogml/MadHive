<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use UnexpectedValueException;

/** Confere o cabeçalho do arquivo já autorizado sem decodificar pixels, fontes ou faixas no servidor. */
final class ProjectMediaPreview
{
    private const IMAGES = [
        'png' => IMAGETYPE_PNG, 'jpg' => IMAGETYPE_JPEG, 'jpeg' => IMAGETYPE_JPEG,
        'gif' => IMAGETYPE_GIF, 'webp' => IMAGETYPE_WEBP, 'bmp' => IMAGETYPE_BMP,
    ];

    /**
     * A assinatura decide o tipo servido. O navegador ainda pode recusar um codec ou arquivo corrompido.
     * Retorna 415 para divergência de formato e 413 quando o tamanho ou a expansão excede o limite.
     *
     * @throws UnexpectedValueException Quando o arquivo deixa de estar disponível.
     */
    public function read(string $file, string $extension, string $kind): BinaryFileResponse|JsonResponse
    {
        $size = @filesize($file);
        if ($size === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        if ($size > max(0, (int) config('madhive.preview.'.$kind))) {
            return response()->json(['message' => 'O arquivo excede o limite de visualização para este formato.'], 413);
        }
        $header = @file_get_contents($file, length: 4096);
        if ($header === false) {
            throw new UnexpectedValueException('Arquivo indisponível.');
        }
        $mime = match ($kind) {
            'image' => $this->image($file, $extension, $header, $size),
            'font' => $this->font($extension, $header, $size),
            'media' => $this->media($file, $extension, $header, $size),
            default => null,
        };
        if ($mime instanceof JsonResponse) {
            return $mime;
        }
        if ($mime === null) {
            return response()->json(['message' => 'O conteúdo não corresponde ao formato do arquivo.'], 415);
        }

        return response()->file($file, [
            'Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'no-store, private',
        ]);
    }

    private function image(string $file, string $extension, string $header, int $size): string|JsonResponse|null
    {
        if ($extension === 'ico') {
            return $this->icon($file, $header, $size) ? 'image/x-icon' : null;
        }
        $info = @getimagesize($file);
        if (! $info || $info[2] !== (self::IMAGES[$extension] ?? null) || min($info[0], $info[1]) <= 0) {
            return null;
        }
        if (max($info[0], $info[1]) > 16384 || $info[0] * $info[1] > 24000000) {
            return response()->json(['message' => 'As dimensões da imagem excedem o limite de visualização.'], 413);
        }

        return image_type_to_mime_type($info[2]);
    }

    /** No ICO, o zero representa 256 pixels. Verifica também as dimensões das imagens internas. */
    private function icon(string $file, string $header, int $size): bool
    {
        if (strlen($header) < 22 || ! str_starts_with($header, "\0\0\1\0")) {
            return false;
        }
        $count = unpack('v', $header, 4)[1];
        if ($count < 1 || $count > 128 || 6 + 16 * $count > strlen($header)) {
            return false;
        }
        for ($i = 0; $i < $count; $i++) {
            $entry = unpack('Cwidth/Cheight/x6/Vlength/Voffset', $header, 6 + 16 * $i);
            $offset = $entry['offset'];
            if ($offset < 6 + 16 * $count || $entry['length'] < 24 || $offset + $entry['length'] > $size) {
                return false;
            }
            $data = @file_get_contents($file, offset: $offset, length: 24);
            if (! $data || strlen($data) !== 24) {
                return false;
            }
            if (str_starts_with($data, "\x89PNG\r\n\x1a\n")) {
                [$width, $height] = array_values(unpack('N2', $data, 16));
            } elseif (unpack('V', $data)[1] >= 40) {
                [$width, $height] = array_values(unpack('V2', $data, 4));
                $height = intdiv($height, 2);
            } else {
                return false;
            }
            if ($width !== ($entry['width'] ?: 256) || $height !== ($entry['height'] ?: 256)) {
                return false;
            }
        }

        return true;
    }

    private function font(string $extension, string $header, int $size): string|JsonResponse|null
    {
        $signature = substr($header, 0, 4);
        if (in_array($extension, ['otf', 'ttf'], true)) {
            $valid = $extension === 'otf' ? $signature === 'OTTO' : in_array($signature, ["\0\1\0\0", 'true'], true);
            $tables = $size >= 12 ? unpack('n', $header, 4)[1] : 0;

            return $valid && $tables > 0 && 12 + 16 * $tables < $size ? 'font/'.$extension : null;
        }
        $magic = ['woff' => 'wOFF', 'woff2' => 'wOF2'];
        if ($signature !== ($magic[$extension] ?? null) || $size <= ($extension === 'woff' ? 44 : 48)) {
            return null;
        }
        $info = unpack('Nlength/ntables/nreserved/Nexpanded', $header, 8);
        if ($info['length'] !== $size || $info['tables'] < 1 || $info['reserved'] || $info['expanded'] < 12 + 16 * $info['tables']) {
            return null;
        }
        if ($info['expanded'] > 20 * 1024 * 1024) {
            return response()->json(['message' => 'A fonte descompactada excede o limite de visualização.'], 413);
        }

        return 'font/'.$extension;
    }

    private function media(string $file, string $extension, string $header, int $size): ?string
    {
        if ($extension === 'mp3') {
            return $this->mp3($file, $header, $size) ? 'audio/mpeg' : null;
        }
        if ($extension === 'wav' && $size >= 44 && str_starts_with($header, 'RIFF')
            && substr($header, 8, 4) === 'WAVE' && unpack('V', $header, 4)[1] + 8 <= $size) {
            return 'audio/wav';
        }
        if (in_array($extension, ['ogg', 'opus'], true) && $size >= 36 && str_starts_with($header, "OggS\0")) {
            $packet = substr($header, 27 + ord($header[26]), 8);
            if ($packet === 'OpusHead') {
                return 'audio/ogg';
            }
            if ($extension === 'ogg') {
                return match (substr($packet, 0, 7)) {
                    "\1vorbis" => 'audio/ogg',
                    "\x80theora" => 'video/ogg',
                    default => null,
                };
            }
        }
        if ($extension === 'webm' && str_starts_with($header, "\x1a\x45\xdf\xa3") && str_contains($header, "\x42\x82\x84webm")) {
            return 'video/webm';
        }
        if ($extension === 'mp4' && $size >= 16 && substr($header, 4, 4) === 'ftyp') {
            $length = unpack('N', $header)[1];
            if ($length >= 16 && $length <= $size && preg_match('/^(?:isom|iso[2-9]|mp4[12]|avc1|M4V |dash)$/D', substr($header, 8, 4))) {
                return 'video/mp4';
            }
        }

        return null;
    }

    /** A etiqueta ID3 pode preceder o primeiro quadro MPEG Layer III. Sozinha não identifica áudio. */
    private function mp3(string $file, string $header, int $size): bool
    {
        if (str_starts_with($header, 'ID3')) {
            if ($size < 14 || ! in_array(ord($header[3]), [2, 3, 4], true)) {
                return false;
            }
            $length = 0;
            foreach (unpack('C4', $header, 6) as $byte) {
                if ($byte >= 128) {
                    return false;
                }
                $length = ($length << 7) | $byte;
            }
            $offset = 10 + $length + ((ord($header[5]) & 0x10) ? 10 : 0);
            if ($offset + 4 > $size) {
                return false;
            }
            $header = @file_get_contents($file, offset: $offset, length: 4) ?: '';
        }

        return strlen($header) >= 4 && ord($header[0]) === 255 && (ord($header[1]) & 0xE6) === 0xE2
            && (ord($header[1]) & 0x18) !== 8 && (ord($header[2]) & 0x0C) !== 0x0C
            && ! in_array(ord($header[2]) >> 4, [0, 15], true);
    }
}
