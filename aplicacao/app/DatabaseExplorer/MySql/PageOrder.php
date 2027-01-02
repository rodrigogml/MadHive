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

    private array $directions;

    private string $scope;

    private ?array $after;

    private int $offset;

    public bool $stable;

    public function __construct(array $table, array $options)
    {
        $columns = $table['columns'];
        $spec = $options['orders'] ?? [];
        if (isset($options['sort']) && $options['sort'] !== '') {
            $spec = [['sort' => $options['sort'], 'dir' => $options['dir'] ?? 'asc']];
        }
        $directions = [];
        $names = array_column($columns, 'name');
        foreach ($spec as $sort) {
            $position = array_search($sort['sort'], $names, true);
            if ($position === false || $columns[$position]['binary'] || isset($directions[$position])) {
                throw ValidationException::withMessages(['sort' => 'Escolha colunas distintas e disponíveis para ordenação.']);
            }
            $directions[$position] = $sort['dir'] === 'desc' ? 'DESC' : 'ASC';
        }

        $key = $this->uniqueKey($table);
        // Acrescenta a chave como desempate, preservando a direção explícita de cada componente.
        $fallback = $spec === [] ? ($options['dir'] ?? 'asc') : $spec[array_key_last($spec)]['dir'];
        foreach ($key as $position) {
            $directions[$position] ??= $fallback === 'desc' ? 'DESC' : 'ASC';
        }
        $this->positions = array_keys($directions);
        $this->directions = array_values($directions);
        $this->columns = array_map(fn ($i) => Catalog::quote($columns[$i]['name']), $this->positions);
        $this->stable = $key !== [] && $this->fitsCursor($columns);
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

    /** Reserva margem para cifra e codificação do cursor de 64 KiB, mesmo com escapes JSON em várias colunas. */
    private function fitsCursor(array $columns): bool
    {
        $bytes = 0;
        foreach ($this->positions as $i) {
            $column = $columns[$i];
            if (! $this->comparable($column)) {
                return false;
            }
            $bytes += preg_match('/^(?:var)?char\((\d+)\)/i', $column['type'], $match) ? 6 * (int) $match[1] : 80;
        }

        return $bytes <= 32768;
    }

    /** Preserva a ordenação de NULL do MySQL nos dois sentidos, inclusive em caso de empate. */
    public function continuation(array &$parameters): ?string
    {
        if ($this->after === null) {
            return null;
        }
        $parts = [];
        $prefix = [];
        foreach ($this->columns as $i => $column) {
            $descending = $this->directions[$i] === 'DESC';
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
        $order = array_map(fn ($column, $dir) => "$column $dir", $this->columns, $this->directions);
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

        return Crypt::encryptString(json_encode(['scope' => $this->scope, 'offset' => $offset, 'after' => $after],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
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
