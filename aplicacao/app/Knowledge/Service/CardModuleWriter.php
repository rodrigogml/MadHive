<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\Exception\CardReviewChanged;
use Closure;
use Throwable;

/** O bloqueio permanece no mesmo arquivo mesmo quando a troca do módulo muda seu inode. */
final class CardModuleWriter
{
    private const UNAVAILABLE = 'Não foi possível gravar o módulo corporativo. Confira as permissões da pasta de cartões e tente novamente.';

    public function exclusive(Closure $publish): array
    {
        $lock = @fopen(storage_path('framework/card-publication.lock'), 'cb');
        abort_if($lock === false, 503, 'Não foi possível reservar o catálogo para publicação.');
        try {
            abort_unless(flock($lock, LOCK_EX | LOCK_NB), 409, 'Há outra publicação em andamento. Aguarde e tente novamente.');

            return $publish();
        } finally {
            fclose($lock);
        }
    }

    /** Se a conferência falhar, só desfaz a própria gravação, preservando eventuais edições externas. */
    public function replace(array $plan, Closure $verify): void
    {
        $this->swap($plan['path'], $plan['contents'], $plan['replacement']);
        try {
            $verify();
        } catch (Throwable $exception) {
            $this->swap($plan['path'], $plan['replacement'], $plan['contents']);
            throw $exception;
        }
    }

    private function swap(string $path, string $expected, string $contents): void
    {
        // O temporário fica no mesmo volume e fora da lista de módulos (*.json).
        $temporary = dirname($path).DIRECTORY_SEPARATOR.'.mh-'.bin2hex(random_bytes(16)).'.tmp';
        $stream = @fopen($temporary, 'xb');
        abort_if($stream === false, 503, self::UNAVAILABLE);
        try {
            try {
                abort_unless(@fwrite($stream, $contents) === strlen($contents) && @fsync($stream), 503, self::UNAVAILABLE);
            } finally {
                fclose($stream);
            }
            clearstatcache(true);
            $stat = @lstat($path);
            if (! $stat || realpath($path) !== $path || ! is_file($path) || is_link($path) || $stat['nlink'] !== 1
                || @file_get_contents($path) !== $expected) {
                throw new CardReviewChanged;
            }
            if (PHP_OS_FAMILY !== 'Windows') {
                abort_unless(@chmod($temporary, $stat['mode'] & 0777), 503, self::UNAVAILABLE);
            }
            abort_unless(@rename($temporary, $path), 503, self::UNAVAILABLE);
        } finally {
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }
    }
}
