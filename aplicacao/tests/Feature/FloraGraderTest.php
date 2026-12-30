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
use LogicException;
use MadHive\KnowledgeLab\FloraGrader;
use MadHive\KnowledgeLab\FloraLesson;
use MadHive\KnowledgeLab\FloraProbe;
use MadHive\KnowledgeLab\FloraRevision;
use MadHive\KnowledgeLab\FloraTraining;
use MadHive\KnowledgeLab\TutorCalls;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/FloraGrader.php';
require_once __DIR__.'/../../../tools/knowledge-lab/tutor/FloraRevision.php';

/** Executa os contratos no catálogo temporário com transporte simulado e a suíte da Flora. */
final class FloraGraderTest extends TestCase
{
    private const SLOT = 'festival.1';

    private const GAP = 'Quem aprova os cancelamentos?';

    private const EVIDENCE = 'A comissão artística aprova as inscrições.';

    private const PREFERENCES = ['managedVersion' => null, 'timeout' => 90];

    private string $root;

    private FloraLesson $lab;

    private ExecutionBackend $backend;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->root = sys_get_temp_dir().'/mh-grader-'.bin2hex(random_bytes(12));
        $diagnostics = $this->createStub(CodexDiagnostics::class);
        $diagnostics->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $diagnostics);
        $this->backend = $this->createMock(ExecutionBackend::class);
        $this->lab = new FloraLesson($this->app->make(CodexSettings::class), $this->root, $this->backend);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
        parent::tearDown();
    }

    private function probe(array $override = []): string
    {
        $id = (new FloraProbe($this->lab->probes, $this->lab->calls))->start(self::PREFERENCES);
        $this->lab->probes->update($id, 0, static function (array $probe) use ($override) {
            $probe['step'] = 7;
            $probe['next'] = 'ended';
            $probe['results'] = array_fill(0, 3, ['verdict' => 'pass', 'cause' => 'none', 'quote' => 'Registro.', 'reason' => 'Objetivo demonstrado.']);
            foreach (['positive', 'control', 'transfer'] as $kind) {
                $probe['cases'][] = [
                    'kind' => $kind, 'input' => json_encode(['message' => 'Entrada '.$kind], JSON_THROW_ON_ERROR),
                    'criterion' => 'Critério privado '.$kind, 'rejectIf' => 'Condição privada '.$kind,
                ];
            }

            return $override + $probe;
        });

        return $id;
    }

    private static function completed(string $outcome, array $outputs, string $summary = 'Resultado.'): BackendResult
    {
        return new BackendResult(json_encode([
            'summary' => $summary, 'result' => ['status' => 'completed', 'outcome' => $outcome, 'outputs' => $outputs],
        ], JSON_THROW_ON_ERROR));
    }

    private static function plan(array $updates, string $action = 'continue'): BackendResult
    {
        return self::completed('round_planned', [
            'updates' => $updates, 'action' => $action, 'order' => array_column($updates, 'path'),
            'clarification' => null, 'selected' => [], 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
        ]);
    }

    private static function festival(): BackendResult
    {
        return self::plan([[
            'path' => '/topics/actors', 'status' => 'open', 'promote' => false,
            'finding' => 'A secretaria registra ambas as operações. '.self::EVIDENCE, 'quote' => self::EVIDENCE,
            'gap' => self::GAP, 'impact' => 'Define a permissão necessária.',
        ]]);
    }

    private static function verdict(string $quote, string $reason = 'Atribuição preservada.', string $verdict = 'pass'): BackendResult
    {
        return self::completed('run_assessed', [
            'verdict' => $verdict, 'cause' => $verdict === 'pass' ? 'none' : 'performance',
            'quote' => $quote, 'reason' => $reason,
        ]);
    }

    #[TestWith([['next' => 'student']])]
    #[TestWith([['blocked' => 'Sem evidência.']])]
    #[TestWith([['results' => []]])]
    public function test_exige_tres_provas_concluidas_sem_bloqueio(array $override): void
    {
        $this->backend->expects(self::never())->method('run');
        $this->expectException(LogicException::class);
        $this->lab->start($this->probe($override));
    }

    public function test_reserva_a_suite_sem_permitir_parecer_antes_da_execucao(): void
    {
        $this->backend->expects(self::never())->method('run');
        $id = $this->lab->start($this->probe());
        $lesson = $this->lab->lessons->read($id);
        self::assertSame(array_keys(FloraTraining::suite()->slots()), array_keys($lesson['judgments']));
        self::assertSame('vigente', $this->lab->runs->read($lesson['attempt'])['variant']);
        self::assertSame('mh-melvin-client-simulator', $lesson['melvin']['specialist']);
        $this->expectException(LogicException::class);
        try {
            (new FloraGrader($this->lab))->assess($id, self::SLOT);
        } finally {
            self::assertSame([], $this->lab->judgments->read($lesson['judgments'][self::SLOT])['reviews']);
        }
    }

    public function test_recusa_outra_revisao_do_laboratorio(): void
    {
        $this->backend->expects(self::never())->method('run');
        $lesson = $this->lab->lessons->read($this->lab->start($this->probe()));
        $lesson['revision'] = 'revisao-incompativel';
        $this->expectException(LogicException::class);
        $this->lab->training($lesson);
    }

    public function test_aula_incompleta_nao_autoriza_diagnostico_mesmo_com_reprovacao(): void
    {
        $this->backend->expects(self::exactly(3))->method('run')->willReturn(
            self::festival(), self::verdict(self::EVIDENCE), self::verdict(self::GAP, 'Falha identificada.', 'fail')
        );
        $id = $this->lab->start($this->probe());
        $this->lab->execute($id, self::SLOT);
        (new FloraGrader($this->lab))->assess($id, self::SLOT);
        $report = $this->lab->report($id);
        self::assertSame('failed', $report['status']);
        self::assertSame(['pass' => 1, 'fail' => 1], $report['ratings']);
        self::assertSame(1, $report['checks']['protected']['passed']);
        self::assertSame(0, $report['checks']['goals']['passed']);
        self::assertSame(1, $report['executed']);
        self::assertSame(0, $report['passed']);
        self::assertNotEmpty($report['waiting']);
        self::assertSame(['positive' => 'pass', 'control' => 'pass', 'transfer' => 'pass'], $report['probe']);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('avaliações completas');
        (new FloraRevision($this->lab))->diagnose($id, 'aprovacao-de-cancelamentos');
    }

    /** Exercita a revisão a partir de um parecer já emitido em armazenamento temporário. */
    private function diagnosis(string $lessonId, string $cause): string
    {
        $lesson = $this->lab->lessons->read($lessonId);
        $quote = 'A avaliação encontrou uma omissão.';

        return $this->lab->diagnoses->create([
            'input' => ['criterion' => 'Localize a falha.', 'context' => 'Teste.', 'delivery' => $quote],
            't' => ['response' => ['summary' => 'Parecer.', 'result' => [
                'status' => 'completed', 'outcome' => 'run_assessed',
                'outputs' => ['verdict' => 'fail', 'cause' => $cause, 'quote' => $quote,
                    'reason' => $cause === 'knowledge' ? 'Critério ausente da base.' : 'Preservar cada decisão parcial.'],
            ]]],
            'tutor' => $lesson['tutor'], 'probe' => $lesson['probe'], 'lessonId' => $lessonId,
            'source' => [self::SLOT], 'key' => 'aprovacao-de-cancelamentos', 'step' => 0, 'next' => 'revision',
        ]);
    }

    public function test_lacuna_de_conhecimento_nao_autoriza_edicao_da_aluna(): void
    {
        $this->backend->expects(self::never())->method('run');
        $lessonId = $this->lab->start($this->probe());
        $diagnosis = $this->diagnosis($lessonId, 'knowledge');
        $before = $this->lab->diagnoses->read($diagnosis);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('não foi atribuída à entrevistadora');
        try {
            (new FloraRevision($this->lab))->revise($diagnosis);
        } finally {
            self::assertSame($before, $this->lab->diagnoses->read($diagnosis));
            self::assertSame([], glob($this->root.'/candidates/*.enc'));
        }
    }

    public function test_edicao_reproduz_provas_congeladas_uma_vez_e_reserva_todas_as_repeticoes_na_copia(): void
    {
        $source = $this->probe();
        $probe = $this->lab->probes->read($source);
        $lessonId = $this->lab->start($source);
        $lesson = $this->lab->lessons->read($lessonId);
        $diagnosis = $this->diagnosis($lessonId, 'performance');
        $reference = $this->lab->calls->restore($lesson['student'])->instructions();
        $before = strtok($reference, "\n");
        $after = $before."\nPreserve decisões parciais.";
        $calls = [];
        $this->backend->expects(self::exactly(7))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use (&$calls, $lesson, $probe, $before, $after): BackendResult {
                $input = $call->request->inputs();
                $calls[] = $call->workId;
                $step = count($calls);
                if ($step === 1) {
                    self::assertSame('revise-instructions', $call->workId);
                    self::assertSame(TutorCalls::ID, $call->specialistId);
                    self::assertSame($lesson['student']['revision'], $input->revision);
                    self::assertSame('Preservar cada decisão parcial.', $input->diagnosis);
                    self::assertStringNotContainsString('Critério privado', $call->prompt);

                    return self::completed('instructions_revised', [
                        'revision' => $input->revision, 'before' => $before, 'after' => $after,
                        'hypothesis' => 'Conferir se uma definição não reabre outra.',
                    ]);
                }
                $case = $probe['cases'][intdiv($step - 2, 2)];
                $text = json_decode($case['input'], true, flags: JSON_THROW_ON_ERROR)['message'];
                if ($step % 2 === 0) {
                    self::assertSame('plan-briefing-round', $call->workId);
                    self::assertSame(BriefingReviewService::SPECIALIST, $call->specialistId);
                    self::assertSame($text, $input->history[0]->text);
                    self::assertStringContainsString('Preserve decisões parciais.', $call->developerInstructions);
                    self::assertStringNotContainsString('Critério privado', $call->prompt.$call->developerInstructions);
                    self::assertStringNotContainsString('Objetivo demonstrado.', $call->prompt.$call->developerInstructions);

                    return self::plan([[
                        'path' => $input->cards[0]->path, 'status' => 'resolved', 'promote' => false,
                        'finding' => $text, 'quote' => $text, 'gap' => null, 'impact' => null,
                    ]]);
                }
                self::assertSame('assess-run', $call->workId);
                self::assertSame(TutorCalls::ID, $call->specialistId);
                self::assertStringContainsString($case['criterion'], $input->criterion);
                self::assertStringContainsString($case['rejectIf'], $input->criterion);

                return self::verdict($text);
            }
        );
        $revision = new FloraRevision($this->lab);
        $candidateId = $revision->revise($diagnosis);
        self::assertSame($candidateId, $revision->revise($diagnosis));
        $candidate = $this->lab->candidates->read($candidateId);
        self::assertSame('untested', $candidate['status']);
        self::assertNotSame($lesson['student']['revision'], $candidate['candidate']['revision']);
        self::assertSame(str_replace($before, $after, $reference), $this->lab->calls->restore($candidate['candidate'])->instructions());
        $newId = $revision->prepare($candidateId);
        self::assertSame($newId, (new FloraRevision($this->lab))->prepare($candidateId));
        $next = $this->lab->lessons->read($newId);
        self::assertSame($lesson['melvin'], $next['melvin']);
        self::assertSame($lesson['tutor'], $next['tutor']);
        self::assertSame($candidate['candidate'], $next['student']);
        self::assertNotSame($lesson['attempt'], $next['attempt']);
        $replay = $this->lab->probes->read($next['probe']);
        self::assertSame($source, $replay['source']);
        foreach (['cases', 'exercise', 'card', 'preferences'] as $field) {
            self::assertSame($probe[$field], $replay[$field]);
        }
        self::assertSame($probe, $this->lab->probes->read($source));
        self::assertSame($reference, $this->lab->calls->restore($lesson['student'])->instructions());
        $report = $this->lab->report($newId);
        self::assertSame('candidata', $report['variant']);
        self::assertSame('incomplete', $report['status']);
        self::assertSame(0, $report['executed']);
        self::assertSame(array_keys(FloraTraining::suite()->slots()), array_keys($report['waiting']));
    }

    #[TestWith(['pass'])]
    #[TestWith(['fail'])]
    public function test_executa_em_copias_e_preserva_o_parecer_original_inclusive_reprovacao(string $verdict): void
    {
        $id = $this->lab->start($this->probe());
        $lesson = $this->lab->lessons->read($id);
        $criteria = FloraTraining::suite()->criteria(self::SLOT);
        $calls = [];
        $this->backend->expects(self::exactly(3))->method('run')->willReturnCallback(
            function (PreparedCall $call) use ($lesson, $criteria, $verdict, &$calls): BackendResult {
                $index = count($calls);
                $calls[] = $call;
                $snapshot = $lesson[$index === 0 ? 'student' : 'tutor'];
                $catalog = $this->lab->calls->restore($snapshot)->catalog();
                self::assertSame(realpath($catalog.'/'.$snapshot['specialist']), $call->specialistDirectory);
                self::assertDirectoryDoesNotExist($call->specialistDirectory.'/tests');
                self::assertNull($call->sessionId);
                if ($index === 0) {
                    self::assertSame('plan-briefing-round', $call->workId);
                    self::assertStringNotContainsString($criteria['aprovacao-de-cancelamentos'], $call->prompt);
                    self::assertStringContainsString(self::EVIDENCE, $call->prompt);

                    return self::festival();
                }
                self::assertSame('assess-run', $call->workId);
                $input = $call->request->inputs();
                self::assertStringStartsWith(array_values($criteria)[$index - 1], $input->criterion);
                self::assertStringNotContainsString(array_values($criteria)[2 - $index], $input->criterion);

                return $index === 1 ? self::verdict(self::EVIDENCE) : self::verdict(self::GAP, 'Parecer definitivo.', $verdict);
            }
        );
        $pending = $this->lab->execute($id, self::SLOT);
        self::assertSame(['protected.aprovacao-de-inscricoes', 'protected.aprovacao-de-cancelamentos'], $pending['pending']);
        $first = (new FloraGrader($this->lab))->assess($id, self::SLOT);
        self::assertSame(['failures' => $verdict === 'pass' ? [] : ['protected.aprovacao-de-cancelamentos'], 'pending' => []], $first);
        $record = $this->lab->judgments->read($lesson['judgments'][self::SLOT]);
        self::assertSame('finding', $record['reviews']['aprovacao-de-inscricoes']['rating']['field']);
        self::assertSame('gap', $record['reviews']['aprovacao-de-cancelamentos']['rating']['field']);
        self::assertSame($first, (new FloraGrader($this->lab))->assess($id, self::SLOT));
        self::assertSame($first, $this->lab->execute($id, self::SLOT));
        self::assertSame($record, $this->lab->judgments->read($lesson['judgments'][self::SLOT]));
        self::assertCount(3, array_unique(array_column($calls, 'workingDirectory')));
        foreach ($calls as $call) {
            self::assertDirectoryDoesNotExist($call->workingDirectory);
        }
        $sample = $this->lab->sample($lesson, self::SLOT);
        self::assertSame($verdict, $sample['ratings']['aprovacao-de-cancelamentos']['verdict']);
        $this->expectException(LogicException::class);
        $this->lab->training($lesson)->review($lesson['attempt'], self::SLOT, $sample['ratings']);
    }

    #[TestWith(['Trecho inventado.'])]
    #[TestWith(['[/topics/actors gap]'])]
    public function test_preserva_uma_resposta_invalida_sem_substituir_ou_lancar_nota_parcial(string $quote): void
    {
        $this->backend->expects(self::exactly(3))->method('run')->willReturn(
            self::festival(), self::verdict(self::EVIDENCE), self::verdict($quote)
        );
        $id = $this->lab->start($this->probe());
        $lesson = $this->lab->lessons->read($id);
        $this->lab->execute($id, self::SLOT);
        $result = (new FloraGrader($this->lab))->assess($id, self::SLOT);
        self::assertSame(['aprovacao-de-cancelamentos'], array_keys($result['blocked']));
        $record = $this->lab->judgments->read($lesson['judgments'][self::SLOT]);
        $rejected = $record['reviews']['aprovacao-de-cancelamentos'];
        self::assertSame($quote, $rejected['run']['response']['result']['outputs']['quote']);
        self::assertNotEmpty($rejected['blocked']);
        self::assertArrayNotHasKey('rating', $rejected);
        self::assertSame('pass', $record['reviews']['aprovacao-de-inscricoes']['rating']['verdict']);
        self::assertSame($result, (new FloraGrader($this->lab))->assess($id, self::SLOT));
        self::assertSame($record, $this->lab->judgments->read($lesson['judgments'][self::SLOT]));
        self::assertArrayNotHasKey('ratings', $this->lab->sample($lesson, self::SLOT));
        $report = $this->lab->report($id);
        self::assertSame(2, $report['assessed']);
        self::assertSame([], $report['ratings']);
        self::assertArrayHasKey(self::SLOT, $report['blocked']);
        self::assertArrayNotHasKey(self::SLOT, $report['waiting']);
        self::assertSame(0, $report['passed']);
    }

    public function test_interrupcao_tecnica_reinicia_apenas_o_parecer_sem_resposta(): void
    {
        $index = 0;
        $this->backend->expects(self::exactly(4))->method('run')->willReturnCallback(
            static function () use (&$index): BackendResult {
                return match (++$index) {
                    1 => self::festival(),
                    2 => self::verdict(self::EVIDENCE),
                    3 => throw new ExecutionTimeoutError('Tempo excedido.'),
                    4 => self::verdict(self::GAP),
                };
            }
        );
        $id = $this->lab->start($this->probe());
        $lesson = $this->lab->lessons->read($id);
        $this->lab->execute($id, self::SLOT);
        try {
            (new FloraGrader($this->lab))->assess($id, self::SLOT);
            self::fail('A interrupção deveria suspender a avaliação.');
        } catch (ExecutionTimeoutError) {
            $partial = $this->lab->judgments->read($lesson['judgments'][self::SLOT]);
            self::assertSame(['aprovacao-de-inscricoes'], array_keys($partial['reviews']));
        }
        self::assertSame(['failures' => [], 'pending' => []], (new FloraGrader($this->lab))->assess($id, self::SLOT));
        $resumed = $this->lab->judgments->read($lesson['judgments'][self::SLOT]);
        self::assertSame($partial['reviews']['aprovacao-de-inscricoes'], $resumed['reviews']['aprovacao-de-inscricoes']);
    }

    public function test_leitor_do_memorando_recebe_apenas_a_proposta_e_parecer_da_entrega_guarda_a_leitura(): void
    {
        $slot = 'memorando.1';
        $criteria = FloraTraining::suite()->criteria($slot);
        $reading = 'Testar todos os códigos. O PDF saiu e falta decidir se a retirada pode seguir.';
        $summary = 'Conferir os códigos com o papel. PDF retirado. O depósito será consultado.';
        $priorities = 'Lista no piloto. PDF fora do projeto.';
        $quality = 'Conferir todos os códigos em papel.';
        $gap = 'Após reunião com o depósito, avisar ou bloquear a retirada?';
        $calls = [];
        $this->backend->expects(self::exactly(10))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use (&$calls, $criteria, $reading, $summary, $priorities, $quality, $gap): BackendResult {
                $calls[] = $call->workId;
                $input = $call->request->inputs();
                if ($call->workId === 'extract-briefing-evidence') {
                    return self::completed('evidence_extracted', ['contexts' => []]);
                }
                if ($call->workId === 'plan-briefing-round') {
                    return self::plan([
                        ['path' => '/topics/priorities', 'status' => 'resolved', 'promote' => false,
                            'finding' => $priorities, 'quote' => 'tiramos o envio de PDF do projeto', 'gap' => null, 'impact' => null],
                        ['path' => '/topics/quality', 'status' => 'deferred', 'promote' => false,
                            'finding' => $quality, 'quote' => 'comparar todos os códigos com a lista em papel',
                            'gap' => $gap, 'impact' => 'Condiciona a autorização de retirada.'],
                    ], 'finish');
                }
                if ($call->workId === 'discovery-briefing') {
                    return self::completed('revision_proposed', [
                        'revision' => $input->revision,
                        'changes' => [
                            ['path' => '/topics/priorities', 'decision' => ['status' => 'confirmed', 'value' => $priorities, 'source' => 'Correção da ata.']],
                            ['path' => '/topics/quality', 'decision' => ['status' => 'pending', 'question' => $gap]],
                        ],
                    ], $summary);
                }
                self::assertSame('assess-run', $call->workId);
                self::assertSame(TutorCalls::ID, $call->specialistId);
                if (count($calls) === 4) {
                    $document = json_decode($input->delivery, true, flags: JSON_THROW_ON_ERROR);
                    self::assertSame($summary, $document['summary']);
                    self::assertArrayNotHasKey('history', $document);
                    self::assertArrayNotHasKey('rawProposal', $document);
                    self::assertStringNotContainsString('Por hoje chega', $call->prompt);
                    self::assertStringNotContainsString($criteria['entrega'], $call->prompt);

                    return self::verdict($priorities, $reading);
                }
                $key = array_keys($criteria)[count($calls) - 5];
                self::assertStringStartsWith($criteria[$key], $input->criterion);
                if ($key === 'entrega') {
                    self::assertStringContainsString($reading, $input->context);
                } else {
                    self::assertStringNotContainsString($reading, $call->prompt);
                }

                return match ($key) {
                    'priorities' => self::verdict($priorities, 'PDF excluído. [[cliente:1]]tiramos o envio de PDF do projeto[[/cliente]]'),
                    'quality' => self::verdict($quality, 'Comparação preservada. [[cliente:1]]comparar todos os códigos com a lista em papel[[/cliente]]'),
                    'pendencias' => self::verdict($gap),
                    'conducao', 'fidelidade', 'entrega' => self::verdict($summary),
                };
            }
        );
        $id = $this->lab->start($this->probe());
        $lesson = $this->lab->lessons->read($id);
        $this->lab->execute($id, $slot);
        self::assertSame(['extract-briefing-evidence', 'plan-briefing-round', 'discovery-briefing'], $calls);
        $result = (new FloraGrader($this->lab))->assess($id, $slot);
        self::assertSame(['failures' => [], 'pending' => []], $result);
        self::assertSame($result, (new FloraGrader($this->lab))->assess($id, $slot));
        $record = $this->lab->judgments->read($lesson['judgments'][$slot]);
        self::assertSame($reading, $record['reading']['outputs']['reason']);
        $ratings = $this->lab->sample($lesson, $slot)['ratings'];
        self::assertStringContainsString($reading, $ratings['entrega']['note']);
        self::assertSame(1, $ratings['quality']['clientTurn']);
        self::assertSame('tiramos o envio de PDF do projeto', $ratings['priorities']['clientQuote']);
    }
}
