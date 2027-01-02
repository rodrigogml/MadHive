<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\MySql;

use App\DatabaseExplorer\MySqlReader;
use Illuminate\Validation\ValidationException;
use PDO;

/** Produz uma página de valores posicionais e prévias, preservando a precisão numérica e omitindo o conteúdo binário. */
final readonly class DataPage
{
    public const CELL_BYTES = 4096;

    private const PAGE_CELLS = 20000;

    public function __construct(private PDO $db) {}

    public function fetch(array $table, array $options, int $limit): array
    {
        $columns = array_map(fn ($c) => [
            'name' => $c['name'], 'type' => $c['type'], 'binary' => $c['binary'],
        ], $table['columns']);
        $projections = array_map($this->projection(...), $columns);
        $order = new PageOrder($table, $options);
        $requested = $limit;
        $limit = min($order->pageSize($limit), intdiv(self::PAGE_CELLS, count($columns)));
        $parameters = [];
        $conditions = [];
        foreach ($options['filters'] ?? (isset($options['filter']) ? [$options['filter']] : []) as $filter) {
            $conditions[] = $this->filter($columns, $filter, $parameters);
        }
        if (($next = $order->continuation($parameters)) !== null) {
            $conditions[] = $next;
        }
        $source = Catalog::quote($options['schema']).'.'.Catalog::quote($options['object']);
        $where = $conditions ? ' WHERE '.implode(' AND ', $conditions) : '';
        $statement = $this->db->prepare('SELECT '.implode(', ', $projections)." FROM $source".$where.$order->window($limit));
        $statement->execute($parameters);

        // Reserva espaço para o cursor opaco e o restante da resposta, inclusive escapes JSON.
        $budget = MySqlReader::MAX_BYTES - 65536 - strlen(json_encode($columns, JSON_THROW_ON_ERROR));
        $rows = [];
        $limited = false;
        $nextCursor = null;
        try {
            while (($record = $statement->fetch(PDO::FETCH_NUM)) !== false) {
                if (count($rows) === $limit) {
                    $nextCursor = $order->next($rows);
                    $limited = $limit < $requested || $nextCursor === null;
                    break;
                }

                $row = [];
                foreach ($columns as $i => $column) {
                    $row[] = $this->cell($record[$i], $column['binary']);
                }
                $budget -= strlen(json_encode($row, JSON_THROW_ON_ERROR)) + 1;
                if ($budget < 0) {
                    abort_if(! $rows, 413, 'Uma linha deste objeto excede o limite de leitura de 2 MiB.');
                    $limited = true;
                    $nextCursor = $order->next($rows);
                    break;
                }
                $rows[] = $row;
            }
        } finally {
            $statement->closeCursor();
        }

        return compact('columns', 'rows', 'limited', 'nextCursor') + ['stable' => $order->stable];
    }

    private function projection(array $column): string
    {
        $name = Catalog::quote($column['name']);
        if ($column['binary']) {
            return "OCTET_LENGTH($name)";
        }

        // O tamanho acompanha a prévia em uma única expressão por coluna. CONCAT preserva NULL.
        $value = "CONVERT($name USING utf8mb4)";

        return "CONCAT(OCTET_LENGTH($value), ':', LEFT(CAST($value AS BINARY), ".self::CELL_BYTES.'))';
    }

    private function cell(?string $raw, bool $binary): string|array|null
    {
        if ($raw === null) {
            return null;
        }
        if ($binary) {
            return ['truncated' => true, 'binary' => true, 'bytes' => (int) $raw, 'value' => null];
        }
        [$bytes, $text] = explode(':', $raw, 2);
        if ((int) $bytes <= self::CELL_BYTES) {
            return $text;
        }

        return [
            'truncated' => true,
            'binary' => false,
            'bytes' => (int) $bytes,
            'value' => mb_check_encoding($text, 'UTF-8') ? $text : mb_strcut($text, 0, self::CELL_BYTES - 1, 'UTF-8'),
        ];
    }

    private function filter(array $columns, array $filter, array &$parameters): string
    {
        $column = array_find($columns, fn ($c) => $c['name'] === $filter['column']);
        $op = $filter['operator'];
        if (! $column || ($column['binary'] && ! in_array($op, ['null', 'notNull'], true))) {
            throw ValidationException::withMessages(['filter' => 'Filtro incompatível com a coluna escolhida.']);
        }
        $name = Catalog::quote($column['name']);
        if ($op === 'null' || $op === 'notNull') {
            return $op === 'null' ? "$name IS NULL" : "$name IS NOT NULL";
        }

        if ($op !== 'contains' && preg_match('/^(?:tinyint|smallint|mediumint|int|bigint|decimal|float|double)\b/i', $column['type'])
            && ! is_numeric($filter['value'])) {
            throw ValidationException::withMessages(['filter' => 'Informe um número válido. Use ponto como separador decimal.']);
        }

        $parameters[] = $filter['value'];

        return match ($op) {
            'contains' => "LOCATE(?, $name) > 0",
            'eq' => "$name = ?",
            'lt' => "$name < ?",
            'gt' => "$name > ?",
            default => throw ValidationException::withMessages(['filter' => 'Condição de filtro desconhecida.']),
        };
    }
}
