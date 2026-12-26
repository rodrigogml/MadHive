<?php

declare(strict_types=1);

namespace App\Codex\Service;

use App\Codex\Jobs\CodexAuthLogin;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Throwable;

/** A instalação ativa usa um único perfil do CLI. Cada desafio pertence apenas ao usuário que o iniciou. */
final readonly class CodexAuthSession
{
    private const KEY = 'codex.auth.device';

    private const FAILED = 'O Codex não confirmou o login. Confira se a autorização por dispositivo está habilitada na conta e tente novamente.';

    public function __construct(private CodexSettings $settings, private CodexAuthClient $client) {}

    /** Reabre o desafio do mesmo usuário, sem enfileirar pedidos concorrentes. */
    public function start(string $owner, string $installation): array
    {
        return Cache::lock(self::KEY.'.state', 5)->block(2, function () use ($owner, $installation) {
            $job = $this->current();
            if (isset($job['deadline'])) {
                abort_unless($job['owner'] === $owner && $job['installation'] === $installation,
                    409, 'Já existe uma autorização do Codex em andamento.');

                return $this->response($job);
            }

            $job = [
                'id' => (string) Str::uuid(), 'owner' => $owner, 'installation' => $installation,
                'state' => 'starting', 'deadline' => now()->timestamp + 60,
            ];
            Cache::put(self::KEY, $job, 360);
            try {
                Queue::connection('codex-auth')->push(new CodexAuthLogin($job['id']));
            } catch (Throwable) {
                Cache::forget(self::KEY);
                abort(503, 'Não foi possível iniciar a autorização. Confira a fila de login do Codex.');
            }

            return $this->response($job);
        });
    }

    public function status(string $owner, string $id, bool $cancel = false): array
    {
        return Cache::lock(self::KEY.'.state', 5)->block(2, function () use ($owner, $id, $cancel) {
            $job = $this->current();
            abort_unless(($job['id'] ?? null) === $id && $job['owner'] === $owner, 404, 'Autorização não encontrada.');
            if ($cancel && isset($job['deadline'])) {
                $job = $this->finish($job, 'cancelled', 'Autorização do Codex cancelada.');
            }

            return $this->response($job);
        });
    }

    /** Executado pelo worker dedicado. O código temporário nunca integra o payload da fila. */
    public function authorize(string $id): void
    {
        $job = Cache::get(self::KEY);
        if (($job['id'] ?? null) !== $id || $job['state'] !== 'starting' || $job['deadline'] <= now()->timestamp) {
            return;
        }

        $lock = Cache::lock('codex.preferences', 990);
        if (! $lock->get()) {
            $this->complete($id, false, 'Outra alteração do Codex está em andamento. Tente novamente em instantes.');

            return;
        }

        try {
            $status = $this->settings->status();
            if ($status['installationId'] !== $job['installation'] || ! $status['version']) {
                $this->complete($id, false, 'A instalação mudou ou está indisponível. Recarregue o painel e tente novamente.');

                return;
            }
            if ($status['authenticated']) {
                $this->complete($id, true);

                return;
            }

            $ok = $this->client->login(
                $status['executable'],
                fn (string $url, string $code) => $this->publish($id, $url, $code),
                fn () => ! $this->pending($id),
            );
            if ($ok) {
                $after = $this->settings->status();
                $ok = $after['authenticated'] && $after['installationId'] === $job['installation'];
            }
            $this->complete($id, $ok);
        } catch (Throwable) {
            $this->complete($id, false);
        } finally {
            $lock->release();
        }
    }

    public function logout(string $installation): array
    {
        $lock = Cache::lock('codex.preferences', 120);
        abort_unless($lock->get(), 409, 'Outra alteração do Codex está em andamento.');
        try {
            $before = $this->settings->status();
            abort_unless($before['installationId'] === $installation && $before['version'], 409,
                'A instalação mudou ou está indisponível. Recarregue o painel e tente novamente.');
            if (! $before['authenticated']) {
                return $before;
            }
            $confirmed = $this->client->logout($before['executable']);
            $status = $this->settings->status();
            abort_unless($confirmed && ! $status['authenticated'] && $status['installationId'] === $installation,
                502, 'Não foi possível confirmar a saída da conta do Codex. Recarregue o painel e confira a sessão.');

            return $status;
        } finally {
            $lock->release();
        }
    }

    private function pending(string $id): bool
    {
        $job = Cache::get(self::KEY);

        return ($job['id'] ?? null) === $id && ($job['deadline'] ?? 0) > now()->timestamp;
    }

    private function publish(string $id, string $url, string $code): void
    {
        Cache::lock(self::KEY.'.state', 5)->block(2, function () use ($id, $url, $code) {
            $job = $this->current();
            if (($job['id'] ?? null) !== $id || $job['state'] !== 'starting') {
                return;
            }

            $job['state'] = 'waiting';
            $job['deadline'] = now()->timestamp + 900;
            $job['challenge'] = Crypt::encrypt(compact('url', 'code'));
            Cache::put(self::KEY, $job, 1200);
        });
    }

    private function complete(string $id, bool $ok, string $error = self::FAILED): void
    {
        Cache::lock(self::KEY.'.state', 5)->block(2, function () use ($id, $ok, $error) {
            $job = $this->current();
            if (($job['id'] ?? null) === $id && isset($job['deadline'])) {
                $this->finish($job, $ok ? 'success' : 'error', $ok ? 'Conta do Codex conectada.' : $error);
            }
        });
    }

    /** Chamado com o lock de estado, inclusive quando a fila não respondeu a tempo. */
    private function current(): array
    {
        $job = Cache::get(self::KEY, []);
        if (isset($job['deadline']) && $job['deadline'] <= now()->timestamp) {
            return $job['state'] === 'starting'
                ? $this->finish($job, 'error', 'O serviço de login do Codex não respondeu. Confira o worker de autenticação.')
                : $this->finish($job, 'expired', 'O código expirou. Inicie um novo login.');
        }

        return $job;
    }

    private function finish(array $job, string $state, string $message): array
    {
        unset($job['challenge'], $job['deadline']);
        $job['state'] = $state;
        $job['message'] = $message;
        Cache::put(self::KEY, $job, 300);

        return $job;
    }

    private function response(array $job): array
    {
        $result = array_intersect_key($job, array_flip(['id', 'state', 'message']));

        return isset($job['challenge']) ? $result + Crypt::decrypt($job['challenge']) : $result;
    }
}
