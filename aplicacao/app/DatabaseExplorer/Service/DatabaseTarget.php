<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Service;

use App\DatabaseExplorer\Entity\DatabaseProfile;
use Illuminate\Validation\ValidationException;

/** Autoriza endereços literais e portas exatas antes de cada acesso, sem segunda resolução DNS no driver. */
final class DatabaseTarget
{
    /** @throws ValidationException se a política do servidor não permitir o destino, o usuário técnico ou o transporte. */
    public function check(DatabaseProfile $profile): void
    {
        $host = $profile->host;
        if (! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)
            || str_starts_with($host, '169.254.') || str_starts_with($host, '0.') || (int) $host >= 224) {
            throw ValidationException::withMessages(['host' => 'Use um endereço IPv4 ou localhost.']);
        }

        if (! in_array($host.':'.$profile->port, config('database_explorer.targets'), true)) {
            throw ValidationException::withMessages(['host' => 'Servidor ou porta sem autorização em MADHIVE_DATABASE_TARGETS.']);
        }

        if ($host !== '127.0.0.1' && ! $profile->tls) {
            throw ValidationException::withMessages(['tls' => 'Ative o TLS para conectar a outro servidor.']);
        }
        if ($host === '127.0.0.1' && $profile->port === 3307 && in_array($profile->user, ['madhive_app', 'madhive_migrate'], true)) {
            throw ValidationException::withMessages(['user' => 'Use uma conta de leitura independente das contas técnicas do MadHive.']);
        }
    }
}
