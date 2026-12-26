<?php

declare(strict_types=1);

namespace App\Database\Config;

use Illuminate\Database\Connectors\MySqlConnector;
use PDO;
use RuntimeException;

/** As credenciais locais só entram na abertura do PDO, fora do cache de configuração. */
final class LocalMySqlConnector extends MySqlConnector
{
    public function connect(array $config): PDO
    {
        if ($config['host'] !== '127.0.0.1' || (int) $config['port'] !== 3307
            || $config['database'] !== 'madhive' || ! empty($config['unix_socket'])) {
            throw new RuntimeException('Destino incompatível com a instalação local do MadHive.');
        }

        $migration = PHP_SAPI === 'cli' && ($_SERVER['argv'][1] ?? '') === 'migrate';
        $user = $migration ? 'madhive_migrate' : 'madhive_app';
        $path = getenv('LOCALAPPDATA').'/MadHive/mysql/'.$user.'.json';
        $account = is_readable($path) ? json_decode(file_get_contents($path), true) : null;
        if (($account['user'] ?? null) !== $user || ! is_string($account['password'] ?? null) || $account['password'] === '') {
            throw new RuntimeException("Confira a configuração local da conta $user.");
        }

        $config['username'] = $user;
        $config['password'] = $account['password'];

        return parent::connect($config);
    }
}
