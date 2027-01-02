<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\DatabaseExplorer\MySql\DataPage;
use App\DatabaseExplorer\MySql\PageOrder;
use App\DatabaseExplorer\MySqlReader;
use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use PDOStatement;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class MySqlReaderTest extends TestCase
{
    public function test_valida_acao_identificadores_limites_e_filtros_antes_de_consultar(): void
    {
        $connection = $this->createMock(PDO::class);
        $connection->expects($this->never())->method('prepare');
        foreach ([
            ['sql', []],
            ['rows', ['sql' => 'SELECT 1']],
            ['schemas', ['limit' => '']],
            ['schemas', ['offset' => -1]],
            ['objects', ['schema' => "a\0b"]],
            ['objects', ['type' => 'unknown']],
            ['objects', ['column' => str_repeat('a', 129)]],
            ['extras', ['object' => '']],
            ['diagram', ['objects' => []]],
            ['diagram', ['objects' => ['x', 'x']]],
            ['diagram', ['objects' => ['x' => 'y']]],
            ['diagram', ['objects' => [str_repeat('a', 65)]]],
            ['diagram', ['limit' => 101]],
            ['diagram', ['offset' => -1]],
            ['structure', ['object' => str_repeat('a', 65)]],
            ['rows', ['object' => null]],
            ['rows', ['dir' => 'down']],
            ['rows', ['limit' => 0]],
            ['rows', ['limit' => 501]],
            ['rows', ['filter' => []]],
            ['rows', ['filter' => ['column' => 'id', 'operator' => 'eq']]],
            ['rows', ['filter' => ['column' => 'id', 'operator' => 'eq', 'value' => str_repeat('0', 1025)]]],
            ['rows', ['filter' => ['column' => 'id', 'operator' => 'like', 'value' => 'a']]],
            ['rows', ['filters' => [['column' => 'a', 'operator' => 'gt']]]],
            ['rows', ['filters' => [['column' => 'id', 'operator' => 'eq', 'value' => str_repeat('0', 4097)]]]],
            ['rows', ['filters' => [['column' => 'a', 'operator' => 'null', 'expr' => 'x']]]],
            ['rows', ['filters' => ['a' => ['column' => 'id', 'operator' => 'null']]]],
            ['rows', ['filters' => array_fill(0, 33, ['column' => 'a', 'operator' => 'null'])]],
            ['rows', ['filters' => [['column' => 'x', 'operator' => 'null']], 'filter' => ['column' => 'y', 'operator' => 'null']]],
            ['rows', ['orders' => [['sort' => 'id', 'dir' => 'asc']], 'sort' => 'id']],
            ['rows', ['orders' => [['sort' => 'id', 'dir' => 'desc'], ['sort' => 'id', 'dir' => 'asc']]]],
            ['rows', ['orders' => [['sort' => 'id', 'dir' => 'unknown']]]],
            ['rows', ['orders' => [['sort' => 'id']]]],
            ['rows', ['orders' => array_map(fn ($id) => ['sort' => 'n'.$id, 'dir' => 'asc'], range(1, 9))]],
        ] as [$action, $options]) {
            try {
                (new MySqlReader)->read($connection, $action, $options + ['schema' => 'loja', 'object' => 'pedidos']);
                self::fail('Uma opção inválida deveria interromper a leitura.');
            } catch (ValidationException $e) {
                self::assertNotEmpty($e->errors());
            }
        }
    }

    public function test_diagrama_com_cem_objetos_executa_seis_leituras_sem_pedir_registros_ou_ddl(): void
    {
        $objects = [];
        $columns = [];
        foreach (range(1, 100) as $id) {
            $objects[] = ['TABLE_NAME' => 't'.$id, 'TABLE_TYPE' => 'BASE TABLE'];
            $columns[] = [
                'TABLE_NAME' => 't'.$id, 'COLUMN_NAME' => 'id', 'DATA_TYPE' => 'int', 'COLUMN_TYPE' => 'int',
                'IS_NULLABLE' => 'NO', 'COLUMN_DEFAULT' => null, 'COLUMN_COMMENT' => '', 'EXTRA' => '',
                'ORDINAL_POSITION' => '1', 'GENERATION_EXPRESSION' => '', 'COLLATION_NAME' => null,
            ];
        }
        $db = $this->createMock(PDO::class);
        $db->expects($this->exactly(6))->method('prepare')->willReturnCallback(function (string $sql) use ($objects, $columns) {
            self::assertStringStartsWith('SELECT ', $sql);
            $stmt = $this->createMock(PDOStatement::class);
            $stmt->expects($this->once())->method('execute');
            $stmt->expects($this->once())->method('closeCursor');
            if (str_contains($sql, 'FROM information_schema.COLUMNS')) {
                $stmt->method('fetch')->willReturn(...[...$columns, false]);
            } elseif (str_contains($sql, 'FROM information_schema.STATISTICS') || str_contains($sql, 'FROM information_schema.KEY_COLUMN_USAGE')) {
                $stmt->method('fetch')->willReturn(false);
            } else {
                $stmt->method('fetchAll')->willReturn(match (true) {
                    str_contains($sql, 'FROM information_schema.SCHEMATA') => [['SCHEMA_NAME' => 'loja']],
                    str_contains($sql, 'FROM information_schema.TABLES') => $objects,
                    str_contains($sql, 'VERSION()') => [['server_version' => '9.7.2']],
                });
            }

            return $stmt;
        });
        $result = (new MySqlReader)->read($db, 'diagram', ['schema' => 'loja', 'objects' => array_column($objects, 'TABLE_NAME')]);
        self::assertCount(100, $result['items']);
        self::assertSame('id', $result['items'][99]['columns'][0]['name']);
        self::assertSame('9.7.2', $result['version']);
        self::assertSame([], $result['warnings']);
    }

    public function test_inspecao_sinaliza_definicao_truncada_e_acesso_parcial_sem_vazar_erro_do_driver(): void
    {
        $db = $this->createMock(PDO::class);
        $schema = $this->createStub(PDOStatement::class);
        $schema->method('fetchAll')->willReturn([['SCHEMA_NAME' => 'loja']]);
        $routines = $this->createMock(PDOStatement::class);
        $routines->method('fetch')->willReturn(
            ['fn', 'FUNCTION', 'int', 'YES', 'NO SQL', 'INVOKER', str_repeat('é', 1025)],
            ['sp', 'PROCEDURE', null, 'NO', 'READS SQL DATA', 'DEFINER', null],
            false
        );
        $routines->expects($this->once())->method('closeCursor');
        $events = $this->createStub(PDOStatement::class);
        $error = new PDOException('Erro reservado do servidor');
        $error->errorInfo = ['42000', 1142];
        $events->method('execute')->willThrowException($error);
        $db->expects($this->exactly(3))->method('prepare')->willReturn($schema, $routines, $events);

        $result = (new MySqlReader)->read($db, 'extras', ['schema' => 'loja']);
        self::assertSame(str_repeat('é', 1024).'…', $result['sections'][0]['rows'][0][6]);
        self::assertTrue($result['sections'][0]['partial']);
        self::assertTrue($result['sections'][1]['partial']);
        self::assertSame([], $result['sections'][1]['rows']);
        self::assertStringNotContainsString('Erro reservado', implode(' ', $result['warnings']));
    }

    public function test_grade_combina_filtros_com_parametros_e_desempata_chave_com_ordenacao_mista(): void
    {
        $table = [
            'columns' => [
                ['name' => 'id', 'type' => 'int', 'binary' => false, 'nullable' => false],
                ['name' => 'nome', 'type' => 'varchar(20)', 'binary' => false, 'nullable' => true],
                ['name' => 'valor', 'type' => 'decimal(8,2)', 'binary' => false, 'nullable' => true],
            ],
            'indexes' => [['unique' => true, 'simple' => true, 'columns' => ['id']]]];
        $options = [
            'schema' => 'loja', 'object' => 'pedidos',
            'filters' => [
                ['column' => 'nome', 'operator' => 'contains', 'value' => "d'água"],
                ['column' => 'valor', 'operator' => 'lt', 'value' => '12.30'],
                ['column' => 'id', 'operator' => 'notNull'],
            ],
            'orders' => [['sort' => 'nome', 'dir' => 'desc'], ['sort' => 'valor', 'dir' => 'asc']],
        ];
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->expects($this->once())->method('execute')->with(["d'água", '12.30']);
        $stmt->method('fetch')->willReturn(false);
        $db = $this->createMock(PDO::class);
        $db->expects($this->once())->method('prepare')->with($this->callback(function (string $sql): bool {
            self::assertStringEndsWith('WHERE LOCATE(?, `nome`) > 0 AND `valor` < ? AND `id` IS NOT NULL ORDER BY `nome` DESC, `valor` ASC, `id` ASC LIMIT 11 OFFSET 0', $sql);

            return true;
        }))->willReturn($stmt);
        (new DataPage($db))->fetch($table, $options, 10);

        $cursor = (new PageOrder($table, $options))->next([['5', 'ABC', null]]);
        $next = new PageOrder($table, $options + compact('cursor'));
        $params = [];
        self::assertSame('((`nome` < ? OR `nome` IS NULL) OR `nome` <=> ? AND `valor` IS NOT NULL OR `nome` <=> ? AND `valor` <=> ? AND `id` > ?)', $next->continuation($params));
        self::assertSame(['ABC', 'ABC', 'ABC', null, '5'], $params);
        $options['orders'][1]['dir'] = 'desc';
        $this->expectException(ValidationException::class);
        new PageOrder($table, $options + compact('cursor'));
    }

    public function test_lista_somente_os_nomes_visiveis_com_limite_e_uma_linha_de_continuacao(): void
    {
        $statement = $this->createMock(PDOStatement::class);
        $statement->expects($this->once())->method('execute')->with(['loja']);
        $statement->expects($this->once())->method('fetchAll')->willReturn([
            ['SCHEMA_NAME' => 'loja'],
            ['SCHEMA_NAME' => 'loja_extra'],
        ]);
        $statement->expects($this->once())->method('closeCursor');
        $db = $this->createMock(PDO::class);
        $db->expects($this->once())->method('prepare')->with($this->callback(function (string $sql): bool {
            self::assertStringContainsString('NOT IN', $sql);
            self::assertStringEndsWith('LIMIT 2 OFFSET 0', $sql);

            return true;
        }))->willReturn($statement);

        $result = (new MySqlReader)->read($db, 'schemas', ['limit' => 1, 'search' => 'loja']);
        self::assertSame(['items' => ['loja'], 'nextOffset' => 1], $result);
    }

    public function test_texto_termina_no_ultimo_caractere_completo_e_o_binario_nao_vem_na_consulta(): void
    {
        $table = [
            'columns' => [
                ['name' => 'a`b', 'type' => 'text', 'binary' => false],
                ['name' => 'arquivo', 'type' => 'blob', 'binary' => true],
            ],
            'indexes' => [],
        ];
        $text = str_repeat('a', 4095);
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->expects($this->once())->method('execute')->with(["d'água"]);
        $stmt->method('fetch')->willReturn(['4097:'.$text."\xc3", '12'], ['0:', null], false);
        $stmt->expects($this->once())->method('closeCursor');
        $db = $this->createMock(PDO::class);
        $db->expects($this->once())->method('prepare')->with($this->callback(function (string $sql): bool {
            self::assertStringContainsString('OCTET_LENGTH(`arquivo`)', $sql);
            self::assertStringContainsString('FROM `loja`.`pedido` WHERE LOCATE(?, `a``b`) > 0', $sql);
            self::assertStringNotContainsString('COUNT(', $sql);

            return true;
        }))->willReturn($stmt);

        $data = (new DataPage($db))->fetch($table, [
            'schema' => 'loja', 'object' => 'pedido',
            'filter' => ['column' => 'a`b', 'operator' => 'contains', 'value' => "d'água"],
        ], 100);
        self::assertSame($text, $data['rows'][0][0]['value']);
        self::assertSame(4097, $data['rows'][0][0]['bytes']);
        self::assertSame(['truncated' => true, 'binary' => true, 'bytes' => 12, 'value' => null], $data['rows'][0][1]);
        self::assertSame(['', null], $data['rows'][1]);
    }

    public function test_limita_linhas_largas_por_celulas_e_por_bytes_sem_perder_continuacao(): void
    {
        foreach ([[50, null, 400], [10, '4096:'.str_repeat('a', 4096), 49]] as [$width, $cell, $expected]) {
            $data = $this->repeated($width, $cell);
            self::assertTrue($data['limited']);
            self::assertCount($expected, $data['rows']);
            self::assertNotNull($data['nextCursor']);
            self::assertLessThan(MySqlReader::MAX_BYTES, strlen(json_encode($data, JSON_THROW_ON_ERROR)));
        }
    }

    public function test_linha_maior_que_o_orcamento_informa_limite_em_vez_de_produzir_ciclo_de_paginas_vazias(): void
    {
        try {
            $this->repeated(600, '4096:'.str_repeat('a', 4096));
            self::fail('Uma linha maior que o limite deve ser recusada.');
        } catch (HttpException $error) {
            self::assertSame(413, $error->getStatusCode());
        }
    }

    public function test_cursor_vinculado_ao_perfil_e_desempate_pela_chave_primaria(): void
    {
        $table = [
            'columns' => [
                ['name' => 'id', 'type' => 'int', 'binary' => false, 'nullable' => false],
                ['name' => 'nome', 'type' => 'varchar(60)', 'binary' => false, 'nullable' => true],
            ],
            'indexes' => [['unique' => true, 'simple' => true, 'columns' => ['id']]],
        ];
        $options = ['_profile' => 'dev/1', 'sort' => 'nome'];
        $first = new PageOrder($table, $options);
        self::assertTrue($first->stable);
        self::assertSame(' ORDER BY `nome` ASC, `id` ASC LIMIT 3 OFFSET 0', $first->window(2));
        $cursor = $first->next([['20', 'Nome privado']]);
        self::assertStringNotContainsString('Nome privado', $cursor);
        $second = new PageOrder($table, $options + ['cursor' => $cursor]);
        $params = [];
        self::assertSame('(`nome` > ? OR `nome` <=> ? AND `id` > ?)', $second->continuation($params));
        self::assertSame(['Nome privado', 'Nome privado', '20'], $params);

        $this->expectException(ValidationException::class);
        new PageOrder($table, ['cursor' => $cursor, '_profile' => 'hom/1', 'sort' => 'nome']);
    }

    public function test_deslocamento_limitado_para_indices_nulos_incompletos_ou_nao_comparaveis(): void
    {
        $table = [
            'columns' => [
                ['name' => 'a', 'type' => 'text', 'nullable' => false, 'binary' => false],
                ['name' => 'b', 'type' => 'int', 'nullable' => true, 'binary' => false],
                ['name' => 'c', 'type' => 'binary(20)', 'nullable' => false, 'binary' => true],
            ],
            'indexes' => [
                ['unique' => true, 'simple' => false, 'columns' => ['a']],
                ['unique' => true, 'simple' => true, 'columns' => ['b']],
                ['unique' => true, 'simple' => true, 'columns' => ['c']],
            ],
        ];
        $order = new PageOrder($table, []);
        self::assertFalse($order->stable);
        $cursor = $order->next(array_fill(0, 9999, []));
        $last = new PageOrder($table, ['cursor' => $cursor]);
        self::assertSame(1, $last->pageSize(100));
        self::assertNull($last->next([['a', null, null]]));
    }

    public function test_ordem_muito_larga_usa_deslocamento_antes_de_produzir_um_cursor_maior_que_o_limite(): void
    {
        $columns = [['name' => 'id', 'type' => 'int', 'binary' => false, 'nullable' => false]];
        $orders = [];
        foreach (range(1, 8) as $number) {
            $columns[] = ['name' => 'c'.$number, 'type' => 'varchar(1024)', 'binary' => false, 'nullable' => false];
            $orders[] = ['sort' => 'c'.$number, 'dir' => 'asc'];
        }
        $table = ['columns' => $columns, 'indexes' => [['unique' => true, 'simple' => true, 'columns' => ['id']]]];
        $page = new PageOrder($table, compact('orders'));
        self::assertFalse($page->stable);
        $cursor = $page->next([['1', ...array_fill(0, 8, str_repeat("\0", 1024))]]);
        self::assertLessThan(65536, strlen($cursor));
        $next = new PageOrder($table, compact('orders', 'cursor'));
        self::assertStringEndsWith('OFFSET 1', $next->window(1));
    }

    private function repeated(int $width, ?string $cell): array
    {
        $columns = [];
        for ($i = 0; $i < $width; $i++) {
            $columns[] = ['name' => 'c'.$i, 'type' => 'text', 'binary' => false];
        }
        $stmt = $this->createMock(PDOStatement::class);
        $stmt->method('fetch')->willReturn(array_fill(0, $width, $cell));
        $stmt->expects($this->once())->method('closeCursor');
        $db = $this->createMock(PDO::class);
        $db->expects($this->once())->method('prepare')->willReturn($stmt);

        return (new DataPage($db))->fetch(['columns' => $columns, 'indexes' => []], ['schema' => 'loja', 'object' => 'pedido'], 500);
    }
}
