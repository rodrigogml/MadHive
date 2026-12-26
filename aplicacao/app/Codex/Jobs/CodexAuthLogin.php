<?php

declare(strict_types=1);

namespace App\Codex\Jobs;

use App\Codex\Service\CodexAuthSession;
use Illuminate\Contracts\Queue\ShouldQueue;

/** Mantém o App Server vivo durante o login sem bloquear a fila de conversas. */
final class CodexAuthLogin implements ShouldQueue
{
    public int $tries = 1;

    public int $timeout = 960;

    public function __construct(public readonly string $id) {}

    public function handle(CodexAuthSession $session): void
    {
        $session->authorize($this->id);
    }
}
