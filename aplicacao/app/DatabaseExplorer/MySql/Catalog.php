<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\MySql;

use PDO;
use PDOException;

/** Confere os nomes exatos visíveis para a conta antes de usá-los como identificadores. */
final readonly class Catalog
{
    private const BINARY_TYPES = [
        'binary', 'varbinary', 'tinyblob', 'blob', 'mediumblob', 'longblob', 'bit', 'vector',
        'geometry', 'point', 'linestring', 'polygon', 'multipoint', 'multilinestring',
        'multipolygon', 'geometrycollection',
    ];

    public function __construct(private PDO $db) {}

    public function listing(array $options, int $limit): array
    {
        $values = [];
        if (isset($options['schema'])) {
            $schema = $options['schema'];
            $visible = $this->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$schema]);
            abort_unless(in_array($schema, array_column($visible, 'SCHEMA_NAME'), true), 404, 'Esquema inexistente ou sem acesso.');

            $sql = 'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA = ?';
            $name = 'TABLE_NAME';
            $values[] = $schema;
        } else {
            $sql = 'SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE 1=1';
            $name = 'SCHEMA_NAME';
            if (! ($options['internal'] ?? false)) {
                $sql .= " AND LOWER(SCHEMA_NAME) NOT IN ('mysql', 'information_schema', 'performance_schema', 'sys')";
            }
        }
        if (($options['search'] ?? '') !== '') {
            $sql .= " AND LOCATE(LOWER(?), LOWER($name)) > 0";
            $values[] = $options['search'];
        }

        $offset = (int) ($options['offset'] ?? 0);
        $result = $this->query($sql." ORDER BY CAST($name AS BINARY) LIMIT ".($limit + 1)." OFFSET $offset", $values);
        $items = [];
        foreach (array_slice($result, 0, $limit) as $row) {
            $items[] = $row['SCHEMA_NAME'] ?? [
                'name' => $row['TABLE_NAME'],
                'type' => $this->type($row['TABLE_TYPE']),
            ];
        }

        return ['items' => $items, 'nextOffset' => count($result) > $limit ? $offset + $limit : null];
    }

    public function describe(string $schema, string $object, bool $full): array
    {
        $params = [$schema, $object];
        $meta = $this->query('SELECT TABLE_SCHEMA, TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COMMENT
            FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', $params);
        $match = array_find($meta, fn ($m) => $m['TABLE_SCHEMA'] === $schema && $m['TABLE_NAME'] === $object);
        abort_unless($match, 404, 'Objeto inexistente ou sem acesso. Atualize o esquema.');

        $columns = [];
        $records = $this->query('SELECT COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, ORDINAL_POSITION,
            IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, EXTRA
            FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION', $params);
        foreach ($records as $record) {
            $columns[] = [
                'name' => $record['COLUMN_NAME'],
                'type' => $record['COLUMN_TYPE'],
                'binary' => in_array(strtolower($record['DATA_TYPE']), self::BINARY_TYPES, true),
                'nullable' => $record['IS_NULLABLE'] === 'YES',
                'default' => $record['COLUMN_DEFAULT'],
                'comment' => $record['COLUMN_COMMENT'],
                'extra' => $record['EXTRA'],
                'ordinal' => (int) $record['ORDINAL_POSITION'],
            ];
        }
        abort_if(! $columns, 403, 'Esta conta não consegue consultar as colunas do objeto.');

        return [
            'type' => $this->type($match['TABLE_TYPE']),
            'engine' => $match['ENGINE'],
            'comment' => $match['TABLE_COMMENT'],
            'columns' => $columns,
            'indexes' => $this->indexes($params),
            'foreignKeys' => $full ? $this->references($params) : [],
            'ddl' => $full ? $this->definition($schema, $object) : null,
        ];
    }

    private function indexes(array $params): array
    {
        // STATISTICS não tem EXPRESSION no MySQL 8.0.11. Leia a linha de metadados da versão
        // instalada e publique apenas os atributos previstos no contrato dos índices.
        $records = $this->query("SELECT *
            FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?
            ORDER BY INDEX_NAME <> 'PRIMARY', INDEX_NAME, SEQ_IN_INDEX", $params);
        $indexes = [];
        foreach ($records as $record) {
            $name = $record['INDEX_NAME'];
            $indexes[$name] ??= [
                'name' => $name,
                'primary' => $name === 'PRIMARY',
                'unique' => (int) $record['NON_UNIQUE'] === 0,
                'type' => $record['INDEX_TYPE'],
                'columns' => [],
                'simple' => true,
            ];
            $indexes[$name]['columns'][] = $record['COLUMN_NAME'] ?? '('.($record['EXPRESSION'] ?? '?').')';
            if ($record['SUB_PART'] !== null || $record['COLUMN_NAME'] === null) {
                $indexes[$name]['simple'] = false;
            }
        }

        return array_values($indexes);
    }

    private function references(array $params): array
    {
        $records = $this->query('SELECT k.CONSTRAINT_NAME, k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA,
            k.REFERENCED_TABLE_NAME, k.REFERENCED_COLUMN_NAME, r.UPDATE_RULE, r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
                AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
            WHERE k.TABLE_SCHEMA = ? AND k.TABLE_NAME = ? AND k.REFERENCED_TABLE_NAME IS NOT NULL
            ORDER BY k.CONSTRAINT_NAME, k.ORDINAL_POSITION', $params);
        $keys = [];
        foreach ($records as $record) {
            $name = $record['CONSTRAINT_NAME'];
            $keys[$name] ??= [
                'name' => $name,
                'columns' => [],
                'schema' => $record['REFERENCED_TABLE_SCHEMA'],
                'table' => $record['REFERENCED_TABLE_NAME'],
                'references' => [],
                'onUpdate' => $record['UPDATE_RULE'],
                'onDelete' => $record['DELETE_RULE'],
            ];
            $keys[$name]['columns'][] = $record['COLUMN_NAME'];
            $keys[$name]['references'][] = $record['REFERENCED_COLUMN_NAME'];
        }

        return array_values($keys);
    }

    private function definition(string $schema, string $object): ?string
    {
        try {
            $ddl = $this->query('SHOW CREATE TABLE '.self::quote($schema).'.'.self::quote($object));
        } catch (PDOException $e) {
            // Uma conta pode consultar colunas e ainda assim não ter a permissão SHOW VIEW.
            if (in_array($e->errorInfo[1] ?? null, [1142, 1143, 1227, 1356], true)) {
                return null;
            }
            throw $e;
        }

        return $ddl[0]['Create Table'] ?? $ddl[0]['Create View'] ?? null;
    }

    private function query(string $sql, array $values = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($values);
        try {
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } finally {
            $stmt->closeCursor();
        }
    }

    private function type(string $native): string
    {
        return $native === 'BASE TABLE' ? 'table' : 'view';
    }

    /** Delimita um único identificador. Valores usam parâmetros e nomes qualificados exigem uma chamada por parte. */
    public static function quote(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }
}
