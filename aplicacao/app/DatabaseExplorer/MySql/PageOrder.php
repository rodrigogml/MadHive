<?php

declare(strict_types=1);

namespace App\DatabaseExplorer\MySql;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use JsonException;

/**
 * Pagina pela chave única completa ou por deslocamento limitado quando não há uma chave utilizável.
 * A posição é cifrada e vinculada à consulta, à estrutura e à revisão do perfil.
 */
final readonly class PageOrder
{
    private const MAX_OFFSET_ROWS = 10000;

    private array $positions;

    private array $columns;

    private string $direction;

    private string $scope;

    private ?array $after;

    private int $offset;

    public bool $stable;

    public function __construct(array $table, array $options)
    {
        $columns = $table['columns'];
        $order = [];
        if (isset($options['sort']) && $options['sort'] !== '') {
            $position = array_search($options['sort'], array_column($columns, 'name'), true);
            if ($position === false || $columns[$position]['binary']) {
                throw ValidationException::withMessages(['sort' => 'Escolha uma coluna de ordenação disponível.']);
            }
            $order[] = $position;
        }

        $key = $this->uniqueKey($table);
        $this->positions = array_values(array_unique(array_merge($order, $key)));
        $this->columns = array_map(fn ($i) => Catalog::quote($columns[$i]['name']), $this->positions);
        $this->direction = ($options['dir'] ?? 'asc') === 'desc' ? 'DESC' : 'ASC';
        $this->stable = $key !== [] && ! array_any($order, fn ($i) => ! $this->comparable($columns[$i]));
        $cursor = $options['cursor'] ?? null;
        unset($options['cursor']);
        $this->scope = hash('sha256', json_encode(['mysql:rows', $options, $columns, $this->positions, $this->stable], JSON_THROW_ON_ERROR));
        $position = $cursor === null ? null : $this->decode($cursor);
        $this->offset = $position['offset'] ?? 0;
        $this->after = $position['after'] ?? null;
    }

    private function uniqueKey(array $table): array
    {
        $columns = $table['columns'];
        $names = array_column($columns, 'name');
        foreach ($table['indexes'] as $index) {
            if (! $index['unique'] || ! $index['simple']) {
                continue;
            }
            $positions = [];
            foreach ($index['columns'] as $name) {
                $i = array_search($name, $names, true);
                if ($i === false || $columns[$i]['nullable'] || ! $this->comparable($columns[$i])) {
                    continue 2;
                }
                $positions[] = $i;
            }

            return $positions;
        }

        return [];
    }

    private function comparable(array $column): bool
    {
        // Valores truncados ou com semântica de comparação distinta da ordenação não servem para avançar.
        if ($column['binary']) {
            return false;
        }
        if (preg_match('/^(?:var)?char\((\d+)\)/i', $column['type'], $match)) {
            return (int) $match[1] * 4 <= DataPage::CELL_BYTES;
        }

        return (bool) preg_match('/^(?:tinyint|smallint|mediumint|int|bigint|decimal|date|datetime|time|timestamp|year)\b/i', $column['type']);
    }

    /** Preserva a ordenação de NULL do MySQL nos dois sentidos, inclusive em caso de empate. */
    public function continuation(array &$parameters): ?string
    {
        if ($this->after === null) {
            return null;
        }
        $descending = $this->direction === 'DESC';
        $parts = [];
        $prefix = [];
        foreach ($this->columns as $i => $column) {
            $value = $this->after[$i];
            if ($value !== null || ! $descending) {
                $next = match (true) {
                    $value === null => "$column IS NOT NULL",
                    $descending => "($column < ? OR $column IS NULL)",
                    default => "$column > ?",
                };
                $parts[] = implode(' AND ', [...$prefix, $next]);
                array_push($parameters, ...array_slice($this->after, 0, $i));
                if ($value !== null) {
                    $parameters[] = $value;
                }
            }
            $prefix[] = "$column <=> ?";
        }

        return '('.implode(' OR ', $parts).')';
    }

    public function window(int $limit): string
    {
        $order = array_map(fn ($column) => $column.' '.$this->direction, $this->columns);
        $sort = $order ? ' ORDER BY '.implode(', ', $order) : '';

        return $sort.' LIMIT '.($limit + 1).' OFFSET '.$this->offset;
    }

    public function pageSize(int $limit): int
    {
        return min($limit, self::MAX_OFFSET_ROWS - $this->offset);
    }

    public function next(array $rows): ?string
    {
        $offset = $this->stable ? 0 : $this->offset + count($rows);
        if ($offset >= self::MAX_OFFSET_ROWS) {
            return null;
        }

        $last = $rows[array_key_last($rows)];
        $after = $this->stable ? array_map(fn ($i) => $last[$i], $this->positions) : null;

        return Crypt::encryptString(json_encode(['scope' => $this->scope, 'offset' => $offset, 'after' => $after], JSON_THROW_ON_ERROR));
    }

    private function decode(string $cursor): array
    {
        try {
            $decoded = json_decode(Crypt::decryptString($cursor), true, flags: JSON_THROW_ON_ERROR);
            if (($decoded['scope'] ?? null) === $this->scope) {
                return $decoded;
            }
        } catch (DecryptException|JsonException) {
            // Um cursor malformado exige a mesma recuperação que um cursor de outra revisão.
        }
        throw ValidationException::withMessages(['cursor' => 'A página não corresponde à consulta atual. Atualize a tabela.']);
    }
}
