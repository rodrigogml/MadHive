<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\MySql;

use PDO;
use PDOException;

/** Consulta seções opcionais sob demanda. Ausência de permissão ou recurso numa versão não invalida as demais. */
final class CatalogSections
{
    private const ROWS = 100;

    private const BYTES = 2048;

    private array $warnings = [];

    public function __construct(private readonly PDO $db) {}

    public function inspect(Catalog $catalog, string $schema, ?string $object): array
    {
        $this->warnings = ['O catálogo pode omitir objetos e definições sem permissão para esta conta.'];
        if ($object === null) {
            $catalog->requireSchema($schema);
            $sections = $this->schema([$schema]);
        } else {
            $metadata = $catalog->metadata($schema, $object);
            $params = [$schema, $object];
            $sections = $metadata['type'] === 'view' ? $this->view($params) : $this->table($params);
            $sections[] = $this->section('Views dependentes', ['Esquema', 'View'],
                'SELECT VIEW_SCHEMA, VIEW_NAME FROM information_schema.VIEW_TABLE_USAGE
                WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY VIEW_SCHEMA, VIEW_NAME', $params);
        }

        return ['sections' => $sections, 'warnings' => $this->warnings];
    }

    private function schema(array $params): array
    {
        return [
            $this->section('Rotinas', ['Nome', 'Tipo', 'Retorno', 'Determinística', 'Acesso', 'Segurança', 'Definição'],
                'SELECT ROUTINE_NAME, ROUTINE_TYPE, DTD_IDENTIFIER, IS_DETERMINISTIC, SQL_DATA_ACCESS,
                SECURITY_TYPE, LEFT(ROUTINE_DEFINITION, 2049) FROM information_schema.ROUTINES
                WHERE ROUTINE_SCHEMA = ? ORDER BY ROUTINE_TYPE, ROUTINE_NAME', $params, true),
            $this->section('Eventos', ['Nome', 'Estado', 'Tipo', 'Execução', 'Início', 'Fim', 'Intervalo', 'Unidade', 'Fuso', 'Última execução', 'Definição'],
                'SELECT EVENT_NAME, STATUS, EVENT_TYPE, EXECUTE_AT, STARTS, ENDS, INTERVAL_VALUE, INTERVAL_FIELD,
                TIME_ZONE, LAST_EXECUTED, LEFT(EVENT_DEFINITION, 2049) FROM information_schema.EVENTS
                WHERE EVENT_SCHEMA = ? ORDER BY EVENT_NAME', $params, true),
        ];
    }

    private function table(array $params): array
    {
        return [
            $this->section('Mecanismo', ['Motor', 'Formato', 'Collation', 'Linhas estimadas', 'Dados (bytes)', 'Índices (bytes)', 'Auto incremento', 'Criação', 'Opções'],
                'SELECT ENGINE, ROW_FORMAT, TABLE_COLLATION, TABLE_ROWS, DATA_LENGTH, INDEX_LENGTH, AUTO_INCREMENT,
                CREATE_TIME, CREATE_OPTIONS FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', $params),
            $this->section('Restrições CHECK', ['Nome', 'Ativa', 'Condição'],
                "SELECT t.CONSTRAINT_NAME, t.ENFORCED, LEFT(c.CHECK_CLAUSE, 2049)
                FROM information_schema.TABLE_CONSTRAINTS t
                JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA = t.CONSTRAINT_SCHEMA
                    AND c.CONSTRAINT_NAME = t.CONSTRAINT_NAME
                WHERE t.TABLE_SCHEMA = ? AND t.TABLE_NAME = ? AND t.CONSTRAINT_TYPE = 'CHECK'
                ORDER BY t.CONSTRAINT_NAME", $params),
            $this->section('Gatilhos', ['Nome', 'Momento', 'Evento', 'Ordem', 'Definição'],
                'SELECT TRIGGER_NAME, ACTION_TIMING, EVENT_MANIPULATION, ACTION_ORDER, LEFT(ACTION_STATEMENT, 2049)
                FROM information_schema.TRIGGERS WHERE EVENT_OBJECT_SCHEMA = ? AND EVENT_OBJECT_TABLE = ?
                ORDER BY ACTION_TIMING, EVENT_MANIPULATION, ACTION_ORDER', $params, true),
            $this->section('Partições', ['Nome', 'Subpartição', 'Método', 'Expressão', 'Limite', 'Submétodo', 'Subexpressão', 'Linhas estimadas'],
                'SELECT PARTITION_NAME, SUBPARTITION_NAME, PARTITION_METHOD, LEFT(PARTITION_EXPRESSION, 2049),
                LEFT(PARTITION_DESCRIPTION, 2049), SUBPARTITION_METHOD, LEFT(SUBPARTITION_EXPRESSION, 2049), TABLE_ROWS
                FROM information_schema.PARTITIONS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND PARTITION_NAME IS NOT NULL
                ORDER BY PARTITION_ORDINAL_POSITION, SUBPARTITION_ORDINAL_POSITION', $params),
        ];
    }

    private function view(array $params): array
    {
        return [
            $this->section('Propriedades da view', ['Com verificação', 'Atualizável', 'Segurança', 'Caracteres', 'Collation'],
                'SELECT CHECK_OPTION, IS_UPDATABLE, SECURITY_TYPE, CHARACTER_SET_CLIENT, COLLATION_CONNECTION
                FROM information_schema.VIEWS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', $params),
            $this->section('Dependências da view', ['Esquema', 'Objeto'],
                'SELECT TABLE_SCHEMA, TABLE_NAME FROM information_schema.VIEW_TABLE_USAGE
                WHERE VIEW_SCHEMA = ? AND VIEW_NAME = ? ORDER BY TABLE_SCHEMA, TABLE_NAME', $params),
            $this->section('Funções da view', ['Esquema', 'Função'],
                'SELECT SPECIFIC_SCHEMA, SPECIFIC_NAME FROM information_schema.VIEW_ROUTINE_USAGE
                WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY SPECIFIC_SCHEMA, SPECIFIC_NAME', $params),
        ];
    }

    /** Mantém consultas e cabeçalhos juntos, na mesma ordem. A definição opcional é sempre a última célula. */
    private function section(string $title, array $columns, string $sql, array $params, bool $definition = false): array
    {
        $rows = [];
        $partial = false;
        try {
            $stmt = $this->db->prepare($sql.' LIMIT '.(self::ROWS + 1));
            $stmt->execute($params);
            try {
                while (($record = $stmt->fetch(PDO::FETCH_NUM)) !== false) {
                    if (count($rows) === self::ROWS) {
                        $partial = true;
                        break;
                    }
                    if ($definition && $record[array_key_last($record)] === null) {
                        $partial = true;
                    }
                    foreach ($record as $i => $value) {
                        if ($value !== null && strlen($value) > self::BYTES) {
                            $record[$i] = mb_strcut($value, 0, self::BYTES, 'UTF-8').'…';
                            $partial = true;
                        }
                    }
                    $rows[] = $record;
                }
            } finally {
                $stmt->closeCursor();
            }
            if ($partial) {
                $this->warnings[] = "$title tem definições indisponíveis ou ultrapassou 100 entradas ou 2 KiB por campo.";
            }
        } catch (PDOException $error) {
            $code = (int) ($error->errorInfo[1] ?? 0);
            $this->warnings[] = match ($code) {
                1044, 1142, 1143, 1227, 1356 => "A conta não tem acesso completo a $title.",
                1054, 1109, 1146 => "A versão deste servidor não oferece a seção $title.",
                default => throw $error,
            };
            $partial = true;
        }

        return compact('title', 'columns', 'rows', 'partial');
    }
}
