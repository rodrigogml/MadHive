<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Codex\Service\CodexAuthClient;
use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;
use RuntimeException;

final class CodexAuthTest extends AuthenticatedWorkspaceTestCase
{
    private const LOGIN = '/api/codex/login';

    private const LOGOUT = '/api/codex/logout';

    private const EXE = 'C:/Codex/codex.exe';

    private CodexAuthClient&MockObject $client;

    private bool $authenticated = false;

    private array $selection;

    protected function setUp(): void
    {
        parent::setUp();
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn(self::EXE);
        $probe->method('inspect')->willReturnCallback(fn () => [
            'version' => '1.2.0', 'authenticated' => $this->authenticated, 'models' => [],
            'email' => $this->authenticated ? 'codex@example.test' : null,
        ]);
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->client = $this->createMock(CodexAuthClient::class);
        $this->app->instance(CodexAuthClient::class, $this->client);
        $this->selection = ['installationId' => $this->app->make(CodexSettings::class)->status()['installationId']];
    }

    private function begin(): string
    {
        $res = $this->postJson(self::LOGIN, $this->selection)->assertAccepted()->assertJsonPath('state', 'starting');
        $id = $res->json('id');
        self::assertTrue(Str::isUuid($id));

        return self::LOGIN.'/'.$id;
    }

    /** Executa o mesmo payload e a mesma conexão de fila usada pelo worker. */
    private function work(): void
    {
        $job = Queue::connection('codex-auth')->pop('codex-auth');
        self::assertNotNull($job);
        $job->fire();
        self::assertSame(0, DB::table('jobs')->where('queue', 'codex-auth')->count());
    }

    public function test_desafio_fica_com_o_criador_ate_o_worker_confirmar_a_conta(): void
    {
        $uri = $this->begin();
        self::assertSame($uri, $this->begin());
        $this->assertDatabaseCount('jobs', 1);
        $owner = auth()->user();
        $other = User::create(['name' => 'Outra', 'email' => 'outra@example.test', 'password' => Str::random()]);
        $this->actingAs($other)->getJson($uri)->assertNotFound();
        $this->postJson($uri.'/cancel')->assertNotFound();
        $this->postJson(self::LOGIN, $this->selection)->assertConflict();
        $this->actingAs($owner);
        $this->client->expects(self::once())->method('login')->willReturnCallback(
            function (string $executable, Closure $challenge, Closure $interrupt) use ($uri) {
                self::assertSame(self::EXE, $executable);
                self::assertFalse($interrupt());
                $challenge('https://auth.openai.com/codex/device', 'ABCD-1234');
                $data = $this->getJson($uri)->assertOk()->assertJsonPath('state', 'waiting')
                    ->assertJsonPath('url', 'https://auth.openai.com/codex/device')->assertJsonPath('code', 'ABCD-1234');
                self::assertStringContainsString('no-store', $data->headers->get('Cache-Control'));
                self::assertStringNotContainsString('ABCD-1234', serialize(Cache::get('codex.auth.device')));
                self::assertStringNotContainsString('ABCD-1234', DB::table('jobs')->first()->payload);
                $this->postJson(self::LOGIN, $this->selection)->assertAccepted()->assertExactJson($data->json());
                $this->postJson(self::LOGOUT, $this->selection)->assertConflict();
                $this->authenticated = true;

                return true;
            }
        );
        $this->work();
        $this->getJson($uri)->assertOk()->assertJsonPath('state', 'success')->assertJsonMissingPath('code')->assertJsonMissingPath('url');
        $this->getJson('/api/codex')->assertOk()->assertJsonPath('email', 'codex@example.test');
        self::assertArrayNotHasKey('challenge', Cache::get('codex.auth.device'));
        $this->travel(301)->seconds();
        $this->getJson($uri)->assertNotFound();
    }

    #[TestWith(['cancelled'])]
    #[TestWith(['expired'])]
    public function test_desafio_interrompido_descarta_codigo_e_recusa_eventos_tardios(string $state): void
    {
        $uri = $this->begin();
        $this->client->expects(self::once())->method('login')->willReturnCallback(
            function (string $executable, Closure $challenge, Closure $interrupt) use ($uri, $state) {
                $challenge('https://auth.openai.com/codex/device', 'ABCD-1234');
                if ($state === 'cancelled') {
                    $this->postJson($uri.'/cancel')->assertOk()->assertJsonPath('state', $state);
                } else {
                    $this->travel(901)->seconds();
                }
                self::assertTrue($interrupt());
                $challenge('https://auth.openai.com/codex/device', 'outro');
                $this->getJson($uri)->assertJsonPath('state', $state)->assertJsonMissingPath('code');

                return false;
            }
        );
        $this->work();
        $this->getJson($uri)->assertJsonPath('state', $state)->assertJsonMissingPath('url');
        self::assertArrayNotHasKey('challenge', Cache::get('codex.auth.device'));
    }

    public function test_fila_indisponivel_ou_cancelada_nao_inicia_login_atrasado(): void
    {
        $this->client->expects(self::never())->method('login');
        $first = $this->begin();
        $this->travel(61)->seconds();
        $this->getJson($first)->assertJsonPath('state', 'error');
        $this->work();
        $second = $this->begin();
        $this->postJson($second.'/cancel')->assertJsonPath('state', 'cancelled');
        $this->work();
    }

    #[TestWith(['stale'])]
    #[TestWith(['lock'])]
    #[TestWith(['already'])]
    public function test_nao_inicia_login_numa_instalacao_alterada_ocupada_ou_ja_conectada(string $scenario): void
    {
        $this->client->expects(self::never())->method('login');
        $lock = Cache::lock('codex.preferences', 990);
        match ($scenario) {
            'stale' => $this->selection['installationId'] = str_repeat('a', 64),
            'lock' => $lock->get(),
            'already' => $this->authenticated = true,
        };
        $uri = $this->begin();
        $this->work();
        $this->getJson($uri)->assertJsonPath('state', $scenario === 'already' ? 'success' : 'error');
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_login_sem_confirmacao_posterior_ou_falha_do_cli_nao_revela_detalhes(bool $throws): void
    {
        $uri = $this->begin();
        $this->client->expects(self::once())->method('login')->willReturnCallback(static function () use ($throws) {
            if ($throws) {
                throw new RuntimeException('conteúdo privado');
            }

            return true;
        });
        $this->work();
        $this->getJson($uri)->assertJsonPath('state', 'error')->assertDontSee('privado')->assertJsonMissingPath('code');
    }

    public function test_sair_do_codex_preserva_a_sessao_web_e_consulta_novamente_a_conta(): void
    {
        $this->authenticated = true;
        $this->client->expects(self::once())->method('logout')->with(self::EXE)->willReturnCallback(function () {
            $this->authenticated = false;

            return true;
        });
        $state = $this->postJson(self::LOGOUT, $this->selection)->assertOk()
            ->assertJsonPath('authenticated', false)->assertJsonPath('email', null);
        $this->postJson(self::LOGOUT, $this->selection)->assertOk()->assertExactJson($state->json());
        $this->assertAuthenticated();
    }

    public function test_validacao_de_instalacao_e_logout_sem_confirmacao(): void
    {
        foreach ([self::LOGIN, self::LOGOUT] as $uri) {
            $this->postJson($uri, ['installationId' => null])->assertUnprocessable();
            $this->postJson($uri, ['installationId' => 'invalido'])->assertUnprocessable();
        }
        $this->postJson(self::LOGOUT, ['installationId' => str_repeat('a', 64)])->assertConflict();
        $this->authenticated = true;
        $this->client->expects(self::once())->method('logout')->with(self::EXE)->willReturn(true);
        $this->postJson(self::LOGOUT, $this->selection)->assertStatus(502);
        $this->assertAuthenticated();
    }
}
