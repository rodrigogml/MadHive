<?php

declare(strict_types=1);

namespace Tests\Integration;

use Tests\Feature\AuthenticatedWorkspaceTestCase;

/** Exercita a API completa com perfil no SQLite em memória e leitor MySQL do laboratório descartável. */
final class DatabaseExplorerApiTest extends AuthenticatedWorkspaceTestCase
{
    private function form(): array
    {
        $port = getenv('MYSQL_EXPLORER_TEST_PORT');
        $user = getenv('MYSQL_EXPLORER_TEST_USER');
        $password = getenv('MYSQL_EXPLORER_TEST_PASSWORD');
        if (! $port || ! $user || ! $password) {
            $this->markTestSkipped('Informe o servidor de laboratório e a conta de leitura.');
        }
        self::assertTrue(ctype_digit($port) && (int) $port >= 1 && (int) $port <= 65535);
        config(['database_explorer.targets' => ['127.0.0.1:'.$port]]);

        return [
            'host' => '127.0.0.1', 'port' => (int) $port,
            'name' => 'Loja', 'user' => $user, 'password' => $password, 'savePassword' => true,
            'engine' => 'mysql', 'environment' => 'test', 'tls' => false, 'database' => null,
        ];
    }

    public function test_testa_cadastra_conecta_e_le_sem_expor_a_credencial_do_laboratorio(): void
    {
        $form = $this->form();
        $password = $form['password'];
        $this->postJson('/api/databases/test', $form)->assertOk()->assertJsonStructure(['version']);
        $this->postJson('/api/databases/test', ['database' => 'ausente_do_laboratorio'] + $form)->assertUnprocessable();
        $failed = $this->postJson('/api/databases/test', ['password' => $password.'!'] + $form)->assertUnprocessable();
        self::assertFalse(str_contains($failed->getContent(), $password));
        $created = $this->postJson('/api/databases', ['database' => 'loja'] + $form)->assertCreated();
        self::assertFalse(str_contains($created->getContent(), $password));
        $path = '/api/databases/'.$created->json('profile.id');
        $data = ['revision' => 1];
        $this->postJson("$path/connect", $data)->assertOk();
        $this->postJson("$path/schemas", $data)->assertOk()->assertJsonPath('items.0', 'loja');
        $data['schema'] = 'loja';
        $this->postJson("$path/objects", $data)->assertOk();
        $data['object'] = 'pedidos';
        $this->postJson("$path/structure", $data)->assertOk()->assertJsonMissingPath('rows')->assertJsonPath('type', 'table');
        $rows = $this->postJson("$path/rows", $data + ['limit' => 1])->assertOk()->assertJsonCount(1, 'rows');
        self::assertFalse(str_contains($rows->getContent(), $password));
        $this->postJson("$path/disconnect", ['revision' => 1])->assertNoContent();
        $this->postJson("$path/rows", $data)->assertConflict();
    }

    public function test_retrato_de_vizinhos_com_chave_composta_nao_le_registros(): void
    {
        $form = $this->form();
        config(['database_explorer.store' => ['127.0.0.1:'.$form['port']]]);
        $path = '/api/databases/'.$this->postJson('/api/databases', $form)->assertCreated()->json('profile.id');
        $this->postJson("$path/connect", ['revision' => 1])->assertOk();
        $target = ['schema' => 'loja', 'revision' => 1];
        $this->postJson("$path/diagram", $target + ['objects' => ['entregas']])->assertOk()
            ->assertJsonCount(1, 'items.0.foreignKeys')->assertJsonPath('items.0.foreignKeys.0.columns', ['pedido', 'produto']);
        $view = $this->postJson("$path/snapshot", $target + [
            'scope' => 'neighbors', 'name' => 'Expedição', 'layout' => ['fields' => 'keys'],
            'selection' => [['schema' => 'loja', 'name' => 'entregas'], ['schema' => 'loja', 'name' => 'itens_pedido']],
        ])->assertOk()->assertJsonMissingPath('snapshot.items.0.rows')->assertJsonCount(2, 'snapshot.items');
        $this->postJson("$path/restore", $target + ['id' => $view->json('id')])->assertOk()
            ->assertJsonPath('current.items', $view->json('snapshot.items'))->assertJsonPath('layout.fields', 'keys');
    }

    public function test_recusa_certificado_de_laboratorio_sem_identidade_do_ip(): void
    {
        $form = $this->form();
        $ca = getenv('MYSQL_EXPLORER_MISMATCH_CA');
        if (! $ca) {
            $this->markTestSkipped('Informe a CA do certificado de teste sem identidade para 127.0.0.1.');
        }
        self::assertFileIsReadable($ca);
        config(['database_explorer.ca' => $ca]);
        $failed = $this->postJson('/api/databases/test', ['tls' => true] + $form)->assertUnprocessable();
        self::assertFalse(str_contains($failed->getContent(), $form['password']));
        $failed->assertSee('TLS');
    }

    public function test_porta_indisponivel_nao_deixa_credencial_ativa_nem_expoe_o_erro_do_driver(): void
    {
        $form = $this->form();
        // Reserva a porta apenas neste processo, sem escutar nem acessar outro serviço da máquina.
        $socket = stream_socket_server('tcp://127.0.0.1:0', flags: STREAM_SERVER_BIND);
        self::assertIsResource($socket);
        try {
            $endpoint = stream_socket_get_name($socket, false);
            config(['database_explorer.targets' => [$endpoint]]);
            $input = ['port' => (int) explode(':', $endpoint)[1], 'savePassword' => false] + $form;
            $id = $this->postJson('/api/databases', $input)->assertCreated()->json('profile.id');
            $error = $this->postJson("/api/databases/$id/connect", ['revision' => 1, 'password' => $form['password']]);
            $error->assertStatus(503)->assertDontSee('SQLSTATE');
            self::assertFalse(str_contains($error->getContent(), $form['password']));
            $this->getJson('/api/databases')->assertOk()->assertJsonPath('profiles.0.connected', false);
        } finally {
            fclose($socket);
        }
    }

    public function test_confere_identidade_tls_e_le_catalogo_no_segundo_servidor(): void
    {
        $form = $this->form();
        $ca = getenv('MYSQL_EXPLORER_VERIFIED_CA');
        $port = getenv('MYSQL_EXPLORER_SECOND_PORT');
        if (! $ca || ! $port) {
            $this->markTestSkipped('Informe a segunda instância com certificado para 127.0.0.1 e sua CA.');
        }
        self::assertFileIsReadable($ca);
        self::assertTrue(ctype_digit($port) && (int) $port >= 1 && (int) $port <= 65535);
        config(['database_explorer.ca' => $ca, 'database_explorer.targets' => ['127.0.0.1:'.$port]]);
        $created = $this->postJson('/api/databases', ['port' => (int) $port, 'tls' => true] + $form)->assertCreated();
        $path = '/api/databases/'.$created->json('profile.id');
        $this->postJson("$path/connect", ['revision' => 1])->assertOk();
        $this->postJson("$path/schemas", ['revision' => 1])->assertOk()->assertJsonPath('items.0', 'loja');
    }

    public function test_dois_servidores_com_objetos_homonimos_e_credenciais_independentes(): void
    {
        $local = $this->form();
        $port = getenv('MYSQL_EXPLORER_SECOND_PORT');
        if (! $port) {
            $this->markTestSkipped('Informe a segunda instância descartável com o pedido homologado.');
        }
        self::assertTrue(ctype_digit($port) && (int) $port >= 1 && (int) $port <= 65535);
        self::assertNotSame($local['port'], (int) $port);
        config(['database_explorer.targets' => ['127.0.0.1:'.$local['port'], '127.0.0.1:'.$port]]);
        $stage = ['name' => 'Homologação', 'port' => (int) $port, 'environment' => 'staging', 'savePassword' => false] + $local;
        $first = '/api/databases/'.$this->postJson('/api/databases', $local)->assertCreated()->json('profile.id');
        $second = '/api/databases/'.$this->postJson('/api/databases', $stage)->assertCreated()->json('profile.id');
        $this->assertDatabaseCount('database_profiles', 2);
        $this->assertDatabaseCount('database_profile_credentials', 1);
        foreach ([$first, $second] as $path) {
            $this->postJson("$path/link", ['revision' => 1, 'projectId' => 'madhive'])
                ->assertOk()->assertJsonPath('profile.projectIds', ['madhive']);
        }
        $this->postJson("$first/connect", ['revision' => 1])->assertOk();
        $this->postJson("$second/connect", ['revision' => 1, 'password' => $stage['password']])->assertOk();
        $data = [
            'revision' => 1, 'projectId' => 'madhive', 'schema' => 'loja', 'object' => 'pedidos',
            'filter' => ['column' => 'id', 'operator' => 'eq', 'value' => '1048'],
        ];
        $this->postJson("$first/rows", $data)->assertOk()->assertJsonPath('rows.0.2', 'Pago');
        $this->postJson("$second/rows", $data)->assertOk()->assertJsonPath('rows.0.2', 'Homologado');
        $this->postJson("$first/disconnect", ['revision' => 1])->assertNoContent();
        $this->postJson("$first/rows", $data)->assertConflict();
        $this->postJson("$second/rows", $data)->assertOk()->assertJsonPath('rows.0.2', 'Homologado');
        $this->post('/logout');
        $this->postJson("$second/rows", $data)->assertUnauthorized();
    }
}
