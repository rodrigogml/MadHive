<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Discovery\Service\BriefingReviewService;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\PreparedCall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class FloraEvidenceContractTest extends TestCase
{
    private const CATALOG = __DIR__.'/../../../specialists';

    private const WORK = 'extract-briefing-evidence';

    private const OPENING = ['statement' => 'Ainda estou pensando.', 'question' => null, 'branches' => [], 'known' => []];

    private const GROUP = [
        'id' => 'humanText', 'clarify' => 'Há textos para pessoas?',
        'cards' => ['language.locales', 'language.rtl'],
    ];

    private const KNOWN = [
        'id' => 'console-linux',
        'facts' => [['branch' => 'humanText', 'applies' => true]],
        'answers' => [['card' => 'language.locales', 'value' => ['pt-BR']], ['card' => 'language.rtl', 'value' => false]],
    ];

    private const CONTEXT = ['id' => 'desktop', 'active' => true, 'evidence' => 'Na janela.', 'facts' => [], 'answers' => []];

    private function request(array $inputs, string $work = self::WORK): ExecutionRequest
    {
        return new ExecutionRequest(workId: $work, specialistId: BriefingReviewService::SPECIALIST,
            workingDirectory: __DIR__, inputs: $inputs, allowedBlockTypes: ['text']);
    }

    private function executor(array $result): SpecialistExecutor
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturnCallback(static function (PreparedCall $call) use ($result) {
            self::assertSame('Flora', $call->specialistName);
            self::assertNull($call->sessionId);
            $response = ['result' => $result, 'summary' => 'Leitura da fala concluída.'];

            return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR));
        });

        return new SpecialistExecutor(self::CATALOG, $backend);
    }

    private static function extracted(array $contexts): array
    {
        return ['status' => 'completed', 'outcome' => 'evidence_extracted', 'outputs' => ['contexts' => $contexts]];
    }

    public function test_fala_sem_evidencia_nao_precisa_de_contexto_ou_pergunta(): void
    {
        $reply = $this->executor(self::extracted([]))->run($this->request(self::OPENING));
        self::assertSame('evidence_extracted', $reply->outcome);
        self::assertSame([], $reply->outputs->contexts);
        self::assertNull($reply->continuation);
    }

    public function test_alteracoes_por_canal_aceitam_negativa_idiomas_e_retirada(): void
    {
        $window = 'A janela exibe mensagens em português do Brasil e espanhol da Argentina, sem RTL.';
        $withdrawal = 'Retire o terminal Linux.';
        $inputs = [
            'statement' => $window.' '.$withdrawal, 'question' => 'O que muda em cada canal?',
            'branches' => [self::GROUP], 'known' => [self::KNOWN],
        ];
        $changes = [
            [
                'id' => 'desktop', 'active' => true, 'evidence' => $window,
                'facts' => [['branch' => 'humanText', 'applies' => true]],
                'answers' => [
                    ['card' => 'language.locales', 'value' => ['pt-BR', 'es-AR']],
                    ['card' => 'language.rtl', 'value' => false],
                ],
            ],
            ['id' => 'console-linux', 'active' => false, 'evidence' => $withdrawal, 'facts' => [], 'answers' => []],
        ];
        $reply = $this->executor(self::extracted($changes))->run($this->request($inputs));
        self::assertSame($changes, json_decode(json_encode($reply->outputs->contexts, JSON_THROW_ON_ERROR), true));
    }

    public function test_reabrir_aplicabilidade_e_retirar_resposta_preservam_null(): void
    {
        $id = str_repeat('a', 48);
        $inputs = [
            'statement' => 'No terminal, vou reavaliar se haverá textos e retiro a definição de RTL.',
            'branches' => [self::GROUP], 'known' => [['id' => $id] + self::KNOWN],
        ] + self::OPENING;
        $changes = [[
            'id' => $id, 'active' => true, 'evidence' => $inputs['statement'],
            'facts' => [['branch' => 'humanText', 'applies' => null]],
            'answers' => [['card' => 'language.rtl', 'value' => null]],
        ]];
        $reply = $this->executor(self::extracted($changes))->run($this->request($inputs));
        self::assertNull($reply->outputs->contexts[0]->facts[0]->applies);
        self::assertNull($reply->outputs->contexts[0]->answers[0]->value);
    }

    public static function invalidInputs(): iterable
    {
        yield 'sem fala' => [['statement' => null]];
        yield 'fala vazia' => [['statement' => ' ']];
        yield 'abertura vazia' => [['opening' => ' ']];
        yield 'foco de canal vazio' => [['focus' => '']];
        yield 'foco fora dos canais' => [['focus' => '/topics/actors']];
        yield 'abertura com a ficha do cliente' => [['opening' => ['notes' => ['reservado']]]];
        yield 'pergunta vazia' => [['question' => ' ']];
        yield 'memória do simulador' => [['memory' => []]];
        yield 'ID inválido' => [['known' => [['id' => 'API_1'] + self::KNOWN]]];
        yield 'contexto longo' => [['known' => [['id' => str_repeat('a', 49)] + self::KNOWN]]];
        yield 'ramo sem esclarecimento' => [['branches' => [['id' => 'humanText', 'cards' => []]]]];
        yield 'resposta já retirada' => [['known' => [['answers' => [['card' => 'language.rtl', 'value' => null]]] + self::KNOWN]]];
    }

    #[DataProvider('invalidInputs')]
    public function test_entrada_invalida_interrompe_antes_do_transporte(array $override): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        $executor = new SpecialistExecutor(self::CATALOG, $backend);
        $this->expectException(InputValidationError::class);
        $executor->run($this->request($override + self::OPENING));
    }

    public static function invalidResults(): iterable
    {
        yield 'outcome de entrevista' => [['status' => 'completed', 'outcome' => 'no_change']];
        yield 'ausência de contexts' => [['status' => 'completed', 'outcome' => 'evidence_extracted', 'outputs' => (object) []]];
        foreach ([
            'contexto inválido' => ['id' => 'desktop--web'],
            'contexto longo' => ['id' => str_repeat('a', 49)],
            'evidência vazia' => ['evidence' => ' '],
            'contexto sem estado' => ['active' => null],
            'valor textual' => ['answers' => [['card' => 'language.rtl', 'value' => 'false']]],
            'lista vazia' => ['answers' => [['card' => 'language.locales', 'value' => []]]],
            'etiqueta inválida' => ['answers' => [['card' => 'language.locales', 'value' => ['pt_BR']]]],
            'aplicabilidade numérica' => ['facts' => [['branch' => 'humanText', 'applies' => 1]]],
            'tentativa de proposta' => ['changes' => []],
        ] as $case => $override) {
            yield $case => [self::extracted([$override + self::CONTEXT])];
        }
    }

    #[DataProvider('invalidResults')]
    public function test_saida_exige_o_contrato_do_trabalho(array $result): void
    {
        $executor = $this->executor($result);
        $this->expectException(OutputValidationError::class);
        $executor->run($this->request(self::OPENING));
    }

    public function test_entrevista_nao_pode_encerrar_com_saida_de_extracao(): void
    {
        $inputs = [
            'request' => 'Rever idiomas.', 'project' => 'Calculadora', 'revision' => str_repeat('a', 64),
            'reference' => null, 'cards' => [], 'templates' => [], 'scope' => 'Primeira entrega.',
        ];
        $executor = $this->executor(self::extracted([]));
        $this->expectException(OutputValidationError::class);
        $executor->run($this->request($inputs, 'discovery-briefing'));
    }
}
