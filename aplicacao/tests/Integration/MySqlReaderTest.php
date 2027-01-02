<?php

declare(strict_types=1);

namespace Tests\Integration;

use App\DatabaseExplorer\MySqlReader;
use Illuminate\Validation\ValidationException;
use PDO;
use Pdo\Mysql;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

/**
 * Requer uma instância de laboratório com tests/Fixtures/mysql-explorer.sql.
 * As duas contas têm SELECT e SHOW VIEW em loja. Somente a primeira vê loja_extra.
 */
final class MySqlReaderTest extends TestCase
{
    private PDO $db;

    private MySqlReader $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->db = $this->connect('TEST');
        $this->reader = new MySqlReader;
    }

    private function connect(string $role): PDO
    {
        $port = getenv('MYSQL_EXPLORER_TEST_PORT');
        $user = getenv("MYSQL_EXPLORER_{$role}_USER");
        $password = getenv("MYSQL_EXPLORER_{$role}_PASSWORD");
        if (! $port || ! $user || $password === false) {
            $this->markTestSkipped('Configure a instância descartável e as contas de leitura.');
        }
        self::assertTrue(ctype_digit($port) && (int) $port <= 65535);
        $pdo = new PDO("mysql:host=127.0.0.1;port={$port};charset=utf8mb4", $user, $password, [
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => true,
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            Mysql::ATTR_MULTI_STATEMENTS => false,
            Mysql::ATTR_LOCAL_INFILE => false,
            Mysql::ATTR_USE_BUFFERED_QUERY => false,
        ]);
        $pdo->exec('SET SESSION TRANSACTION READ ONLY');
        $pdo->exec('SET SESSION MAX_EXECUTION_TIME = 15000');

        return $pdo;
    }

    private function rows(string $object, array $options = []): array
    {
        return $this->reader->read($this->db, 'rows', $options + ['schema' => 'loja', 'object' => $object]);
    }

    private function extras(?string $object = null): array
    {
        $options = $object === null ? [] : compact('object');
        $metadata = $this->reader->read($this->db, 'extras', $options + ['schema' => 'loja']);
        foreach ($metadata['sections'] as $section) {
            foreach ($section['rows'] as $row) {
                self::assertCount(count($section['columns']), $row);
            }
        }

        return array_column($metadata['sections'], null, 'title');
    }

    public function test_busca_coluna_em_todo_o_esquema_e_restringe_por_tipo_de_objeto(): void
    {
        $objects = fn (array $options) => $this->reader->read($this->db, 'objects', ['schema' => 'loja'] + $options)['items'];
        self::assertSame([['name' => 'pedidos', 'type' => 'table']], $objects(['type' => 'table', 'column' => 'CLIENTE_ID']));
        self::assertSame([['name' => 'pedidos_pagos', 'type' => 'view']], $objects(['type' => 'view', 'column' => 'TOTAL']));
        self::assertSame([], $objects(['column' => '%']));
        self::assertSame([], $objects(['search' => 'arqu', 'column' => 'total']));
    }

    public function test_consulta_expressoes_particoes_dependencias_e_avisa_sobre_recursos_ausentes(): void
    {
        $inventory = $this->reader->read($this->db, 'structure', ['schema' => 'loja', 'object' => 'estoque']);
        $columns = array_column($inventory['columns'], null, 'name');
        $indexes = array_column($inventory['indexes'], null, 'name');
        self::assertNotNull($columns['descricao']['collation']);
        self::assertStringContainsString('unidades', $columns['dobro']['generation']);
        self::assertSame(8, $indexes['idx_descricao']['parts'][0]['prefix']);
        self::assertSame('desc', $indexes['idx_descricao']['parts'][1]['dir']);
        self::assertTrue($indexes['idx_descricao']['visible']);
        self::assertFalse($indexes['idx_descricao']['simple']);
        $version = (string) $this->db->getAttribute(PDO::ATTR_SERVER_VERSION);
        if (version_compare($version, '8.0.13', '>=')) {
            self::assertStringContainsString('unidades', $indexes['idx_expressao']['parts'][0]['expression']);
        }

        $sections = $this->extras('estoque');
        self::assertSame('InnoDB', $sections['Mecanismo']['rows'][0][0]);
        self::assertArrayHasKey('Gatilhos', $sections);
        if (version_compare($version, '8.0.16', '>=')) {
            self::assertSame('chk_unidades', $sections['Restrições CHECK']['rows'][0][0]);
            self::assertSame('YES', $sections['Restrições CHECK']['rows'][0][1]);
        } else {
            self::assertTrue($sections['Restrições CHECK']['partial']);
        }
        self::assertCount(2, $this->extras('historico')['Partições']['rows']);
        $view = $this->extras('pedidos_pagos');
        self::assertSame('INVOKER', $view['Propriedades da view']['rows'][0][2]);
        if (version_compare($version, '8.0.13', '>=')) {
            self::assertSame([['loja', 'pedidos']], $view['Dependências da view']['rows']);
            self::assertSame([['loja', 'pedidos_pagos']], $this->extras('pedidos')['Views dependentes']['rows']);
        } else {
            self::assertTrue($view['Dependências da view']['partial']);
        }
        self::assertSame(['Rotinas', 'Eventos'], array_keys($this->extras()));
    }

    public function test_diagrama_em_lotes_com_chaves_compostas_autorreferencia_e_relacao_entre_bases(): void
    {
        $read = fn (array $options) => $this->reader->read($this->db, 'diagram', $options + ['schema' => 'loja']);
        $slice = $read(['objects' => ['itens_pedido', 'entregas', 'estoque']]);
        self::assertNotEmpty($slice['version']);
        self::assertSame([], $slice['warnings']);
        self::assertNull($slice['nextOffset']);
        self::assertSame(['entregas', 'estoque', 'itens_pedido'], array_column($slice['items'], 'name'));
        [$deliveries, $inventory, $items] = $slice['items'];
        self::assertCount(1, $deliveries['foreignKeys']);
        self::assertCount(1, $items['referencedBy']);
        self::assertSame(['pedido_id', 'produto_id'], $items['referencedBy'][0]['columns']);
        self::assertSame(['pedido', 'produto'], $items['referencedBy'][0]['references']);
        self::assertSame('entregas', $items['referencedBy'][0]['table']);
        self::assertSame('estoque', $inventory['referencedBy'][0]['table']);
        self::assertSame('loja_extra', $inventory['foreignKeys'][1]['schema']);
        self::assertArrayNotHasKey('ddl', $items);
        self::assertArrayNotHasKey('rows', $items);
        $other = $read(['schema' => 'loja_extra', 'objects' => ['pedidos']]);
        self::assertSame('estoque', $other['items'][0]['referencedBy'][0]['table']);
        self::assertNotEmpty($read(['objects' => ['inexistente']])['warnings']);

        $all = [];
        $offset = 0;
        do {
            $page = $read(['offset' => $offset, 'limit' => 3]);
            array_push($all, ...array_column($page['items'], 'name'));
            $offset = $page['nextOffset'];
            self::assertLessThan(100, count($all));
        } while ($offset !== null);
        $objects = $this->reader->read($this->db, 'objects', ['schema' => 'loja']);
        self::assertSame(array_column($objects['items'], 'name'), $all);
    }

    public function test_destino_invisivel_nao_vaza_por_referencia_nem_ddl(): void
    {
        $limited = $this->connect('RESTRICTED');
        $structure = $this->reader->read($limited, 'structure', ['schema' => 'loja', 'object' => 'estoque']);
        self::assertSame(['fk_anterior'], array_column($structure['foreignKeys'], 'name'));
        self::assertNotEmpty($structure['warnings']);
        self::assertNull($structure['ddl']);
        self::assertStringNotContainsString('loja_extra', json_encode($structure, JSON_THROW_ON_ERROR));
        $diagram = $this->reader->read($limited, 'diagram', ['schema' => 'loja', 'objects' => ['estoque']]);
        self::assertNotEmpty($diagram['warnings']);
        self::assertStringNotContainsString('loja_extra', json_encode($diagram, JSON_THROW_ON_ERROR));
    }

    public function test_filtra_todos_os_pares_e_pagina_ordenacao_mista_com_nulos_e_empates(): void
    {
        $items = $this->rows('itens_pedido', [
            'filters' => [
                ['column' => 'pedido_id', 'operator' => 'eq', 'value' => '1048'],
                ['column' => 'produto_id', 'operator' => 'eq', 'value' => '2'],
            ],
        ]);
        self::assertSame([['1048', '2', '1']], $items['rows']);
        $orders = [['sort' => 'cliente_id', 'dir' => 'asc'], ['sort' => 'total', 'dir' => 'desc']];
        $filters = [
            ['column' => 'id', 'operator' => 'gt', 'value' => '1042'],
            ['column' => 'id', 'operator' => 'lt', 'value' => '1049'],
        ];
        $cursor = null;
        $ids = [];
        do {
            $page = $this->rows('pedidos', compact('cursor', 'orders', 'filters') + ['limit' => 1]);
            self::assertTrue($page['stable']);
            $ids[] = $page['rows'][0][0];
            $cursor = $page['nextCursor'];
            self::assertLessThanOrEqual(6, count($ids));
        } while ($cursor);
        self::assertSame(['1043', '1048', '1045', '1047', '1046', '1044'], $ids);
    }

    public function test_esquemas_e_objetos_sao_paginados_e_pesquisaveis_sem_curingas(): void
    {
        $first = $this->reader->read($this->db, 'schemas', ['search' => 'LOJA', 'limit' => 1]);
        self::assertSame(['items' => ['loja'], 'nextOffset' => 1], $first);
        $next = $this->reader->read($this->db, 'schemas', ['search' => 'loja', 'offset' => $first['nextOffset']]);
        self::assertSame(['items' => ['loja_extra'], 'nextOffset' => null], $next);
        $all = $this->reader->read($this->db, 'schemas', ['internal' => true]);
        self::assertContains('information_schema', $all['items']);
        $filtered = $this->reader->read($this->db, 'objects', ['schema' => 'loja', 'search' => 'PEDIDOS']);
        self::assertSame([
            ['name' => 'pedidos', 'type' => 'table'],
            ['name' => 'pedidos_pagos', 'type' => 'view'],
        ], $filtered['items']);
        self::assertSame([], $this->reader->read($this->db, 'objects', ['schema' => 'loja', 'search' => '%'])['items']);
    }

    public function test_descreve_tabela_view_e_chave_composta_sem_pedir_registros(): void
    {
        $structure = fn ($object) => $this->reader->read($this->db, 'structure', ['schema' => 'loja', 'object' => $object]);
        $orders = $structure('pedidos');
        self::assertSame('Pedidos da loja', $orders['comment']);
        self::assertSame('Vínculo opcional', $orders['columns'][1]['comment']);
        self::assertTrue($orders['columns'][1]['nullable']);
        self::assertSame('Pendente', $orders['columns'][2]['default']);
        self::assertSame('SET NULL', $orders['foreignKeys'][0]['onDelete']);
        self::assertStringContainsString('CREATE TABLE', $orders['ddl']);
        self::assertArrayNotHasKey('rows', $orders);
        $items = $structure('itens_pedido');
        self::assertTrue($items['indexes'][0]['primary']);
        self::assertSame(['pedido_id', 'produto_id'], $items['indexes'][0]['columns']);
        $fk = $structure('entregas')['foreignKeys'];
        self::assertCount(1, $fk);
        self::assertSame(['pedido', 'produto'], $fk[0]['columns']);
        self::assertSame(['pedido_id', 'produto_id'], $fk[0]['references']);
        self::assertSame('itens_pedido', $fk[0]['table']);
        self::assertSame([], $this->rows('entregas')['rows']);
        $view = $structure('pedidos_pagos');
        self::assertSame('view', $view['type']);
        self::assertStringContainsString('VIEW', $view['ddl']);
        self::assertCount(3, $this->rows('pedidos_pagos')['rows']);
    }

    public function test_distingue_homonimos_e_revalida_visibilidade_para_cada_conta(): void
    {
        self::assertSame([['8']], $this->rows('pedidos', ['schema' => 'loja_extra'])['rows']);
        self::assertCount(6, $this->rows('pedidos')['rows']);
        $limited = $this->connect('RESTRICTED');
        self::assertSame(['loja'], $this->reader->read($limited, 'schemas', [])['items']);
        foreach (['objects', 'structure', 'rows'] as $action) {
            try {
                $this->reader->read($limited, $action, ['schema' => 'loja_extra', 'object' => 'pedidos']);
                self::fail("O segundo esquema não deveria estar disponível para $action.");
            } catch (HttpException $error) {
                self::assertSame(404, $error->getStatusCode());
            }
        }
    }

    public function test_pagina_um_milhao_de_registros_pela_chave_com_filtro_e_ordem(): void
    {
        $options = ['limit' => 2, 'dir' => 'desc', 'filter' => ['column' => 'id', 'operator' => 'gt', 'value' => '999997']];
        $first = $this->rows('movimentos', $options);
        self::assertTrue($first['stable']);
        self::assertSame([['1000000'], ['999999']], $first['rows']);
        $next = $this->rows('movimentos', $options + ['cursor' => $first['nextCursor']]);
        self::assertSame([['999998']], $next['rows']);
        self::assertNull($next['nextCursor']);
    }

    public function test_percorre_chave_composta_nulos_e_empates_em_ambas_as_direcoes(): void
    {
        foreach (['asc', 'desc'] as $dir) {
            $ids = [];
            $cursor = null;
            do {
                $page = $this->rows('pedidos', compact('cursor', 'dir') + ['sort' => 'cliente_id', 'limit' => 1]);
                self::assertTrue($page['stable']);
                $ids[] = $page['rows'][0][0];
                $cursor = $page['nextCursor'];
                self::assertLessThanOrEqual(6, count($ids));
            } while ($cursor);
            $expected = ['1043', '1045', '1048', '1047', '1046', '1044'];
            self::assertSame($dir === 'asc' ? $expected : array_reverse($expected), $ids);
        }
        $first = $this->rows('itens_pedido', ['limit' => 5]);
        $next = $this->rows('itens_pedido', ['limit' => 5, 'cursor' => $first['nextCursor']]);
        self::assertSame([['1048', '2', '1']], $next['rows']);
        $noKey = $this->rows('sem_chave', ['limit' => 2]);
        self::assertFalse($noKey['stable']);
        self::assertSame([['ação']], $this->rows('sem_chave', ['limit' => 2, 'cursor' => $noKey['nextCursor']])['rows']);
    }

    public function test_valores_exatos_e_filtros_com_colunas_reservadas_e_caracteres_especiais(): void
    {
        $page = $this->rows('arquivo');
        self::assertNull($page['rows'][0][2]);
        self::assertSame('', $page['rows'][1][2]);
        self::assertSame(0, $page['rows'][1][3]['bytes']);
        $last = $page['rows'][2];
        self::assertSame('18446744073709551615', $last[0]);
        self::assertSame('12345678901234567890.12345', $last[1]);
        self::assertSame(6000, $last[2]['bytes']);
        self::assertSame(str_repeat('é', 2048), $last[2]['value']);
        self::assertSame(['truncated' => true, 'binary' => true, 'bytes' => 3, 'value' => null], $last[3]);

        foreach ([
            [['column' => 'select', 'operator' => 'eq', 'value' => ''], ['2']],
            [['column' => 'select', 'operator' => 'null'], ['1']],
            [['column' => 'A`B', 'operator' => 'notNull'], ['2', $last[0]]],
            [['column' => 'função', 'operator' => 'contains', 'value' => '_100%'], [$last[0]]],
            [['column' => 'id', 'operator' => 'lt', 'value' => '2'], ['1']],
            [['column' => 'função', 'operator' => 'eq', 'value' => "d'água"], []],
        ] as [$filter, $expected]) {
            self::assertSame($expected, array_column($this->rows('arquivo', compact('filter'))['rows'], 0));
        }
    }

    public function test_recusa_colunas_desconhecidas_binarios_e_cursores_de_outro_destino(): void
    {
        $cursor = $this->rows('arquivo', ['limit' => 1, '_profile' => 'dev:1'])['nextCursor'];
        foreach ([
            ['limit' => 1, '_profile' => 'homologacao:1', 'cursor' => $cursor],
            ['limit' => 1, '_profile' => 'dev:2', 'cursor' => $cursor],
            ['cursor' => 'incompleto'],
            ['sort' => 'valor DESC'],
            ['sort' => 'A`B'],
            ['filter' => ['column' => 'A`B', 'operator' => 'eq', 'value' => 'abc']],
            ['filter' => ['column' => 'id', 'operator' => 'eq', 'value' => 'abc']],
            ['filter' => ['column' => 'outra', 'operator' => 'contains', 'value' => 'abc']],
        ] as $options) {
            try {
                $this->rows('arquivo', $options);
                self::fail('A solicitação inválida deveria ter sido recusada.');
            } catch (ValidationException $error) {
                self::assertNotEmpty($error->errors());
            }
        }
    }
}
