<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexAuthClient;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

final class CodexAuthClientTest extends TestCase
{
    /** O processo de teste usa apenas stdin e stdout. Nenhum teste abre o perfil ou a sessão do Codex. */
    private function client(): CodexAuthClient
    {
        return new class extends CodexAuthClient
        {
            protected function process(string $executable, InputStream $input): Process
            {
                $mock = <<<'PHP'
                    $scenario = $argv[1];
                    $read = static function () {
                        $raw = fgets(STDIN) ?: 'null';
                        $request = json_decode($raw, true);
                        if (($request['method'] ?? null) === 'account/rateLimits/read'
                            && !is_object(json_decode($raw)->params ?? null)) exit(6);
                        return $request;
                    };
                    $send = static function ($event) {
                        $line = json_encode($event, JSON_THROW_ON_ERROR)."\n";
                        echo substr($line, 0, 3);
                        fflush(STDOUT);
                        usleep(20000);
                        echo substr($line, 3);
                        fflush(STDOUT);
                    };
                    $init = $read();
                    if (($init['method'] ?? null) !== 'initialize') exit(1);
                    if ($scenario === 'bad-json') { echo "not JSON\n"; fflush(STDOUT); sleep(1); exit(0); }
                    if ($scenario === 'duplicate') $send(['id' => 'redeem', 'result' => ['outcome' => 'noCredit']]);
                    $send(['id' => $init['id'], 'result' => []]);
                    if (($read()['method'] ?? null) !== 'initialized') exit(2);
                    if ($scenario === 'duplicate') $send(['id' => $init['id'], 'error' => ['code' => -32600]]);
                    while ($req = $read()) {
                        switch ($req['method']) {
                            case 'account/read':
                                if (($req['params']['refreshToken'] ?? true) !== false) exit(3);
                                $send(['id' => $req['id'], 'result' => ['account' => ['type' => 'chatgpt', 'email' => 'cli@example.test']]]);
                                break;
                            case 'model/list':
                                $send(['id' => $req['id'], 'result' => ['data' => [['id' => 'test']]]]);
                                break;
                            case 'account/rateLimits/read':
                                if ($req['params'] !== []) exit(7);
                                if ($scenario === 'unsupported') {
                                    $send(['id' => $req['id'], 'error' => ['code' => -32601, 'message' => 'privado']]);
                                } else {
                                    $send(['id' => $req['id'], 'result' => ['ordinaryUsageAllowed' => true,
                                        'rateLimits' => ['primary' => ['usedPercent' => 31, 'windowDurationMins' => 300]]]]);
                                }
                                break;
                            case 'account/rateLimitResetCredit/consume':
                                $p = $req['params'] ?? [];
                                if (($p['creditId'] ?? null) !== 'cupom A/1' || count($p) !== 2
                                    || !preg_match('/^[a-f0-9]{8}-[a-f0-9]{4}-4[a-f0-9]{3}-[89ab][a-f0-9]{3}-[a-f0-9]{12}$/D', $p['idempotencyKey'] ?? '')) exit(8);
                                $reply = match ($scenario) {
                                    'failed' => ['error' => ['message' => 'privado']],
                                    'malformed' => ['result' => ['outcome' => ['reset']]],
                                    'duplicate' => ['result' => ['outcome' => 'reset']],
                                    default => ['result' => ['outcome' => $scenario]],
                                };
                                $send(['id' => $req['id']] + $reply);
                                break;
                            case 'account/logout':
                                if (isset($req['params'])) exit(4);
                                $send(['id' => $req['id'], 'result' => []]);
                                break;
                            case 'account/login/start':
                                if (($req['params']['type'] ?? '') !== 'chatgptDeviceCode') exit(5);
                                $challenge = ['type' => 'chatgptDeviceCode', 'loginId' => 'test', 'userCode' => 'ABCD-1234',
                                    'verificationUrl' => 'https://auth.openai.com/codex/device'];
                                if ($scenario === 'bad-host') $challenge['verificationUrl'] = 'https://auth.openai.com.example.test/codex/device';
                                if ($scenario === 'bad-url') $challenge['verificationUrl'] .= '?token=secret';
                                if ($scenario === 'bad-code') $challenge['userCode'] = "<script>";
                                if ($scenario === 'bad-id') unset($challenge['loginId']);
                                $send(['id' => $req['id'], 'result' => $challenge]);
                                $send(['method' => 'account/login/completed', 'params' => ['loginId' => 'other', 'success' => false]]);
                                $send(['method' => 'account/login/completed', 'params' => ['loginId' => 'test', 'success' => true]]);
                                break;
                        }
                    }
                    PHP;

                return new Process([PHP_BINARY, '-r', $mock, $executable], input: $input);
            }
        };
    }

    public function test_leitura_recebe_conta_e_catalogo_e_saida_nao_envia_parametros(): void
    {
        $client = $this->client();
        self::assertSame([
            'account' => ['account' => ['type' => 'chatgpt', 'email' => 'cli@example.test']],
            'models' => ['data' => [['id' => 'test']]],
        ], $client->inspect('valid'));
        self::assertTrue($client->logout('valid'));
        self::assertSame([], $client->inspect('bad-json'));
    }

    public function test_consulta_de_franquia_preserva_apenas_as_leituras_confirmadas(): void
    {
        $client = $this->client();
        $account = ['account' => ['account' => ['type' => 'chatgpt', 'email' => 'cli@example.test']]];
        self::assertSame($account + ['limits' => [
            'ordinaryUsageAllowed' => true,
            'rateLimits' => ['primary' => ['usedPercent' => 31, 'windowDurationMins' => 300]],
        ]], $client->usage('valid'));
        self::assertSame($account, $client->usage('unsupported'));
        self::assertSame([], $client->usage('bad-json'));
    }

    #[TestWith(['reset', 'reset'])]
    #[TestWith(['alreadyRedeemed', 'alreadyRedeemed'])]
    #[TestWith(['nothingToReset', 'nothingToReset'])]
    #[TestWith(['noCredit', 'noCredit'])]
    #[TestWith(['duplicate', 'reset'])]
    #[TestWith(['unknown', null])]
    #[TestWith(['failed', null])]
    #[TestWith(['malformed', null])]
    public function test_resgate_usa_chave_de_idempotencia_e_retorna_apenas_o_resultado_conhecido(string $scenario, ?string $outcome): void
    {
        self::assertSame($outcome, $this->client()->redeem($scenario, 'cupom A/1'));
    }

    public function test_resgate_descarta_identificadores_invalidos_antes_de_iniciar_o_processo(): void
    {
        $client = $this->getMockBuilder(CodexAuthClient::class)->onlyMethods(['process'])->getMock();
        $client->expects(self::never())->method('process');
        foreach (['', '  ', "inválido\n", "\xff", str_repeat('a', 513)] as $creditId) {
            self::assertNull($client->redeem('test', $creditId));
        }
    }

    #[TestWith(['valid'])]
    #[TestWith(['bad-host'])]
    #[TestWith(['bad-url'])]
    #[TestWith(['bad-code'])]
    #[TestWith(['bad-id'])]
    #[TestWith(['cancel'])]
    public function test_publica_apenas_desafio_valido_e_correlaciona_a_confirmacao(string $scenario): void
    {
        $announced = [];
        $result = $this->client()->login($scenario, static function ($url, $code) use (&$announced) {
            $announced = [$url, $code];
        }, static function () use (&$announced, $scenario) {
            return $scenario === 'cancel' && (bool) $announced;
        });

        self::assertSame($scenario === 'valid', $result);
        self::assertSame(in_array($scenario, ['valid', 'cancel'], true)
            ? ['https://auth.openai.com/codex/device', 'ABCD-1234'] : [], $announced);
    }
}
