<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Discovery\Service\BriefingReviewService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\BehaviorSuite;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\IsolatedInterview;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TrainingAttempt;
use MadHive\KnowledgeLab\TutorCalls;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/IsolatedInterview.php';
require_once __DIR__.'/../../../tools/knowledge-lab/TrainingAttempt.php';

/** A suíte usa a cópia do participante certo em cada passo, sem sessões entre falas. */
final class IsolatedInterviewTest extends TestCase
{
    private const PREFERENCES = ['managedVersion' => null, 'timeout' => 90];

    private string $root;

    private CodexSettings $settings;

    private TutorCalls $calls;

    private array $student;

    private array $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/mh-interview-test-'.bin2hex(random_bytes(8));
        $diagnostics = $this->createStub(CodexDiagnostics::class);
        $diagnostics->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $diagnostics);
        $this->settings = $this->app->make(CodexSettings::class);
        $this->calls = new TutorCalls($this->settings, $this->root.'/catalogs');
        $this->student = $this->calls->snapshot(BriefingReviewService::SPECIALIST);
        $this->client = $this->calls->snapshot('mh-melvin-client-simulator');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function interview(ExecutionBackend $backend): Interview
    {
        return (new IsolatedInterview($this->settings, $this->calls, $this->student, $this->client, $backend))->interview();
    }

    private function attempt(): TrainingAttempt
    {
        $suite = new BehaviorSuite([
            'specialist' => BriefingReviewService::SPECIALIST,
            'revision' => 1,
            'objectives' => ['actors' => 'Objetivo reservado.'],
            'cases' => ['calculadora' => [
                'check' => 'interview', 'mode' => 'adapted', 'completion' => 'minimum', 'repeat' => 1,
                'protected' => [], 'goals' => ['actors' => 'Critério reservado.'],
            ]],
        ]);

        return new TrainingAttempt(new RunStore($this->root.'/records'), $suite, 'revisao');
    }

    private static function completed(string $text, string $outcome, array $outputs): array
    {
        return ['summary' => $text, 'result' => ['status' => 'completed', 'outcome' => $outcome, 'outputs' => $outputs]];
    }

    #[TestWith(['vigente'])]
    #[TestWith(['candidata'])]
    public function test_cada_turno_usa_apenas_a_copia_correta_e_a_fala_chega_a_sintese_sem_retomar_sessao(string $variant): void
    {
        $attempt = $this->attempt();
        $id = $attempt->start(self::PREFERENCES, $variant);
        $script = json_decode(file_get_contents(__DIR__.'/../../../tools/knowledge-lab/fixtures/interviews/calculadora.json'),
            true, flags: JSON_THROW_ON_ERROR);
        $question = 'Quem prioriza e aprova a entrega?';
        $answer = array_column($script['facts'], 'answer', 'id')['responsavel'];
        $backend = $this->createMock(ExecutionBackend::class);
        $directories = [];
        $backend->expects(self::exactly(7))->method('run')->willReturnCallback(
            function (PreparedCall $call) use ($script, $question, $answer, &$directories): BackendResult {
                self::assertDirectoryExists($call->workingDirectory);
                self::assertNotContains($call->workingDirectory, $directories);
                $directories[] = $call->workingDirectory;
                $turn = count($directories);
                $snapshot = $turn === 4 ? $this->client : $this->student;
                $catalog = $this->calls->restore($snapshot)->catalog();
                self::assertSame(realpath($catalog.'/'.$snapshot['specialist']), $call->specialistDirectory);
                self::assertNull($call->sessionId);
                self::assertSame([], $call->request->developerInstructions);
                self::assertStringNotContainsString('reservado.', $call->prompt);
                $inputs = $call->request->inputs();
                if ($turn === 4) {
                    self::assertSame($script['persona'], $inputs->persona);
                    self::assertSame([$script['opening'], $question], array_column($inputs->history, 'text'));
                } else {
                    self::assertStringNotContainsString($script['persona'], $call->prompt);
                    self::assertStringNotContainsString($script['facts'][0]['answer'], $call->prompt);
                }
                if ($turn === 7) {
                    $scope = json_decode($inputs->scope, true, flags: JSON_THROW_ON_ERROR);
                    self::assertSame([$script['opening'], $question, $answer], array_column($scope['history'], 'text'));
                    self::assertArrayNotHasKey('consolidation', $scope);
                }
                $response = match ($turn) {
                    1, 5 => self::completed('Sem canais novos.', 'evidence_extracted', ['contexts' => []]),
                    2, 6 => self::completed('Plano.', 'round_planned', [
                        'updates' => $turn === 2 ? [] : [[
                            'path' => '/topics/actors', 'status' => 'resolved', 'finding' => $answer, 'quote' => $answer,
                            'gap' => null, 'impact' => null, 'promote' => false,
                        ]],
                        'order' => ['/topics/actors'], 'action' => $turn === 2 ? 'continue' : 'finish',
                        'clarification' => null, 'selected' => [], 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
                    ]),
                    3 => ['summary' => 'Pergunta.', 'result' => [
                        'status' => 'needs_creator', 'message_to_creator' => [
                            'version' => 1, 'blocks' => [['type' => 'text', 'text' => $question]],
                        ],
                    ]],
                    4 => self::completed($answer, 'replied', ['fact_ids' => ['responsavel']]),
                    7 => self::completed('A artesã define as prioridades e aprova a entrega.', 'revision_proposed', [
                        'revision' => $inputs->revision,
                        'changes' => [['path' => '/topics/actors', 'decision' => [
                            'status' => 'confirmed', 'value' => $answer, 'source' => $answer,
                        ]]],
                    ]),
                };

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR));
            }
        );
        $lab = $this->interview($backend);
        foreach (['plan', 'discovery', 'client', 'evidence', 'plan', 'discovery', 'assessment'] as $next) {
            $state = $attempt->execute($id, 'calculadora.1', $lab);
            self::assertSame($next, $state['next']);
            self::assertDirectoryDoesNotExist(end($directories));
        }
        self::assertContains('minimum', $state['result']['failures']);
    }

    public function test_timeout_descarta_o_workspace_sem_perder_o_passo(): void
    {
        $attempt = $this->attempt();
        $id = $attempt->start(self::PREFERENCES, 'vigente');
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturnCallback(
            static function (PreparedCall $call) use (&$directory): never {
                $directory = $call->workingDirectory;
                throw new ExecutionTimeoutError('Tempo excedido.');
            }
        );
        try {
            $attempt->execute($id, 'calculadora.1', $this->interview($backend));
            self::fail('A tentativa deveria interromper o passo.');
        } catch (ExecutionTimeoutError) {
            self::assertDirectoryDoesNotExist($directory);
            self::assertSame('evidence', $attempt->inspect($id, 'calculadora.1')['next']);
        }
    }

    public function test_recusa_troca_de_participantes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new IsolatedInterview($this->settings, $this->calls, $this->client, $this->student);
    }

    #[TestWith(['advance', 'iterativo', 'client'])]
    #[TestWith(['advance', 'iterativo', 'assessment'])]
    #[TestWith(['advance', 'card', 'plan'])]
    #[TestWith(['review', 'iterativo', 'review'])]
    #[TestWith(['assess', 'iterativo', 'assessment'])]
    public function test_nenhum_passo_externo_ou_cliente_sem_ficha_usa_o_executor_da_aplicacao(string $method, string $case, string $next): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        $this->expectException(LogicException::class);
        $this->interview($backend)->$method(compact('case', 'next'));
    }
}
