<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\DatabaseExplorer\Entity\DatabaseProfile;
use App\DatabaseExplorer\Service\DatabaseConnection;
use App\DatabaseExplorer\Service\DatabaseSessions;
use App\Project\Entity\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\TestWith;

/** Os perfis vivem no SQLite em memória. Toda tentativa de acesso externo é simulada ou impedida pela política. */
final class DatabaseExplorerTest extends WorkspaceTestCase
{
    private const ROOT = '/api/databases';

    private const FORM = [
        'name' => 'Loja local',
        'engine' => 'mysql',
        'environment' => 'development',
        'host' => 'localhost',
        'port' => 3306,
        'user' => 'leitor',
        'database' => 'loja',
        'tls' => false,
        'savePassword' => false,
    ];

    private const REV = ['revision' => 1];

    private User $account;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'database_explorer.targets' => ['127.0.0.1:3306', '127.0.0.1:3307', '10.20.30.40:3306'],
            'database_explorer.ca' => null,
        ]);
        $this->account = $this->signIn();
    }

    private function signIn(): User
    {
        $user = User::create(['name' => 'Teste', 'email' => Str::uuid().'@example.test', 'password' => Str::random()]);
        $this->actingAs($user);

        return $user;
    }

    private function createProfile(array $overrides = []): string
    {
        $profile = $this->postJson(self::ROOT, $overrides + self::FORM)
            ->assertCreated()->assertJsonPath('profile.revision', 1)->assertJsonPath('profile.connected', false)
            ->assertJsonPath('profile.projectIds', [])->assertJsonMissingPath('profile.password')
            ->assertJsonMissingPath('profile.secret')->json('profile');

        return self::ROOT.'/'.$profile['id'];
    }

    public function test_multiplas_conexoes_da_mesma_conta_preservam_ambiente_e_sessao_por_perfil(): void
    {
        $local = $this->createProfile();
        $stage = $this->createProfile([
            'name' => 'Homologação', 'environment' => 'staging', 'host' => '10.20.30.40', 'tls' => true,
            'password' => ' senha com espaços ', 'savePassword' => true,
        ]);
        $this->assertDatabaseCount('database_profile_credentials', 1);
        self::assertStringNotContainsString('senha com espaços', DB::table('database_profile_credentials')->value('secret'));

        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->twice()->andReturnUsing(function (DatabaseProfile $profile, string $password) {
                self::assertSame($profile->tls ? ' senha com espaços ' : 'temporária', $password);

                return '9.7.2';
            });
            $mock->shouldReceive('read')->times(3)->andReturnUsing(function (DatabaseProfile $profile, string $password, string $action, array $input) {
                self::assertSame($profile->tls ? ' senha com espaços ' : 'temporária', $password);
                self::assertStringStartsWith($profile->id.'/1/', $input['_profile']);

                return ['items' => [$profile->host]];
            });
        });
        $this->postJson("$local/schemas", self::REV)->assertConflict();
        $this->postJson("$local/connect", ['password' => 'temporária'] + self::REV)->assertExactJson(['version' => '9.7.2']);
        $this->postJson("$stage/connect", self::REV)->assertOk();
        self::assertStringNotContainsString('temporária', serialize(session()->all()));
        $list = $this->getJson(self::ROOT)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonCount(2, 'profiles')->assertJsonPath('profiles.0.connected', true)
            ->assertJsonPath('profiles.1.connected', true)->assertJsonPath('profiles.0.hasPassword', true);
        self::assertStringNotContainsString('senha', $list->getContent());

        $this->postJson("$local/schemas", self::REV)->assertJsonPath('items.0', '127.0.0.1');
        $this->postJson("$stage/schemas", self::REV)->assertJsonPath('items.0', '10.20.30.40');
        $this->postJson("$local/disconnect", self::REV)->assertNoContent();
        $this->postJson("$local/schemas", self::REV)->assertConflict();
        $this->postJson("$stage/schemas", self::REV)->assertOk();
        $this->post('/logout');
        $this->actingAs($this->account);
        $this->postJson("$stage/schemas", self::REV)->assertConflict();
        $this->deleteJson($stage, self::REV)->assertNoContent();
        $this->assertDatabaseCount('database_profile_credentials', 0);
        $this->assertDatabaseCount('database_profiles', 1);
    }

    public function test_perfil_nao_e_compartilhado_com_outra_conta_nem_com_outro_usuario_do_projeto(): void
    {
        $path = $this->createProfile(['password' => 'privada', 'savePassword' => true]);
        $link = self::REV + ['projectId' => 'madhive'];
        $this->postJson("$path/link", $link)->assertOk()->assertJsonPath('profile.projectIds', ['madhive']);
        $this->postJson("$path/link", $link)->assertOk()->assertJsonPath('profile.projectIds', ['madhive']);
        $this->signIn();
        $this->getJson(self::ROOT)->assertExactJson(['profiles' => []]);
        foreach (['connect', 'disconnect', 'link', 'unlink', 'schemas', 'objects', 'structure', 'rows'] as $action) {
            $this->postJson("$path/$action", $link)->assertNotFound();
        }
        $this->postJson(self::ROOT.'/test', ['id' => basename($path)] + self::REV + self::FORM)->assertNotFound();
        $this->putJson($path, self::REV + self::FORM)->assertNotFound();
        $this->deleteJson($path, self::REV)->assertNotFound();

        $this->actingAs($this->account);
        $this->postJson("$path/link", ['projectId' => 'inexistente'] + self::REV)->assertNotFound();
        $this->postJson("$path/unlink", $link)->assertOk()->assertJsonPath('profile.projectIds', []);
        $this->postJson("$path/schemas", $link)->assertForbidden();
        $this->postJson("$path/connect", $link)->assertForbidden();
        $this->postJson("$path/link", $link)->assertOk();
        Project::query()->findOrFail('madhive')->delete();
        $this->getJson(self::ROOT)->assertJsonPath('profiles.0.projectIds', []);
        $this->assertDatabaseCount('database_profiles', 1);
    }

    public function test_senha_nao_acompanha_mudanca_de_destino_e_preserva_edicao_sem_troca(): void
    {
        $path = $this->createProfile(['savePassword' => true, 'password' => 'sigilo']);
        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->times(3)->andReturnUsing(function (DatabaseProfile $profile, string $password) {
                self::assertSame($profile->port === 3306 ? 'sigilo' : '', $password);

                return '8.4.2';
            });
        });
        $this->postJson("$path/connect", self::REV)->assertOk();
        $test = ['id' => basename($path), 'savePassword' => true] + self::REV + self::FORM;
        $this->postJson(self::ROOT.'/test', $test)->assertExactJson(['version' => '8.4.2']);
        $this->postJson(self::ROOT.'/test', ['port' => 3307] + $test)->assertOk();
        $this->getJson(self::ROOT)->assertJsonPath('profiles.0.connected', true);

        foreach ([['port' => 3307], ['user' => 'outro'], ['tls' => true]] as $changed) {
            $this->putJson($path, $changed + $test)->assertUnprocessable()->assertJsonValidationErrors('password');
        }
        $this->putJson($path, ['name' => 'Apelido'] + $test)->assertOk()->assertJsonPath('profile.revision', 2)
            ->assertJsonPath('profile.connected', false)->assertJsonPath('profile.hasPassword', true);
        $this->putJson($path, $test)->assertConflict();
        $this->postJson("$path/objects", self::REV)->assertConflict();
        $this->deleteJson($path, self::REV)->assertConflict();
        $this->putJson($path, ['revision' => 2, 'port' => 3307] + self::FORM)
            ->assertOk()->assertJsonPath('profile.revision', 3)->assertJsonPath('profile.hasPassword', false);
        $this->assertDatabaseCount('database_profile_credentials', 0);
    }

    public function test_teste_sem_retencao_usa_somente_a_senha_digitada(): void
    {
        $path = $this->createProfile(['savePassword' => true, 'password' => 'anterior']);
        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->once()->withArgs(fn ($profile, $password) => $password === '')->andReturn('9.7.2');
            $mock->shouldReceive('probe')->once()->withArgs(fn ($profile, $password) => $password === 'temporária')->andReturn('9.7.2');
        });
        $form = ['id' => basename($path)] + self::REV + self::FORM;
        $this->postJson(self::ROOT.'/test', $form)->assertOk();
        $this->postJson(self::ROOT.'/test', ['password' => 'temporária'] + $form)->assertOk();
        $this->getJson(self::ROOT)->assertJsonPath('profiles.0.hasPassword', true)->assertJsonPath('profiles.0.connected', false);
    }

    public function test_leitura_exige_revisao_escopo_sessao_e_descarta_resultados_revogados(): void
    {
        $path = $this->createProfile();
        $context = self::REV + ['projectId' => 'madhive'];
        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->once()->andReturn('9.7.2');
            $mock->shouldReceive('read')->twice()->andReturnUsing(function (DatabaseProfile $profile, string $password, string $action, array $input) {
                self::assertSame('rows', $action);
                self::assertSame($profile->id.'/1/madhive', $input['_profile']);
                self::assertNotNull($input['filter']['value']);
                if ($input['filter']['value'] === ' x ') {
                    $profile->projects()->detach('madhive');
                }

                return ['rows' => [[$input['filter']['value']]]];
            });
        });
        $this->postJson("$path/link", $context)->assertOk();
        $this->postJson("$path/connect", $context)->assertOk();
        $this->postJson("$path/rows", $context + ['sql' => 'SELECT 1'])->assertUnprocessable();
        $this->postJson("$path/rows", $context + ['filter' => ['value' => ''], '_profile' => 'incorrect'])
            ->assertOk()->assertExactJson(['rows' => [['']]]);
        $this->postJson("$path/rows", $context + ['filter' => ['value' => ' x ']])->assertForbidden();
        $this->postJson("$path/execute", $context)->assertNotFound();
    }

    public function test_resposta_atrasada_nao_reabre_perfil_desconectado_nem_altera_outra_conexao(): void
    {
        $this->freezeTime();
        config(['session.lifetime' => 20]);
        $first = $this->createProfile();
        $second = $this->createProfile(['name' => 'Servidor de testes', 'port' => 3307]);
        $this->mock(DatabaseConnection::class, function (MockInterface $mock) {
            $mock->shouldReceive('probe')->twice()->andReturn('9.7.2');
            $mock->shouldReceive('read')->twice()->andReturnUsing(function (DatabaseProfile $profile) {
                if ($profile->port === 3306) {
                    app(DatabaseSessions::class)->update($profile, null);
                }

                return ['items' => ['loja']];
            });
        });
        $this->postJson("$first/connect", self::REV)->assertOk();
        $this->postJson("$second/connect", self::REV)->assertOk();
        $this->postJson("$first/schemas", self::REV)->assertConflict()->assertJsonMissingPath('items');
        $this->postJson("$first/schemas", self::REV)->assertConflict();
        $this->postJson("$second/schemas", self::REV)->assertOk();
        $this->travel(21)->minutes();
        $this->postJson("$second/schemas", self::REV)->assertConflict();
        $this->getJson(self::ROOT)->assertJsonPath('profiles.0.connected', false)->assertJsonPath('profiles.1.connected', false);
    }

    #[TestWith([['host' => '169.254.169.254']])]
    #[TestWith([['host' => '127.0.0.1;dbname=test']])]
    #[TestWith([['host' => 'db.exemplo.test']])]
    #[TestWith([['port' => 65536]])]
    #[TestWith([['port' => 1]])]
    #[TestWith([['host' => '10.20.30.40', 'tls' => false]])]
    #[TestWith([['user' => 'madhive_app', 'port' => 3307]])]
    #[TestWith([['user' => null]])]
    #[TestWith([['engine' => 'postgresql']])]
    #[TestWith([['sql' => 'SELECT 1']])]
    public function test_destinos_ou_parametros_nao_permitidos_sao_recusados(array $change): void
    {
        $this->postJson(self::ROOT, $change + self::FORM)->assertUnprocessable();
        $this->postJson(self::ROOT.'/test', $change + self::FORM)->assertUnprocessable();
        $this->assertDatabaseCount('database_profiles', 0);
    }

    public function test_politica_revalidada_ao_conectar_e_sem_acesso_anonimo(): void
    {
        $path = $this->createProfile();
        $this->postJson(self::ROOT.'/test', ['tls' => true] + self::FORM)->assertUnprocessable()->assertSee('MADHIVE_DATABASE_CA');
        config(['database_explorer.targets' => []]);
        $this->postJson("$path/connect", self::REV)->assertUnprocessable();
        $this->postJson("$path/connect", [])->assertUnprocessable();
        $this->post('/logout');
        $this->getJson(self::ROOT)->assertUnauthorized();
        $this->postJson(self::ROOT, self::FORM)->assertUnauthorized();
        $this->postJson("$path/connect", self::REV)->assertUnauthorized();
    }
}
