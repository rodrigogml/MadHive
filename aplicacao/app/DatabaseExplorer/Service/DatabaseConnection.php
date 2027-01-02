<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\Service;

use App\DatabaseExplorer\DatabaseReader;
use App\DatabaseExplorer\Entity\DatabaseProfile;
use ErrorException;
use PDO;
use Pdo\Mysql;
use PDOException;
use SensitiveParameter;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Abre uma conexão curta independente do Laravel. Apenas operações de leitura geradas no servidor são aceitas. */
class DatabaseConnection
{
    public function __construct(private readonly DatabaseTarget $targets, private readonly DatabaseReader $reader) {}

    /**
     * Verifica o destino, a proteção solicitada, a família do servidor e a visibilidade do banco inicial.
     *
     * @throws HttpException em caso de falha do driver, autenticação, transporte, versão ou leitura.
     */
    public function probe(DatabaseProfile $profile, #[SensitiveParameter] string $password): string
    {
        [$db, $version] = $this->open($profile, $password);

        try {
            $statement = $db->prepare('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE (? IS NULL OR CAST(SCHEMA_NAME AS BINARY) = ?) LIMIT 1');
            $statement->execute([$profile->database, $profile->database]);
            if ($statement->fetchColumn() === false && $profile->database !== null) {
                abort(422, 'O banco inicial não existe ou não está visível para este usuário.');
            }
        } catch (PDOException $error) {
            $this->fail($error);
        }

        return $version;
    }

    public function read(DatabaseProfile $profile, #[SensitiveParameter] string $password, string $action, array $input): array
    {
        [$db] = $this->open($profile, $password);

        try {
            return $this->reader->read($db, $action, $input);
        } catch (PDOException $error) {
            $this->fail($error);
        }
    }

    /** @return array{PDO, string} O nome do banco nunca é interpolado no DSN. */
    private function open(DatabaseProfile $profile, #[SensitiveParameter] string $password): array
    {
        $this->targets->check($profile);
        abort_unless($profile->engine === 'mysql', 422, 'Motor de banco de dados indisponível.');
        abort_unless(in_array('mysql', PDO::getAvailableDrivers(), true), 503, 'O servidor do MadHive precisa do driver pdo_mysql.');

        $options = [
            PDO::ATTR_TIMEOUT => 5, PDO::ATTR_PERSISTENT => false,
            PDO::ATTR_EMULATE_PREPARES => false, PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC, PDO::ATTR_STRINGIFY_FETCHES => true,
            Mysql::ATTR_MULTI_STATEMENTS => false, Mysql::ATTR_LOCAL_INFILE => false,
            Mysql::ATTR_USE_BUFFERED_QUERY => false,
        ];
        if ($profile->tls) {
            $ca = config('database_explorer.ca');
            abort_unless(is_string($ca) && is_file($ca) && is_readable($ca), 422,
                'Configure um arquivo de autoridades certificadoras legível em MADHIVE_DATABASE_CA.');
            $options[Mysql::ATTR_SSL_CA] = $ca;
            $options[Mysql::ATTR_SSL_VERIFY_SERVER_CERT] = true;
        }

        try {
            $db = new PDO("mysql:host={$profile->host};port={$profile->port};charset=utf8mb4", $profile->user, $password, $options);
            if ($profile->tls) {
                abort_unless($db->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetchColumn(1), 422,
                    'O servidor não negociou uma conexão TLS.');
            }

            $version = (string) $db->query('SELECT VERSION()')->fetchColumn();
            abort_unless(preg_match('/^(?:8|9)\.\d+\.\d+/', $version) && ! preg_match('/MariaDB|TiDB/i', $version), 422,
                'Esta fase requer um servidor MySQL 8 ou 9.');
            $db->exec('SET SESSION TRANSACTION READ ONLY');
            $db->exec('SET SESSION MAX_EXECUTION_TIME = 15000');

            return [$db, $version];
        } catch (PDOException $error) {
            $this->fail($error);
        } catch (ErrorException) {
            // O mysqlnd também relata falha de certificado como aviso PHP, com dados do ambiente.
            abort(422, 'Não foi possível abrir a conexão. Confira o destino e a configuração de TLS.');
        }
    }

    /** Não propaga mensagens do driver, argumentos, credenciais ou trechos de SQL para a resposta ou o log. */
    private function fail(PDOException $error): never
    {
        $code = (int) ($error->errorInfo[1] ?? $error->getCode());
        // O mysqlnd também reporta falha de handshake como falha genérica de conexão.
        if ($code === 2002 && preg_match('/\b(?:SSL|TLS)\b/i', $error->getMessage())) {
            $code = 2026;
        }
        match ($code) {
            1045, 1698 => abort(422, 'O MySQL recusou a autenticação. Confira usuário e senha.'),
            1044, 1142, 1143, 1227 => abort(403, 'O usuário do MySQL não tem permissão para esta leitura.'),
            1049, 1146 => abort(404, 'O banco ou objeto não está mais disponível. Atualize a árvore.'),
            2002, 2003, 2006, 2013 => abort(503, 'Servidor MySQL indisponível. Confira o endereço, a porta e o serviço.'),
            2026 => abort(422, 'Falha de TLS. Confira o certificado, a autoridade certificadora e o endereço do servidor.'),
            1205, 3024 => abort(504, 'A consulta ultrapassou o limite de tempo. Reduza o conjunto de dados.'),
            default => abort(422, 'O MySQL não concluiu a operação de leitura. Confira o objeto e suas permissões.'),
        };
    }
}
