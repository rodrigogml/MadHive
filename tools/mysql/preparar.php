<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit(1);
}

const SERVIDOR = 'mysql:host=127.0.0.1;port=3307;charset=utf8mb4';
const BANCO = 'madhive';
const CONTAS = [
    'madhive_app' => 'SELECT, INSERT, UPDATE, DELETE',
    'madhive_migrate' => 'SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP, REFERENCES',
];

function conectar(string $usuario, string $senha, bool $usarBanco): PDO
{
    $pdo = new PDO(SERVIDOR . ($usarBanco ? ';dbname=' . BANCO : ''), $usuario, $senha, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_TIMEOUT => 5,
    ]);
    [$versao, $porta, $banco, $conta] = $pdo->query(
        'SELECT VERSION(), @@port, DATABASE(), CURRENT_USER()'
    )->fetch(PDO::FETCH_NUM);
    if (!str_starts_with($versao, '9.') || (int) $porta !== 3307) {
        throw new RuntimeException('A conexão precisa apontar para o MySQL 9 na porta 3307.');
    }
    if ($usarBanco && ($banco !== BANCO || $conta !== $usuario . '@127.0.0.1')) {
        throw new RuntimeException('A conexão não selecionou o schema e a conta local esperados.');
    }
    return $pdo;
}

function verificar(string $pasta): bool
{
    $encontradas = 0;
    foreach (CONTAS as $usuario => $_) {
        $arquivo = "$pasta/$usuario.json";
        if (!is_file($arquivo)) {
            continue;
        }
        $dados = json_decode(file_get_contents($arquivo), true, flags: JSON_THROW_ON_ERROR);
        if (($dados['user'] ?? null) !== $usuario || !is_string($dados['password'] ?? null)) {
            throw new RuntimeException("Configuração local inválida para $usuario.");
        }
        conectar($usuario, $dados['password'], true);
        echo "$usuario conectado ao schema madhive.", PHP_EOL;
        ++$encontradas;
    }
    if ($encontradas && $encontradas !== count(CONTAS)) {
        throw new RuntimeException('Configuração parcial. Verifique as contas antes de continuar.');
    }
    return $encontradas === count(CONTAS);
}

function criar(string $pasta): void
{
    $entrada = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
    if (!is_string($entrada['user'] ?? null) || trim($entrada['user']) === ''
        || !is_string($entrada['password'] ?? null)) {
        throw new RuntimeException('Informe as credenciais pelo terminal local.');
    }
    $admin = conectar($entrada['user'], $entrada['password'], false);
    unset($entrada);
    $existe = $admin->query("SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name = 'madhive'");
    if ((int) $existe->fetchColumn() !== 0) {
        throw new RuntimeException('O schema madhive já existe. A instalação inicial foi interrompida.');
    }
    foreach (CONTAS as $usuario => $_) {
        $conta = $admin->query('SELECT COUNT(*) FROM mysql.user WHERE user = ' . $admin->quote($usuario));
        if ((int) $conta->fetchColumn() !== 0) {
            throw new RuntimeException("A conta $usuario já existe. As permissões existentes serão preservadas.");
        }
    }
    if (!is_dir($pasta) && !mkdir($pasta, 0700, true)) {
        throw new RuntimeException('Não foi possível criar a pasta privada do usuário.');
    }

    // Reservar os arquivos antes do DDL evita sobrescrever credenciais ou criar contas sem destino local.
    $arquivos = [];
    try {
        foreach (CONTAS as $usuario => $_) {
            $arquivo = fopen("$pasta/$usuario.json", 'xb');
            if ($arquivo === false) {
                throw new RuntimeException('Não foi possível reservar os arquivos locais.');
            }
            $arquivos[$usuario] = $arquivo;
        }
        $admin->exec('CREATE DATABASE madhive CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci');
        $sql = array_map(static fn(string $nome): string =>
            "'$nome'@'127.0.0.1' IDENTIFIED BY RANDOM PASSWORD", array_keys(CONTAS));
        $linhas = $admin->query('CREATE USER ' . implode(', ', $sql))->fetchAll(PDO::FETCH_NUM);
        foreach ($linhas as [$usuario, $host, $senha]) {
            if (!isset($arquivos[$usuario]) || $host !== '127.0.0.1' || !is_string($senha) || $senha === '') {
                throw new RuntimeException('O servidor não retornou as credenciais esperadas.');
            }
            $texto = json_encode(['user' => $usuario, 'password' => $senha], JSON_THROW_ON_ERROR);
            if (fwrite($arquivos[$usuario], $texto) !== strlen($texto) || !fflush($arquivos[$usuario])) {
                throw new RuntimeException("Falha ao guardar o acesso de $usuario.");
            }
        }
        if (count($linhas) !== count(CONTAS)) {
            throw new RuntimeException('O MySQL não retornou todas as contas esperadas.');
        }
        foreach (CONTAS as $usuario => $direitos) {
            $admin->exec("GRANT $direitos ON madhive.* TO '$usuario'@'127.0.0.1'");
        }
    } finally {
        foreach ($arquivos as $arquivo) {
            fclose($arquivo);
        }
    }
    if (!verificar($pasta)) {
        throw new RuntimeException('As contas não foram confirmadas.');
    }
}

try {
    $modo = $argv[1] ?? '--verificar';
    if (!in_array($modo, ['--verificar', '--criar'], true)) {
        throw new RuntimeException('Use --verificar ou --criar.');
    }
    $base = getenv('LOCALAPPDATA');
    if (!$base || !is_dir($base) || !extension_loaded('pdo_mysql')) {
        throw new RuntimeException('O preparador local exige LOCALAPPDATA e pdo_mysql.');
    }
    $pasta = $base . '/MadHive/mysql';
    echo 'PDO MySQL disponível. Destino configurado: 127.0.0.1:3307/madhive.', PHP_EOL;
    if (!verificar($pasta)) {
        if ($modo === '--criar') {
            criar($pasta);
        } else {
            echo 'Aguardando configuração local. Nenhuma conexão autenticada foi realizada.', PHP_EOL;
        }
    } elseif ($modo === '--criar') {
        echo 'Contas já configuradas. Nenhuma alteração necessária.', PHP_EOL;
    }
} catch (PDOException $erro) {
    fwrite(STDERR, 'Falha do MySQL. Código ' . ($erro->errorInfo[1] ?? $erro->getCode())
        . '. Verifique o acesso, a instância e a existência de uma instalação parcial.' . PHP_EOL);
    exit(1);
} catch (RuntimeException $erro) {
    fwrite(STDERR, $erro->getMessage() . PHP_EOL);
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, 'Verifique o formato dos dados de acesso locais.' . PHP_EOL);
    exit(1);
}
