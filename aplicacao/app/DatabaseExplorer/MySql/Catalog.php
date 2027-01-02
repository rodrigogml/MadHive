<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\MySql;

use App\DatabaseExplorer\MySqlReader;
use Generator;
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

    public function requireSchema(string $schema): void
    {
        $visible = $this->query('SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = ?', [$schema]);
        abort_unless(in_array($schema, array_column($visible, 'SCHEMA_NAME'), true), 404, 'Esquema inexistente ou sem acesso.');
    }

    public function listing(array $options, int $limit): array
    {
        $values = [];
        if (isset($options['schema'])) {
            $this->requireSchema($options['schema']);
            $sql = 'SELECT TABLE_NAME, TABLE_TYPE FROM information_schema.TABLES t WHERE TABLE_SCHEMA = ?';
            $name = 'TABLE_NAME';
            $values[] = $options['schema'];
            if (isset($options['type'])) {
                $sql .= $options['type'] === 'table' ? " AND TABLE_TYPE = 'BASE TABLE'" : " AND TABLE_TYPE <> 'BASE TABLE'";
            }
            if (($options['column'] ?? '') !== '') {
                $sql .= ' AND EXISTS (SELECT 1 FROM information_schema.COLUMNS c
                    WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA AND c.TABLE_NAME = t.TABLE_NAME
                    AND LOCATE(LOWER(?), LOWER(c.COLUMN_NAME)) > 0)';
                $values[] = $options['column'];
            }
            if (isset($options['objects'])) {
                $sql .= ' AND CAST(TABLE_NAME AS BINARY) IN ('.$this->placeholders($options['objects']).')';
                array_push($values, ...$options['objects']);
            }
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

    public function metadata(string $schema, string $object): array
    {
        $meta = $this->query('SELECT TABLE_SCHEMA, TABLE_NAME, TABLE_TYPE, ENGINE, TABLE_COMMENT
            FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?', [$schema, $object]);
        $match = array_find($meta, fn ($m) => $m['TABLE_SCHEMA'] === $schema && $m['TABLE_NAME'] === $object);
        abort_unless($match, 404, 'Objeto inexistente ou sem acesso. Atualize o esquema.');

        return [
            'type' => $this->type($match['TABLE_TYPE']),
            'engine' => $match['ENGINE'],
            'comment' => $match['TABLE_COMMENT'],
        ];
    }

    public function describe(string $schema, string $object, bool $full): array
    {
        $meta = $this->metadata($schema, $object);
        [$tables, $warnings] = $this->inspect($schema, [$object], $full);
        abort_if(! $tables[$object]['columns'], 403, 'Esta conta não consegue consultar as colunas do objeto.');

        // O DDL de uma tabela pode revelar o nome de um destino que não está visível no catálogo.
        $ddl = $full && ! $warnings ? $this->definition($schema, $object) : null;

        return $meta + $tables[$object] + compact('ddl', 'warnings');
    }

    /** Consulta por lote, sem ler registros nem emitir SHOW CREATE por objeto. */
    public function diagram(array $options, int $limit): array
    {
        $schema = $options['schema'];
        $page = $this->listing($options, $limit);
        $names = array_column($page['items'], 'name');
        [$tables, $warnings] = $names ? $this->inspect($schema, $names, true) : [[], []];
        $items = [];
        foreach ($page['items'] as $item) {
            $object = $tables[$item['name']];
            if ($object['columns']) {
                $items[] = $item + ['schema' => $schema] + $object;
            }
        }
        if (count($items) < count($names) || (isset($options['objects']) && $page['nextOffset'] === null
            && count($names) + ($options['offset'] ?? 0) < count($options['objects']))) {
            $warnings[] = 'Há objetos indisponíveis ou sem colunas visíveis neste recorte.';
        }
        $version = (string) $this->query('SELECT VERSION() AS server_version')[0]['server_version'];

        return compact('items', 'warnings', 'version') + ['nextOffset' => $page['nextOffset']];
    }

    private function inspect(string $schema, array $names, bool $relations): array
    {
        $tables = array_fill_keys($names, ['columns' => [], 'indexes' => [], 'foreignKeys' => [], 'referencedBy' => []]);
        $condition = 'TABLE_SCHEMA = ? AND TABLE_NAME IN ('.$this->placeholders($names).')';
        $params = [$schema, ...$names];
        $records = $this->records("SELECT TABLE_NAME, COLUMN_NAME, DATA_TYPE, COLUMN_TYPE, ORDINAL_POSITION,
            IS_NULLABLE, COLUMN_DEFAULT, COLUMN_COMMENT, EXTRA, GENERATION_EXPRESSION, COLLATION_NAME
            FROM information_schema.COLUMNS WHERE $condition ORDER BY TABLE_NAME, ORDINAL_POSITION", $params);
        foreach ($records as $record) {
            $name = $record['TABLE_NAME'];
            if (! isset($tables[$name])) {
                continue;
            }
            $tables[$name]['columns'][] = [
                'name' => $record['COLUMN_NAME'],
                'type' => $record['COLUMN_TYPE'],
                'binary' => in_array(strtolower($record['DATA_TYPE']), self::BINARY_TYPES, true),
                'nullable' => $record['IS_NULLABLE'] === 'YES',
                'default' => $record['COLUMN_DEFAULT'],
                'comment' => $record['COLUMN_COMMENT'],
                'extra' => $record['EXTRA'],
                'ordinal' => (int) $record['ORDINAL_POSITION'],
                'generation' => $record['GENERATION_EXPRESSION'] !== '' ? $record['GENERATION_EXPRESSION'] : null,
                'collation' => $record['COLLATION_NAME'],
            ];
        }

        $this->indexes($tables, $condition, $params);
        $warnings = $relations ? $this->references($tables, $schema, $names) : [];

        return [$tables, $warnings];
    }

    private function indexes(array &$tables, string $condition, array $params): void
    {
        // EXPRESSION não existe no MySQL 8.0.11. Só publicamos os atributos previstos no contrato.
        $records = $this->records("SELECT * FROM information_schema.STATISTICS WHERE $condition
            ORDER BY TABLE_NAME, INDEX_NAME <> 'PRIMARY', INDEX_NAME, SEQ_IN_INDEX", $params);
        foreach ($records as $record) {
            $table = $record['TABLE_NAME'];
            if (! isset($tables[$table])) {
                continue;
            }
            $name = $record['INDEX_NAME'];
            $tables[$table]['indexes'][$name] ??= [
                'name' => $name,
                'primary' => $name === 'PRIMARY',
                'unique' => (int) $record['NON_UNIQUE'] === 0,
                'type' => $record['INDEX_TYPE'],
                'columns' => [],
                'simple' => true,
                'visible' => isset($record['IS_VISIBLE']) ? $record['IS_VISIBLE'] === 'YES' : null,
                'parts' => [],
            ];
            $index = &$tables[$table]['indexes'][$name];
            $index['columns'][] = $record['COLUMN_NAME'] ?? '('.($record['EXPRESSION'] ?? '?').')';
            $index['parts'][] = [
                'name' => $record['COLUMN_NAME'],
                'expression' => $record['EXPRESSION'] ?? null,
                'prefix' => $record['SUB_PART'] !== null ? (int) $record['SUB_PART'] : null,
                'dir' => match ($record['COLLATION']) {
                    'A' => 'asc',
                    'D' => 'desc',
                    default => null,
                },
            ];
            if ($record['SUB_PART'] !== null || $record['COLUMN_NAME'] === null || (int) $record['SEQ_IN_INDEX'] !== count($index['columns'])) {
                $index['simple'] = false;
            }
            unset($index);
        }

        foreach ($tables as &$table) {
            $table['indexes'] = array_values($table['indexes']);
        }
    }

    /**
     * A visibilidade da FK no lado filho não implica acesso ao pai. Descarta a restrição inteira caso um
     * par esteja incompleto. Nos dois sentidos, columns sempre contém os campos da tabela consultada.
     */
    private function references(array &$tables, string $schema, array $names): array
    {
        $placeholders = $this->placeholders($names);
        $records = $this->records("SELECT k.TABLE_SCHEMA, k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION,
            k.COLUMN_NAME, k.REFERENCED_TABLE_SCHEMA, k.REFERENCED_TABLE_NAME, c.COLUMN_NAME AS target_column,
            r.UPDATE_RULE, r.DELETE_RULE
            FROM information_schema.KEY_COLUMN_USAGE k
            LEFT JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA = k.CONSTRAINT_SCHEMA
                AND r.CONSTRAINT_NAME = k.CONSTRAINT_NAME AND r.TABLE_NAME = k.TABLE_NAME
            LEFT JOIN information_schema.COLUMNS c ON c.TABLE_SCHEMA = k.REFERENCED_TABLE_SCHEMA
                AND c.TABLE_NAME = k.REFERENCED_TABLE_NAME AND c.COLUMN_NAME = k.REFERENCED_COLUMN_NAME
            WHERE k.REFERENCED_TABLE_NAME IS NOT NULL AND
                ((k.TABLE_SCHEMA = ? AND k.TABLE_NAME IN ($placeholders)) OR
                (k.REFERENCED_TABLE_SCHEMA = ? AND k.REFERENCED_TABLE_NAME IN ($placeholders)))
            ORDER BY k.TABLE_SCHEMA, k.TABLE_NAME, k.CONSTRAINT_NAME, k.ORDINAL_POSITION",
            [$schema, ...$names, $schema, ...$names]);
        $groups = [];
        foreach ($records as $record) {
            $key = json_encode([$record['TABLE_SCHEMA'], $record['TABLE_NAME'], $record['CONSTRAINT_NAME']], JSON_THROW_ON_ERROR);
            $groups[$key][] = $record;
        }

        $partial = false;
        foreach ($groups as $pairs) {
            $first = $pairs[0];
            $childSchema = $first['TABLE_SCHEMA'];
            $child = $first['TABLE_NAME'];
            $parentSchema = $first['REFERENCED_TABLE_SCHEMA'];
            $parent = $first['REFERENCED_TABLE_NAME'];
            foreach ($pairs as $i => $pair) {
                if ($pair['target_column'] === null || $pair['COLUMN_NAME'] === null || (int) $pair['ORDINAL_POSITION'] !== $i + 1
                    || $pair['UPDATE_RULE'] === null || $pair['DELETE_RULE'] === null) {
                    $partial = true;

                    continue 2;
                }
            }
            $key = ['name' => $first['CONSTRAINT_NAME'], 'onUpdate' => $first['UPDATE_RULE'], 'onDelete' => $first['DELETE_RULE']];
            $columns = array_column($pairs, 'COLUMN_NAME');
            $references = array_column($pairs, 'target_column');
            if ($childSchema === $schema && isset($tables[$child])) {
                $tables[$child]['foreignKeys'][] = $key + [
                    'schema' => $parentSchema, 'table' => $parent, 'columns' => $columns, 'references' => $references,
                ];
            }
            if ($parentSchema === $schema && isset($tables[$parent])) {
                $tables[$parent]['referencedBy'][] = $key + [
                    'schema' => $childSchema, 'table' => $child, 'columns' => $references, 'references' => $columns,
                ];
            }
        }

        return $partial ? ['Há relações incompletas ou sem acesso ao destino. Elas foram omitidas.'] : [];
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

    /** Lê um lote de metadados por fluxo para evitar carregar um esquema arbitrariamente largo em memória. */
    private function records(string $sql, array $values): Generator
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($values);
        $budget = MySqlReader::MAX_BYTES;
        try {
            while (($record = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                $budget -= strlen(json_encode($record, JSON_THROW_ON_ERROR));
                abort_if($budget < 0, 413, 'O lote de metadados é muito grande. Consulte menos objetos por vez.');
                yield $record;
            }
        } finally {
            $stmt->closeCursor();
        }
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

    private function placeholders(array $names): string
    {
        return implode(', ', array_fill(0, count($names), '?'));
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
