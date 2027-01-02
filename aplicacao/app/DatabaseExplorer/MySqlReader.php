<?php

declare(strict_types=1);

namespace App\DatabaseExplorer;

use App\DatabaseExplorer\MySql\Catalog;
use App\DatabaseExplorer\MySql\CatalogSections;
use App\DatabaseExplorer\MySql\DataPage;
use Illuminate\Validation\ValidationException;
use PDO;

/** Revalida a visibilidade do objeto no catálogo MySQL a cada leitura. */
final class MySqlReader implements DatabaseReader
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    public function read(PDO $connection, string $action, array $input): array
    {
        $options = $this->validate($action, $input);
        $catalog = new Catalog($connection);
        $limit = (int) ($options['limit'] ?? 100);

        if ($action === 'schemas' || $action === 'objects') {
            return $catalog->listing($options, $limit);
        }

        if ($action === 'rows') {
            $table = $catalog->describe($options['schema'], $options['object'], false);

            return (new DataPage($connection))->fetch($table, $options, $limit);
        }

        $result = match ($action) {
            'diagram' => $catalog->diagram($options, $limit),
            'extras' => (new CatalogSections($connection))->inspect($catalog, $options['schema'], $options['object'] ?? null),
            'structure' => $catalog->describe($options['schema'], $options['object'], true),
        };
        abort_if(strlen(json_encode($result, JSON_THROW_ON_ERROR)) > self::MAX_BYTES, 413,
            'A estrutura excede 2 MiB. Tente consultar menos objetos por vez.');

        return $result;
    }

    private function validate(string $action, array $input): array
    {
        $identifier = ['required', 'string', 'max:64', 'not_regex:/\x00/'];
        $object = ['schema' => $identifier, 'object' => $identifier];
        $listing = ['search' => ['string', 'max:128'], 'offset' => ['sometimes', 'required', 'integer:strict', 'min:0']];
        $rules = match ($action) {
            'schemas' => $listing + ['internal' => ['boolean']],
            'objects' => $listing + [
                'schema' => $identifier,
                'type' => ['in:table,view'],
                'column' => ['string', 'max:128'],
            ],
            'extras' => ['schema' => $identifier, 'object' => ['sometimes', ...$identifier]],
            'diagram' => [
                'schema' => $identifier,
                'objects' => ['sometimes', 'required', 'list', 'max:100'],
                'objects.*' => [...$identifier, 'distinct:strict'],
                'offset' => $listing['offset'],
                'limit' => ['sometimes', 'required', 'integer:strict', 'between:1,100'],
            ],
            'structure' => $object,
            'rows' => $object + [
                '_profile' => ['string', 'max:256'],
                'sort' => ['nullable', 'string', 'max:64'],
                'dir' => ['in:asc,desc'],
                'cursor' => ['nullable', 'string', 'max:65536'],
                'filter' => ['nullable', 'array:column,operator,value'],
                'filter.column' => ['required_with:filter', 'string', 'max:64'],
                'filter.operator' => ['required_with:filter', 'in:eq,contains,null,notNull,lt,gt'],
                'filter.value' => ['string', 'max:1024'],
                'filters' => ['list', 'max:32', 'prohibits:filter'],
                'filters.*' => ['required', 'array:column,operator,value'],
                'filters.*.column' => $identifier,
                'filters.*.operator' => ['required', 'in:eq,contains,null,notNull,lt,gt'],
                'filters.*.value' => ['string', 'max:4096'],
                'orders' => ['list', 'max:8', 'prohibits:sort,dir'],
                'orders.*' => ['required', 'array:sort,dir'],
                'orders.*.sort' => [...$identifier, 'distinct:strict'],
                'orders.*.dir' => ['required', 'in:asc,desc'],
            ],
            default => throw ValidationException::withMessages(['action' => 'Operação de leitura inválida.']),
        };

        $validated = validator($input, $rules + [
            'limit' => ['sometimes', 'required', 'integer:strict', 'between:1,500'],
            'sql' => ['missing'],
        ], [
            'limit.*' => $action === 'diagram' ? 'Escolha de 1 a 100 objetos por vez.' : 'Escolha um limite de 1 a 500 registros.',
            'filter.*' => 'Informe uma coluna, uma condição e um valor compatíveis.',
            'filters.*' => 'Informe até 32 filtros com coluna, condição e valor compatíveis.',
            'orders.*' => 'Escolha até 8 colunas distintas e uma direção para cada uma.',
            'objects.*' => 'Escolha de 1 a 100 nomes distintos para o diagrama.',
            'cursor.*' => 'Atualize a tabela para recomeçar a leitura.',
            'sql.*' => 'O explorador aceita somente operações de leitura predefinidas.',
        ])->validate();

        foreach ($validated['filters'] ?? (isset($validated['filter']) ? [$validated['filter']] : []) as $filter) {
            if (! is_array($filter) || ! isset($filter['column'], $filter['operator'])
                || (! in_array($filter['operator'], ['null', 'notNull'], true) && ! isset($filter['value']))) {
                throw ValidationException::withMessages(['filter' => 'Complete o filtro antes de pesquisar.']);
            }
        }

        return $validated;
    }
}
