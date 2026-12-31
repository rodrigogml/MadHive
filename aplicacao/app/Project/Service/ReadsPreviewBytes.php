<?php

declare(strict_types=1);

namespace App\Project\Service;

use UnexpectedValueException;

/** Mantém os mesmos critérios de identidade e leitura por intervalos em todas as prévias paginadas. */
trait ReadsPreviewBytes
{
    private const SAMPLE_BYTES = 4096;

    private function bytes($handle, int $start, int $length): string
    {
        $bytes = @stream_get_contents($handle, $length, $start);
        if ($bytes === false) {
            throw new UnexpectedValueException('Falha de leitura.');
        }

        return $bytes;
    }

    private function identity(array $stat): array
    {
        return [$stat['dev'], $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']];
    }

    /** Detecta rotação e reescrita rápida nas áreas amostradas sem varrer o arquivo a cada página. */
    private function version($handle, string $file, array $stat, string $head): string
    {
        $remaining = max(0, $stat['size'] - self::SAMPLE_BYTES);
        $middle = $this->bytes($handle, intdiv($remaining, 2), self::SAMPLE_BYTES);
        $tail = $this->bytes($handle, $remaining, self::SAMPLE_BYTES);

        return hash('sha256', $file."\0".implode(':', $this->identity($stat))."\0".$head.$middle.$tail);
    }
}
