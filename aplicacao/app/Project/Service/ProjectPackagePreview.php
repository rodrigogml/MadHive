<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Http\JsonResponse;
use LengthException;
use OutOfBoundsException;
use UnexpectedValueException;
use ZipArchive;

/** Lista o diretório de um ZIP sem extrair nem abrir seus itens. Apenas planilhas leem partes XML conhecidas. */
final class ProjectPackagePreview
{
    private const LIMIT = 100;

    /** Rejeita com 415 um pacote incompatível e com 413 um pacote acima do orçamento de leitura. */
    public function read(string $file, string $kind, array $options): JsonResponse
    {
        $deadline = hrtime(true) + 4_000_000_000;
        $offset = (int) ($options['offset'] ?? 0);
        $sheet = (int) ($options['sheet'] ?? 0);
        try {
            if ($offset < 0 || $sheet < 0) {
                throw new OutOfBoundsException;
            }
            $count = $this->directoryCount($file);
            $zip = new ZipArchive;
            if (@$zip->open($file, ZipArchive::RDONLY) !== true) {
                throw new UnexpectedValueException;
            }
            try {
                if ($zip->numFiles !== $count) {
                    throw new UnexpectedValueException;
                }
                $entries = $this->entries($zip, $offset, $deadline);
                $page = $kind === 'spreadsheet'
                    ? (new ProjectSpreadsheetPreview($zip, $deadline))->page($sheet, $offset, self::LIMIT)
                    : ['entries' => $entries, 'total' => $count];
                if ($offset && $offset >= $page['total']) {
                    throw new OutOfBoundsException;
                }

                return new JsonResponse(['kind' => $kind, 'offset' => $offset, 'limit' => self::LIMIT] + $page);
            } finally {
                $zip->close();
            }
        } catch (LengthException) {
            return new JsonResponse(['message' => 'O pacote excede os limites de tamanho ou complexidade da visualização.'], 413);
        } catch (OutOfBoundsException) {
            return new JsonResponse(['message' => 'Esta página ou aba não está disponível.'], 422);
        } catch (UnexpectedValueException) {
            return new JsonResponse(['message' => 'O pacote está danificado, protegido ou usa uma estrutura incompatível.'], 415);
        }
    }

    /** Confere o registro final antes de entregar a tabela à libzip. ZIP64 e volumes divididos ficam fora desta leitura. */
    private function directoryCount(string $file): int
    {
        $size = @filesize($file);
        if ($size > 128 * 1024 * 1024) {
            throw new LengthException;
        }
        if ($size < 22) {
            throw new UnexpectedValueException;
        }
        $tail = @file_get_contents($file, offset: max(0, $size - 65557), length: 65557);
        $start = strrpos((string) $tail, "PK\x05\x06");
        if ($start === false || strlen($tail) - $start < 22) {
            throw new UnexpectedValueException;
        }
        $end = unpack('vdisk/vfirst/vhere/vcount/Vlength/Vat/vcomment', $tail, $start + 4);
        if ($end['disk'] || $end['first'] || $end['here'] !== $end['count']
            || strlen($tail) !== $start + 22 + $end['comment']
            || $size - 22 - $end['comment'] !== $end['at'] + $end['length']) {
            throw new UnexpectedValueException;
        }
        if ($end['count'] > 25000 || $end['length'] > 8 * 1024 * 1024) {
            throw new LengthException;
        }

        return $end['count'];
    }

    private function entries(ZipArchive $zip, int $offset, int $deadline): array
    {
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $name = $stat['name'] ?? '';
            if (hrtime(true) > $deadline || strlen($name) > 2048 || substr_count($name, '/') > 64) {
                throw new LengthException;
            }
            if ($name === '' || ! mb_check_encoding($name, 'UTF-8') || preg_match('~^/|[\\\\:\x00-\x1F]|(?:^|/)\.\.(?:/|$)~', $name)
                || ! $zip->getExternalAttributesIndex($i, $system, $attributes)
                || ($system === ZipArchive::OPSYS_UNIX && ($attributes >> 16 & 0170000) === 0120000)
                || $stat['size'] < 0 || $stat['comp_size'] < 0) {
                throw new UnexpectedValueException;
            }
            if ($i >= $offset && $i - $offset < self::LIMIT) {
                $entries[] = [
                    'name' => $name, 'size' => $stat['size'], 'packed' => $stat['comp_size'],
                    'directory' => str_ends_with($name, '/'), 'encrypted' => ($stat['encryption_method'] ?? 0) !== 0,
                ];
            }
        }

        return $entries;
    }
}
