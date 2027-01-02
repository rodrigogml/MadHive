<?php

declare(strict_types=1);

namespace App\DatabaseExplorer;

use App\DatabaseExplorer\MySql\Catalog;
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

        $table = $catalog->describe($options['schema'], $options['object'], $action === 'structure');
        if ($action === 'structure') {
            abort_if(strlen(json_encode($table, JSON_THROW_ON_ERROR)) > self::MAX_BYTES, 413,
                'A estrutura deste objeto excede o limite de 2 MiB.');

            return $table;
        }

        return (new DataPage($connection))->fetch($table, $options, $limit);
    }

    private function validate(string $action, array $input): array
    {
        $identifier = ['required', 'string', 'max:64', 'not_regex:/\x00/'];
        $object = ['schema' => $identifier, 'object' => $identifier];
        $listing = ['search' => ['string', 'max:128'], 'offset' => ['sometimes', 'required', 'integer:strict', 'min:0']];
        $rules = match ($action) {
            'schemas' => $listing + ['internal' => ['boolean']],
            'objects' => $listing + ['schema' => $identifier],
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
            ],
            default => throw ValidationException::withMessages(['action' => 'Operação de leitura inválida.']),
        };

        $validated = validator($input, $rules + [
            'limit' => ['sometimes', 'required', 'integer:strict', 'between:1,500'],
            'sql' => ['missing'],
        ], [
            'limit.*' => 'Escolha um limite de 1 a 500 registros.',
            'filter.*' => 'Informe uma coluna, uma condição e um valor compatíveis.',
            'cursor.*' => 'Atualize a tabela para recomeçar a leitura.',
            'sql.*' => 'O explorador aceita somente operações de leitura predefinidas.',
        ])->validate();

        if (isset($validated['filter'])) {
            $filter = $validated['filter'];
            if (! is_array($filter) || ! isset($filter['column'], $filter['operator'])
                || (! in_array($filter['operator'], ['null', 'notNull'], true) && ! isset($filter['value']))) {
                throw ValidationException::withMessages(['filter' => 'Complete o filtro antes de pesquisar.']);
            }
        }

        return $validated;
    }
}
