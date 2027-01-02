<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Codex\Service\CodexAuthClient;
use App\Codex\Service\CodexDiagnostics;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\MockObject\MockObject;

final class CodexUsageTest extends AuthenticatedWorkspaceTestCase
{
    private const URL = '/api/codex/usage';

    private const REDEEM = self::URL.'/redeem';

    private const EXE = 'C:/Codex/codex.exe';

    private CodexAuthClient&MockObject $client;

    private array $snapshot;

    private string $installation;

    private string $version = '1.0.0';

    protected function setUp(): void
    {
        parent::setUp();
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn(self::EXE);
        $probe->method('inspect')->willReturn(['version' => $this->version, 'authenticated' => true, 'models' => []]);
        $probe->method('version')->willReturnCallback(fn () => $this->version);
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->client = $this->createMock(CodexAuthClient::class);
        $this->app->instance(CodexAuthClient::class, $this->client);
        $this->installation = $this->getJson('/api/codex')->assertOk()->json('installationId');
        $this->snapshot = [
            'account' => ['account' => ['type' => 'chatgpt', 'email' => 'codex@example.test']],
            'limits' => [
                'accountId' => 'conta-interna', 'ordinaryUsageAllowed' => false,
                'rateLimits' => [
                    'limitId' => 'codex', 'planType' => 'pro',
                    'primary' => ['usedPercent' => 100, 'windowDurationMins' => 300, 'resetsAt' => time() + 3000],
                ],
                'rateLimitResetCredits' => [
                    'availableCount' => 1,
                    'credits' => [[
                        'id' => 'cupom-privado', 'title' => 'Renovação extra', 'resetType' => 'codexRateLimits',
                        'status' => 'available', 'grantedAt' => time() - 120, 'expiresAt' => time() + 600,
                    ]],
                ],
            ],
        ];
        $this->client->method('usage')->willReturnCallback(fn () => $this->snapshot);
    }

    private function read()
    {
        return $this->getJson(self::URL, ['X-Codex-Installation' => $this->installation]);
    }

    private function confirmation(): array
    {
        $selection = $this->read()->assertOk()->assertJsonPath('status', 'available')
            ->assertJsonPath('buckets.0.windows.0.used_percent', 100)
            ->assertJsonPath('reset_credits.0.title', 'Renovação extra')
            ->assertDontSee('cupom-privado')->assertDontSee('conta-interna')->assertDontSee('codex@example.test')
            ->assertJsonMissingPath('reset_credits.0.eligible')->json('reset_credits.0.selection');
        self::assertTrue(Str::isUuid($selection));

        return ['installationId' => $this->installation, 'selection' => $selection];
    }

    #[TestWith(['reset', 200])]
    #[TestWith(['alreadyRedeemed', 200])]
    #[TestWith(['nothingToReset', 409])]
    #[TestWith(['noCredit', 409])]
    #[TestWith([null, 502])]
    public function test_resgate_e_explicito_e_a_confirmacao_nao_pode_ser_repetida(?string $outcome, int $code): void
    {
        $this->client->expects(self::once())->method('redeem')->with(self::EXE, 'cupom-privado')->willReturn($outcome);
        $confirmation = $this->confirmation();
        $this->postJson(self::REDEEM, $confirmation)->assertStatus($code)->assertDontSee('cupom-privado');
        $this->postJson(self::REDEEM, $confirmation)->assertConflict();
    }

    #[TestWith(['account.account.email', 'outra@example.test'])]
    #[TestWith(['account.account.type', 'apiKey'])]
    #[TestWith(['limits.accountId', 'outra-conta'])]
    #[TestWith(['limits.ordinaryUsageAllowed', true])]
    #[TestWith(['limits.rateLimits.primary.usedPercent', 7])]
    #[TestWith(['limits.rateLimitResetCredits.credits.0.id', 'outro-cupom'])]
    #[TestWith(['limits', null])]
    public function test_reconfere_a_conta_a_janela_e_o_cupom(string $field, mixed $value): void
    {
        $this->client->expects(self::never())->method('redeem');
        $confirmation = $this->confirmation();
        data_set($this->snapshot, $field, $value);
        $this->postJson(self::REDEEM, $confirmation)->assertConflict();
    }

    public function test_verifica_instalacao_prazo_permissoes_e_operacao_concorrente(): void
    {
        $this->client->expects(self::never())->method('redeem');
        $this->postJson(self::REDEEM, [])->assertUnprocessable();
        $confirmation = $this->confirmation();
        $this->postJson(self::REDEEM, $confirmation, ['Origin' => 'https://outro.invalid'])->assertForbidden();
        $this->version = '1.2.0';
        $this->read()->assertConflict();
        $this->postJson(self::REDEEM, $confirmation)->assertConflict();
        $this->version = '1.0.0';
        Cache::lock('codex.preferences', 30)->get(function () use ($confirmation) {
            $this->postJson(self::REDEEM, $confirmation)->assertConflict();
        });
        $this->travel(11)->minutes();
        $this->postJson(self::REDEEM, $confirmation)->assertConflict();
        $this->travelBack();
        $other = $this->confirmation();
        $this->actingAs(User::create(['name' => 'Outra pessoa', 'email' => 'outra@example.test', 'password' => Str::random()]));
        $this->postJson(self::REDEEM, $other)->assertConflict();
    }

    public function test_ausencia_de_identidade_permite_leitura_sem_resgate(): void
    {
        $this->client->expects(self::never())->method('redeem');
        unset($this->snapshot['account']['account']['email'], $this->snapshot['limits']['accountId']);
        $this->read()->assertOk()->assertJsonPath('reset_credits.0.selection', null);
        $this->snapshot['limits']['ordinaryUsageAllowed'] = true;
        $this->read()->assertOk()->assertJsonPath('reset_credits.0.selection', null);
    }

    #[TestWith([[], 'unavailable'])]
    #[TestWith([['account' => ['account' => null]], 'signed_out'])]
    #[TestWith([['account' => ['account' => ['type' => 'apiKey']]], 'unsupported'])]
    #[TestWith([['account' => ['account' => ['type' => 'chatgpt']]], 'unavailable'])]
    public function test_consulta_sem_dados_nao_inventa_consumo(array $snapshot, string $status): void
    {
        $this->client->expects(self::never())->method('redeem');
        $this->snapshot = $snapshot;
        $this->read()->assertOk()->assertExactJson(['status' => $status]);
    }
}
