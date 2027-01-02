<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Service;

use App\DatabaseExplorer\Entity\DatabaseProfile;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use SensitiveParameter;

/**
 * Mantém credenciais transitórias cifradas fora da cópia de sessão gravada ao fim de cada requisição Laravel.
 * O bloqueio cobre só a atualização do mapa, nunca a comunicação com os bancos nem as consultas concorrentes.
 */
final class DatabaseSessions
{
    private function key(): string
    {
        return 'database-explorer:'.hash('sha256', auth()->id().':'.session()->token());
    }

    /** Um único acesso ao cache ao listar todos os servidores da conta. */
    public function revisions(): array
    {
        $active = Cache::get($this->key(), []);
        $now = now()->timestamp;
        $result = [];
        foreach ($active as $id => $entry) {
            if ($entry['expires'] > $now) {
                $result[$id] = $entry['revision'];
            }
        }

        return $result;
    }

    /** O texto cifrado também identifica a autorização específica da leitura, mesmo após reconectar com a mesma senha. */
    public function ticket(DatabaseProfile $profile): ?string
    {
        $entry = Cache::get($this->key(), [])[$profile->id] ?? null;

        return $entry && $entry['revision'] === $profile->revision && $entry['expires'] > now()->timestamp
            ? $entry['secret'] : null;
    }

    public function password(?string $ticket): string
    {
        try {
            abort_if($ticket === null, 409, 'Conecte novamente este perfil para continuar.');

            return Crypt::decryptString($ticket);
        } catch (DecryptException) {
            abort(409, 'A conexão expirou. Conecte novamente.');
        }
    }

    /** A ausência de senha remove o acesso. Uma senha vazia ainda pode representar uma conexão válida. */
    public function update(DatabaseProfile $profile, #[SensitiveParameter] ?string $password): void
    {
        $key = $this->key();
        $lifetime = max(1, (int) config('session.lifetime')) * 60;
        Cache::lock($key.':write', 5)->block(3, function () use ($key, $profile, $password, $lifetime) {
            $now = now()->timestamp;
            $active = array_filter(Cache::get($key, []), static fn ($entry) => $entry['expires'] > $now);
            if ($password !== null) {
                $active[$profile->id] = [
                    'revision' => $profile->revision,
                    'expires' => $now + $lifetime,
                    'secret' => Crypt::encryptString($password),
                ];
            } elseif (($active[$profile->id]['revision'] ?? null) === $profile->revision) {
                unset($active[$profile->id]);
            } else {
                return;
            }
            if ($active === []) {
                Cache::forget($key);
            } else {
                abort_unless(Cache::put($key, $active, $lifetime), 503, 'Falha ao atualizar as conexões ativas.');
            }
        });
    }

    public function clear(): void
    {
        $key = $this->key();
        Cache::lock($key.':write', 5)->block(3, static fn () => Cache::forget($key));
    }
}
