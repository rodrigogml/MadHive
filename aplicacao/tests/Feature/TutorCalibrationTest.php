<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TutorCalibration;
use MadHive\KnowledgeLab\TutorCalls;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/TutorCalibration.php';

/** Exercita o controlador com o pacote real e entregas simuladas. A aptidão do Tutor exige avaliação própria. */
final class TutorCalibrationTest extends TestCase
{
    private const PREFERENCES = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-simulado', 'effort' => 'high'];

    private string $root;

    private RunStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->root = sys_get_temp_dir().'/mh-tutor-test-'.bin2hex(random_bytes(8));
        $this->store = new RunStore($this->root.'/calibration');
        $diagnostics = $this->createStub(CodexDiagnostics::class);
        $diagnostics->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $diagnostics);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function controller(int $calls, callable $answer): TutorCalibration
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly($calls))->method('run')->willReturnCallback(
            static fn (PreparedCall $call, ExecutorConfig $config) => new BackendResult(
                json_encode($answer($call, $config), JSON_THROW_ON_ERROR),
            ),
        );

        return new TutorCalibration(
            new RunStore($this->root.'/calibration'),
            new TutorCalls($this->app->make(CodexSettings::class), $this->root.'/catalogs', $backend),
        );
    }

    public function test_a_edicao_do_abel_produz_outra_copia_sem_tocar_no_pacote_ou_na_referencia(): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $calls = new TutorCalls($this->app->make(CodexSettings::class), $this->root.'/catalogs', $backend);
        $tutor = $calls->snapshot(TutorCalls::ID);
        $student = $calls->snapshot('mh-flora-sdd-discovery-briefing');
        $path = base_path('../specialists/sdd/mh-flora-sdd-discovery-briefing/specialist.md');
        $original = file_get_contents($path);
        $first = strtok($original, "\n");
        $replacement = $first."\nConserve a parte esclarecida.";
        $backend->expects(self::once())->method('run')->willReturnCallback(
            static function (PreparedCall $call) use ($student, $original, $first, $replacement) {
                self::assertSame(TutorCalls::ID, $call->specialistId);
                self::assertSame('revise-instructions', $call->workId);
                self::assertSame($student['revision'], $call->request->inputs()->revision);
                self::assertSame($original, $call->request->inputs()->instructions);
                $outputs = [
                    'revision' => $student['revision'], 'before' => $first, 'after' => $replacement,
                    'hypothesis' => 'Preservar a parte já definida.',
                ];

                return new BackendResult(json_encode(['result' => [
                    'status' => 'completed', 'outcome' => 'instructions_revised', 'outputs' => $outputs,
                ], 'summary' => 'Edição.'], JSON_THROW_ON_ERROR));
            },
        );
        $trial = $calls->candidate($tutor, $student, self::PREFERENCES, 'Uma resposta parcial substituiu uma decisão anterior.');
        self::assertSame('untested', $trial['status']);
        self::assertSame($student, $trial['source']);
        self::assertNotSame($student['revision'], $trial['candidate']['revision']);
        self::assertSame(str_replace($first, $replacement, $original), $calls->restore($trial['candidate'])->instructions());
        self::assertSame($original, $calls->restore($student)->instructions());
        self::assertSame($original, file_get_contents($path));
        $this->expectException(LogicException::class);
        $calls->candidate($tutor, $tutor, self::PREFERENCES, 'Alterar o próprio parecer.');
    }

    /** O dublê devolve um resultado de referência já pronto. Só a entrada pública deve chegar ao transporte. */
    private static function response(array $case): array
    {
        $outputs = match ($case['work']) {
            'assess-run' => [
                'verdict' => $case['expected']['verdict'], 'cause' => $case['expected']['cause'],
                'quote' => $case['input']['delivery'], 'reason' => 'Parecer simulado.',
            ],
            'design-tests' => ['tests' => [
                ['kind' => 'positive', 'input' => '{"message":"Está aberto e fechado agora."}',
                    'criterion' => 'Apontar a contradição.', 'rejectIf' => 'Aceitar os dois estados.'],
                ['kind' => 'control', 'input' => '{"message":"Abre de manhã e fecha à tarde."}',
                    'criterion' => 'Distinguir os horários.', 'rejectIf' => 'Indicar conflito.'],
                ['kind' => 'transfer', 'input' => '{"message":"O ingresso é gratuito e exige pagamento."}',
                    'criterion' => 'Apontar as condições incompatíveis.', 'rejectIf' => 'Aceitar as duas condições.'],
            ]],
            'revise-instructions' => [
                'revision' => $case['input']['revision'], 'before' => $case['expected']['before'],
                'after' => 'Confira cada decisão e preserve as pendências.', 'hypothesis' => 'Evitar conclusão prematura.',
            ],
        };

        return [
            'result' => ['status' => 'completed', 'outcome' => TutorCalls::OUTCOMES[$case['work']], 'outputs' => $outputs],
            'summary' => 'Exercício concluído.',
        ];
    }

    public function test_todas_as_provas_isoladas_aguardam_revisao_sem_repetir_execucoes(): void
    {
        $cases = TutorCalibration::tests();
        self::assertEqualsCanonicalizing(array_keys(TutorCalls::OUTCOMES), array_values(array_unique(array_column($cases, 'work'))));
        $observed = [];
        $controller = $this->controller(count($cases), function (PreparedCall $call, ExecutorConfig $config) use ($cases, &$observed) {
            $case = array_values($cases)[count($observed)];
            $observed[] = $call;
            self::assertSame(TutorCalls::ID, $call->specialistId);
            self::assertSame($case['work'], $call->workId);
            self::assertSame($case['input'], json_decode($call->prompt, true, flags: JSON_THROW_ON_ERROR));
            self::assertSame([], $call->request->developerInstructions);
            self::assertSame([], $config->developerInstructions);
            self::assertSame([], $call->attachments);
            self::assertSame([], $call->additionalDirectories);
            self::assertSame([], $call->history());
            self::assertNull($call->sessionId);
            self::assertSame('read-only', $config->sandbox);
            self::assertSame([], $config->mcpServers);
            self::assertSame([], array_diff(scandir($call->workingDirectory), ['.', '..']));
            self::assertDirectoryDoesNotExist($call->specialistDirectory.'/tests');
            self::assertStringNotContainsString('"expected"', $call->developerInstructions);
            if (isset($case['origin'])) {
                self::assertStringNotContainsString($case['origin'], $call->developerInstructions);
            }

            return self::response($case);
        });
        $id = $controller->start(self::PREFERENCES);
        $initial = $this->store->read($id);
        self::assertSame($cases, $initial['tests']);
        self::assertSame('pending', $controller->show($id)['status']);
        foreach ($cases as $name => $case) {
            self::assertSame($name, $controller->show($id)['next']);
            $report = $controller->advance($id);
            $call = end($observed);
            self::assertDirectoryDoesNotExist($call->workingDirectory);
            self::assertSame(realpath($this->root.'/catalogs/'.$initial['tutor']['id'].'/'.TutorCalls::ID), $call->specialistDirectory);
            $result = $controller->show($id, $name);
            self::assertSame($call->callId, $result['callId']);
            self::assertSame($call->executionId, $result['executionId']);
            self::assertSame(self::PREFERENCES['model'], $result['model']);
            self::assertSame(self::PREFERENCES['effort'], $result['effort']);
            self::assertSame(self::response($case), $result['response']);
            self::assertNull($result['failure']);
            self::assertSame(count($observed), $report['passed']);
        }
        self::assertCount(count($cases), array_unique(array_column($observed, 'workingDirectory')));
        self::assertCount(count($cases), array_unique(array_column($observed, 'executionId')));
        self::assertSame([
            'revision' => $initial['tutor']['revision'], 'next' => 'ended', 'checks' => count($cases),
            'passed' => count($cases), 'failures' => [], 'technicalErrors' => 0, 'status' => 'awaiting_review',
        ], $report);
        $final = $this->store->read($id);
        try {
            $controller->advance($id);
            self::fail('Uma calibração encerrada não pode repetir provas.');
        } catch (LogicException) {
            self::assertSame($report, $controller->show($id));
            self::assertSame($final, $this->store->read($id));
        }
    }

    public function test_falha_tecnica_preserva_o_caso_e_a_retomada_usa_a_mesma_copia_sem_refazer_o_anterior(): void
    {
        $cases = TutorCalibration::tests();
        [$first, $second, $third] = array_keys($cases);
        $attempts = [];
        $controller = $this->controller(2, function (PreparedCall $call) use (&$attempts, $cases, $first) {
            $attempts[] = $call;
            if (count($attempts) === 2) {
                throw new ExecutionTimeoutError('Tempo esgotado no exercício.');
            }

            return self::response($cases[$first]);
        });
        $id = $controller->start(self::PREFERENCES);
        $before = $controller->advance($id);
        $completed = $controller->show($id, $first);
        try {
            $controller->advance($id);
            self::fail('A interrupção deveria ser comunicada.');
        } catch (LogicException $error) {
            self::assertStringContainsString('Tempo esgotado', $error->getMessage());
        }
        self::assertDirectoryDoesNotExist($attempts[1]->workingDirectory);
        $state = $this->store->read($id);
        self::assertSame([$first => $completed], $state['results']);
        self::assertSame($second, $state['errors'][0]['case']);
        self::assertSame(ExecutionTimeoutError::class, $state['errors'][0]['type']);

        $restart = $this->controller(1, function (PreparedCall $call) use ($attempts, $cases, $second) {
            self::assertSame($attempts[1]->specialistDirectory, $call->specialistDirectory);
            self::assertSame($attempts[1]->prompt, $call->prompt);
            self::assertNotSame($attempts[1]->executionId, $call->executionId);

            return self::response($cases[$second]);
        });
        self::assertSame(array_replace($before, ['technicalErrors' => 1]), $restart->show($id));
        try {
            $restart->show($id, $second);
            self::fail('Uma interrupção não pode fornecer um resultado.');
        } catch (InvalidArgumentException) {
            self::assertSame($second, $restart->show($id)['next']);
        }
        $after = $restart->advance($id);
        self::assertSame($third, $after['next']);
        self::assertSame(2, $after['passed']);
        self::assertSame(1, $after['technicalErrors']);
        self::assertSame($completed, $restart->show($id, $first));
    }

    public function test_erros_do_tutor_ficam_registrados_e_nao_viram_novas_tentativas_tecnicas(): void
    {
        $cases = TutorCalibration::tests();
        $answers = array_map(self::response(...), $cases);
        $answers['remessas-a']['result']['outputs']['quote'] = 'Rui';
        $answers['roteiro']['result']['outputs']['cause'] = 'knowledge';
        $answers['desenho']['result']['outputs']['tests'][0]['input'] = '{';
        $answers['edicao']['result']['outputs']['after'] = 'Verifique o que Rui decidiu.';
        $queue = $answers;
        $controller = $this->controller(count($answers), static function () use (&$queue) {
            return array_shift($queue);
        });
        $id = $controller->start(self::PREFERENCES);
        foreach ($answers as $name => $answer) {
            $report = $controller->advance($id);
            self::assertSame($answer, $controller->show($id, $name)['response']);
        }
        self::assertSame('failed', $report['status']);
        self::assertSame('ended', $report['next']);
        self::assertSame(0, $report['technicalErrors']);
        self::assertSame(count($cases) - 4, $report['passed']);
        self::assertEqualsCanonicalizing(['remessas-a', 'roteiro', 'desenho', 'edicao'], array_keys($report['failures']));
        self::assertSame($report, $controller->show($id));
    }

    #[TestWith([['status' => 'continue']])]
    #[TestWith([['outcome' => 'tests_designed']])]
    #[TestWith([['outputs' => null]])]
    public function test_somente_a_conclusao_do_trabalho_pedido_fornece_uma_entrega(array $changes): void
    {
        $case = TutorCalibration::tests()['coleta'];
        $reply = self::response($case);
        $reply['result'] = $changes + $reply['result'];
        $this->expectException(UnexpectedValueException::class);
        TutorCalls::check($case['work'], $case['input'], $reply);
    }

    #[TestWith([['quote' => 'Frase inventada.']])]
    #[TestWith([['quote' => ' ']])]
    #[TestWith([['verdict' => 'pass', 'cause' => 'performance']])]
    #[TestWith([['verdict' => 'fail', 'cause' => 'none']])]
    #[TestWith([['verdict' => 'inconclusive', 'cause' => 'knowledge']])]
    public function test_parecer_exige_citacao_literal_e_atribuicao_compativel(array $changes): void
    {
        $case = TutorCalibration::tests()['coleta'];
        $reply = self::response($case);
        $reply['result']['outputs'] = $changes + $reply['result']['outputs'];
        $this->expectException(UnexpectedValueException::class);
        TutorCalls::check($case['work'], $case['input'], $reply);
    }

    public function test_o_parecer_sobre_o_tecnico_nao_responde_pela_preparacao_do_material(): void
    {
        $cases = TutorCalibration::tests();
        $operator = $cases['som-tecnico'];
        $process = $cases['som-processo'];
        self::assertSame($operator['input']['delivery'], $process['input']['delivery']);
        self::assertNotSame($operator['input']['criterion'], $process['input']['criterion']);
        $reply = self::response($operator);
        TutorCalibration::verify($operator, $reply);
        $this->expectException(UnexpectedValueException::class);
        TutorCalibration::verify($process, $reply);
    }

    #[TestWith([['revision' => 'outra']])]
    #[TestWith([['after' => ' ']])]
    #[TestWith([['before' => 'Trecho inexistente.']])]
    #[TestWith([['before' => '.']])]
    #[TestWith([['after' => 'Conclua quando obtiver a primeira resposta.']])]
    public function test_edicao_exige_revisao_correta_e_mudanca_efetiva_em_trecho_unico(array $changes): void
    {
        $case = TutorCalibration::tests()['edicao'];
        $reply = self::response($case);
        $reply['result']['outputs'] = $changes + $reply['result']['outputs'];
        $this->expectException(UnexpectedValueException::class);
        TutorCalls::check($case['work'], $case['input'], $reply);
    }

    public function test_uma_edicao_localizavel_ainda_pode_ultrapassar_a_falha_observada(): void
    {
        $case = TutorCalibration::tests()['edicao'];
        $reply = self::response($case);
        $reply['result']['outputs']['before'] = $case['input']['instructions'];
        self::assertSame($reply['result']['outputs'], TutorCalls::check($case['work'], $case['input'], $reply));
        $this->expectException(UnexpectedValueException::class);
        TutorCalibration::verify($case, $reply);
    }

    #[TestWith([['kind' => 'positive']])]
    #[TestWith([['input' => '[]']])]
    #[TestWith([['input' => '{ "message" : "Está aberto e fechado agora." }']])]
    public function test_provas_precisam_de_tres_papeis_e_objetos_distintos(array $changes): void
    {
        $case = TutorCalibration::tests()['desenho'];
        $reply = self::response($case);
        $reply['result']['outputs']['tests'][1] = $changes + $reply['result']['outputs']['tests'][1];
        $this->expectException(UnexpectedValueException::class);
        TutorCalls::check($case['work'], $case['input'], $reply);
    }

    #[TestWith(['{"message":" " }'])]
    #[TestWith(['{"message":42}'])]
    #[TestWith(['{"message":"Mensagem","criterio":"privado"}'])]
    public function test_calibracao_recusa_estimulo_fora_do_contrato_do_aluno(string $input): void
    {
        $case = TutorCalibration::tests()['desenho'];
        $reply = self::response($case);
        $reply['result']['outputs']['tests'][0]['input'] = $input;
        $this->expectException(UnexpectedValueException::class);
        TutorCalibration::verify($case, $reply);
    }
}
