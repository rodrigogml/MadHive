<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\DatabaseExplorer\Entity\DatabaseProfile;
use App\DatabaseExplorer\Service\DatabaseConnection;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

/** A IDE pode guardar apenas o que o servidor leu como metadados sob o perfil autorizado. */
final class DatabaseMetadataTest extends AuthenticatedWorkspaceTestCase
{
    private const PROFILE = [
        'name' => 'Local', 'host' => 'localhost', 'port' => 3306, 'engine' => 'mysql',
        'environment' => 'test', 'user' => 'leitor', 'tls' => false, 'savePassword' => false,
    ];

    private const TARGET = ['revision' => 1, 'schema' => 'loja'];

    private const TABLE = ['schema' => 'loja', 'name' => 'pedidos'];

    private const FAVORITE = self::TARGET + ['object' => 'pedidos', 'type' => 'table', 'enabled' => true];

    private const SAVE = self::TARGET + [
        'name' => 'Mapa', 'scope' => 'neighbors', 'selection' => [self::TABLE],
        'layout' => ['positions' => [self::TABLE + ['x' => 201.5, 'y' => 400, 'pinned' => true]], 'fields' => 'keys', 'zoom' => 1.25],
    ];

    private string $path;

    private array $columns = [['name' => 'codigo']];

    private bool $visible = true;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database_explorer.targets' => ['127.0.0.1:3306', '127.0.0.1:3307'],
            'database_explorer.store' => ['127.0.0.1:3306'],
            'database_explorer.export' => ['127.0.0.1:3306'],
        ]);

        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->andReturn('9.7.2');
            $mock->shouldReceive('read')->andReturnUsing(function (DatabaseProfile $target, string $password, string $action, array $input) {
                self::assertSame('diagram', $action);
                self::assertSame(['pedidos'], $input['objects']);
                self::assertSame('loja', $input['schema']);

                return [
                    'items' => $this->visible ? [self::TABLE + ['columns' => $this->columns, 'type' => 'table']] : [],
                    'warnings' => [], 'version' => '9.7.2', 'nextOffset' => null,
                ];
            });
        });
        $this->path = '/api/databases/'.$this->postJson('/api/databases', self::PROFILE)->assertCreated()->json('profile.id');
        $this->postJson("$this->path/connect", self::TARGET + ['password' => 'apenas-na-sessao'])->assertOk();
    }

    public function test_retrato_rele_catalogo_e_reabre_com_nova_coluna_sem_perder_disposicao(): void
    {
        $saved = $this->postJson("$this->path/snapshot", self::SAVE + ['items' => [['rows' => ['nao guardar']]]])
            ->assertOk()->assertJsonPath('snapshot.items.0.columns.0.name', 'codigo')
            ->assertJsonPath('snapshot.origin.host', '127.0.0.1')->assertJsonMissingPath('snapshot.origin.user')
            ->assertDontSee('nao guardar')->assertDontSee('apenas-na-sessao');
        $id = $saved->json('id');
        self::assertStringNotContainsString('codigo', DB::table('database_diagrams')->value('observation'));
        $this->postJson("$this->path/views", self::TARGET)->assertOk()->assertJsonPath('views.0.id', $id)
            ->assertJsonMissingPath('views.0.observation');
        $this->columns[] = ['name' => 'moeda'];
        $key = self::TARGET + ['id' => $id];
        $this->postJson("$this->path/restore", $key)->assertOk()->assertJsonPath('layout', self::SAVE['layout'])
            ->assertJsonCount(1, 'snapshot.items.0.columns')->assertJsonPath('current.items.0.columns.1.name', 'moeda');
        $this->visible = false;
        $this->postJson("$this->path/restore", $key)->assertOk()->assertJsonCount(0, 'snapshot.items')
            ->assertJsonCount(1, 'current.warnings')->assertDontSee('codigo');
        $this->postJson("$this->path/export", self::SAVE)->assertUnprocessable();
        $this->postJson("$this->path/forget", $key)->assertOk();
        $this->postJson("$this->path/restore", $key)->assertNotFound();
    }

    public function test_leitura_retencao_e_exportacao_tem_autorizacoes_independentes(): void
    {
        config(['database_explorer.store' => []]);
        $this->getJson('/api/databases')->assertJsonPath('profiles.0.metadata.store', false);
        $this->postJson("$this->path/diagram", self::TARGET + ['objects' => ['pedidos']])->assertOk();
        $this->postJson("$this->path/export", self::SAVE)->assertOk()->assertJsonPath('items.0.name', 'pedidos');
        foreach (['favorite', 'snapshot', 'restore', 'views', 'forget'] as $action) {
            $this->postJson("$this->path/$action", self::SAVE)->assertForbidden();
        }
        config(['database_explorer.store' => ['127.0.0.1:3306'], 'database_explorer.export' => []]);
        $this->postJson("$this->path/export", self::SAVE)->assertForbidden();
        $this->postJson("$this->path/snapshot", self::SAVE)->assertOk();
        $this->postJson("$this->path/views", self::TARGET + ['projectId' => 'outro'])->assertForbidden();
        $this->postJson("$this->path/disconnect", self::TARGET)->assertNoContent();
        $this->postJson("$this->path/views", self::TARGET)->assertConflict();
        $this->actingAs(User::create(['name' => 'Outra', 'email' => 'outra@example.test', 'password' => 'temporaria']));
        $this->postJson("$this->path/views", self::TARGET)->assertNotFound();
    }

    public function test_favoritos_nao_duplicam_e_mudanca_de_destino_limpa_metadados(): void
    {
        $this->postJson("$this->path/favorite", self::FAVORITE)->assertJsonPath('favorites.0.object', 'pedidos');
        $this->postJson("$this->path/favorite", self::FAVORITE)->assertJsonCount(1, 'favorites');
        $this->postJson("$this->path/favorite", ['enabled' => false] + self::FAVORITE)->assertJsonCount(0, 'favorites');
        $this->postJson("$this->path/favorite", self::FAVORITE)->assertOk();
        $this->getJson('/api/databases')->assertJsonPath('profiles.0.favorites.0.object', 'pedidos');
        $this->postJson("$this->path/snapshot", self::SAVE)->assertOk();
        $change = ['revision' => 1, 'port' => 3307] + self::PROFILE;
        $this->putJson($this->path, $change)->assertUnprocessable()->assertJsonValidationErrors('resetMetadata');
        $this->assertDatabaseCount('database_diagrams', 1);
        $this->putJson($this->path, $change + ['resetMetadata' => true])->assertOk();
        $this->assertDatabaseCount('database_diagrams', 0);
        self::assertNull(DB::table('database_profiles')->value('favorites'));
    }

    public function test_rejeita_posicoes_e_campos_indevidos_antes_da_leitura(): void
    {
        foreach ([
            ['selection' => null], ['selection' => []], ['selection' => [self::TABLE, self::TABLE]],
            ['selection' => [self::TABLE + ['rows' => []]]],
            ['layout' => ['fields' => 'unexpected']], ['layout' => ['zoom' => 5]],
            ['layout' => ['positions' => [['name' => 'outra'] + self::SAVE['layout']['positions'][0]]]],
            ['name' => "a\nb"], ['sql' => 'SELECT 1'],
        ] as $invalid) {
            $this->postJson("$this->path/snapshot", $invalid + self::SAVE)->assertUnprocessable();
        }
        $this->assertDatabaseCount('database_diagrams', 0);
    }
}
