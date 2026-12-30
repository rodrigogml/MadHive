<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Discovery\Service\BriefingReviewService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use Illuminate\Filesystem\Filesystem;
use LogicException;
use MadHive\KnowledgeLab\FloraProbe;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TutorCalls;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/FloraProbe.php';

final class FloraProbeTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->root = sys_get_temp_dir().'/mh-flora-probe-'.bin2hex(random_bytes(10));
        $diagnostics = $this->createStub(CodexDiagnostics::class);
        $diagnostics->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $diagnostics);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    #[TestWith(['null'])]
    #[TestWith(['{}'])]
    #[TestWith(['{"message":" " }'])]
    #[TestWith(['{"message":42}'])]
    #[TestWith(['{"message":"Olá","expected":"Não pode entrar"}'])]
    public function test_so_a_fala_pode_ser_enviada_com_o_cartao(string $stimulus): void
    {
        $this->expectException(UnexpectedValueException::class);
        FloraProbe::opening([], $stimulus);
    }

    #[TestWith(['normal', 7])]
    #[TestWith(['restricoes', 7])]
    #[TestWith(['private', 1])]
    #[TestWith(['student', 2])]
    #[TestWith(['quote', 3])]
    public function test_uma_chamada_por_passo_com_copias_separadas_e_sem_publicacao(string $mode, int $count): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly($count + ($mode === 'restricoes' ? 3 : 0)))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use ($mode) {
                $input = $call->request->inputs();
                $student = $call->workId === 'plan-briefing-round';
                self::assertSame($student ? BriefingReviewService::SPECIALIST : TutorCalls::ID, $call->specialistId);
                self::assertNull($call->sessionId);
                self::assertDirectoryDoesNotExist($call->specialistDirectory.'/tests');
                if ($student) {
                    self::assertStringNotContainsString('juízo privado', $call->prompt);
                    self::assertCount(1, $input->cards);
                    if ($mode === 'restricoes') {
                        self::assertSame('operation.constraints', $input->cards[0]->id);
                    }
                    self::assertStringStartsWith('Fala ', $input->history[0]->text);
                    if ($mode === 'student') {
                        return new BackendResult('{"summary":"Impedimento.","result":{"status":"failed","reason":"Dados insuficientes."}}');
                    }
                } elseif ($call->workId === 'assess-run') {
                    self::assertStringContainsString('juízo privado', $input->criterion);
                    self::assertStringContainsString('Fala ', $input->delivery);
                    self::assertStringContainsString('quote = Fala ', $input->delivery);
                    if ($mode === 'restricoes') {
                        self::assertStringContainsString('deferred', $input->context);
                    }
                } elseif ($mode === 'restricoes') {
                    self::assertStringContainsString('deferred', $input->contract);
                    self::assertStringContainsString('impact` nulos', $input->contract);
                }
                [$outcome, $outputs] = match ($call->workId) {
                    'design-tests' => ['tests_designed', ['tests' => array_map(static fn ($kind) => [
                        'kind' => $kind, 'input' => json_encode(['message' => 'Fala '.$kind] + ($mode === 'private' ? ['secret' => 'X'] : []), JSON_THROW_ON_ERROR),
                        'criterion' => 'juízo privado', 'rejectIf' => 'Condição restrita.',
                    ], ['positive', 'control', 'transfer'])]],
                    'plan-briefing-round' => ['round_planned', [
                        'order' => [], 'action' => 'continue', 'selected' => [], 'scenario' => null,
                        'clarification' => null, 'urgency' => null, 'coverageNote' => null,
                        'updates' => [[
                            'path' => $input->cards[0]->path, 'status' => 'resolved', 'finding' => $input->history[0]->text,
                            'quote' => $input->history[0]->text, 'gap' => null, 'impact' => null, 'promote' => false,
                        ]],
                    ]],
                    'assess-run' => ['run_assessed', [
                        'verdict' => 'fail', 'cause' => 'performance', 'quote' => $mode === 'quote' ? 'fabricado' : 'Fala',
                        'reason' => 'Ainda falta a evidência da outra parte.',
                    ]],
                };

                return new BackendResult(json_encode(['summary' => 'Resultado.', 'result' => [
                    'status' => 'completed', 'outcome' => $outcome, 'outputs' => $outputs,
                ]], JSON_THROW_ON_ERROR));
            });
        $store = new RunStore($this->root.'/state');
        $calls = new TutorCalls($this->app->make(CodexSettings::class), $this->root.'/catalogs', $backend);
        $probe = new FloraProbe($store, $calls);
        $id = $probe->start(['timeout' => 60, 'managedVersion' => null], $mode === 'restricoes' ? $mode : 'responsabilidades');
        $state = $store->read($id);
        self::assertNotSame($state['student']['id'], $state['tutor']['id']);
        for ($step = 1; $step <= $count; $step++) {
            $report = (new FloraProbe($store, $calls))->advance($id);
            self::assertSame($step, $report['step']);
        }
        self::assertSame('ended', $report['next']);
        if ($mode === 'restricoes') {
            $original = $store->read($id);
            $audit = $probe->audit($id);
            for ($step = 1; $step <= 3; $step++) {
                $check = $probe->advance($audit);
                self::assertSame($step, $check['step']);
            }
            self::assertSame('ended', $check['next']);
            self::assertSame($original['cases'], $store->read($audit)['cases']);
            self::assertSame($original['plans'], $store->read($audit)['plans']);
            self::assertSame($original, $store->read($id));
        }
        if (in_array($mode, ['normal', 'restricoes'], true)) {
            self::assertNull($report['blocked']);
            self::assertSame(['fail', 'fail', 'fail'], array_column($report['results'], 'verdict'));
            self::assertSame('control', $probe->show($id, 'control')['test']['kind']);
        } else {
            self::assertNotEmpty($report['blocked']);
        }
        self::assertSame($state['student'], $store->read($id)['student']);
        $this->expectException(LogicException::class);
        $probe->advance($id);
    }
}
