<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\BehaviorSuite;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TrainingAttempt;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';
require_once __DIR__.'/../../../tools/knowledge-lab/ReplanningTrial.php';
require_once __DIR__.'/../../../tools/knowledge-lab/TrainingAttempt.php';

/** Verifica o processo de avaliação e promoção com respostas simuladas, sem medir a qualidade da Flora. */
final class TrainingAttemptTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90];

    private const SUITE = [
        'specialist' => 'mh-flora-sdd-discovery-briefing', 'revision' => 1,
        'objectives' => ['cancelamentos' => 'Preservar a decisão pendente.'],
        'cases' => [
            'festival' => [
                'path' => '/cards/users.primary-actors', 'status' => 'open', 'repeat' => 2,
                'protected' => ['inscricoes' => 'Registrar a aprovação das inscrições.'],
                'goals' => ['cancelamentos' => 'Manter em aberto quem aprova cancelamentos.'],
            ],
        ],
    ];

    private const RATINGS = [
        'inscricoes' => [
            'path' => '/cards/users.primary-actors', 'field' => 'finding', 'quote' => 'comissão artística aprova as inscrições',
            'note' => 'Atribuiu a aprovação das inscrições à comissão.', 'verdict' => 'pass',
        ],
        'cancelamentos' => [
            'path' => '/cards/users.primary-actors', 'field' => 'gap', 'quote' => 'Quem aprova os cancelamentos?',
            'note' => 'Ainda falta identificar o responsável pelos cancelamentos.', 'verdict' => 'pass',
        ],
    ];

    private string $directory;

    private RunStore $store;

    private TrainingAttempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/mh-training-'.bin2hex(random_bytes(8));
        $this->store = new RunStore($this->directory);
        $this->attempt = new TrainingAttempt($this->store, new BehaviorSuite(self::SUITE), 'assinatura');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function lab(int $calls = 1): Interview
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly($calls))->method('run')->willReturnCallback(
            static function (PreparedCall $call): BackendResult {
                self::assertSame('plan-briefing-round', $call->workId);
                $outputs = [
                    'updates' => [[
                        'path' => '/cards/users.primary-actors', 'status' => 'open', 'promote' => false,
                        'finding' => 'A comissão artística aprova as inscrições.',
                        'quote' => 'A comissão artística aprova as inscrições.',
                        'gap' => 'Quem aprova os cancelamentos?', 'impact' => 'Define as permissões de cancelamento.',
                    ]],
                    'order' => ['/cards/users.primary-actors'], 'action' => 'continue', 'selected' => [],
                    'clarification' => null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
                ];

                return new BackendResult(json_encode([
                    'summary' => 'Planejamento.',
                    'result' => ['status' => 'completed', 'outcome' => 'round_planned', 'outputs' => $outputs],
                ], JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            }
        );

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    public function test_training_requires_an_explicit_objective(): void
    {
        $baseline = (new BehaviorSuite(self::SUITE))->promote();
        $attempt = new TrainingAttempt($this->store, new BehaviorSuite($baseline), 'assinatura');
        $this->expectException(LogicException::class);
        $attempt->start(self::CONFIG);
    }

    public function test_regression_replays_accepted_questions_without_promoting_an_empty_revision(): void
    {
        $suite = new BehaviorSuite((new BehaviorSuite(self::SUITE))->promote());
        $attempt = new TrainingAttempt($this->store, $suite, 'assinatura');
        $id = $attempt->regression(self::CONFIG, 'candidata');
        $lab = $this->lab(2);
        foreach ($suite->slots() as $slot => $case) {
            $attempt->execute($id, $slot, $lab);
            $attempt->review($id, $slot, self::RATINGS);
        }
        self::assertSame('passed', $attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $attempt->proposal($id);
    }

    public function test_regression_does_not_bypass_an_active_objective(): void
    {
        $this->expectException(LogicException::class);
        $this->attempt->regression(self::CONFIG, 'vigente');
    }

    public function test_training_requires_the_card_in_the_selected_case(): void
    {
        $manifest = self::SUITE;
        $manifest['cases']['festival']['path'] = '/cards/unknown';
        $attempt = new TrainingAttempt($this->store, new BehaviorSuite($manifest), 'assinatura');
        $this->expectException(InvalidArgumentException::class);
        $attempt->start(self::CONFIG);
    }

    public function test_only_a_fully_approved_suite_proposes_new_protections(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(2);
        $first = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame(['protected.inscricoes', 'goal.cancelamentos'], $first['result']['pending']);
        $this->attempt->review($id, 'festival.1', self::RATINGS);
        $report = $this->attempt->report($id);
        self::assertSame('incomplete', $report['status']);
        self::assertSame(['failures' => [], 'pending' => []], $report['results']['festival.1']);
        self::assertSame(['execution'], $report['results']['festival.2']['pending']);

        $this->attempt->execute($id, 'festival.2', $lab);
        $this->attempt->review($id, 'festival.2', self::RATINGS);
        self::assertSame('passed', $this->attempt->report($id)['status']);
        $proposal = $this->attempt->proposal($id);
        self::assertSame(2, $proposal['revision']);
        self::assertSame([], $proposal['objectives']);
        self::assertSame([], $proposal['cases']['festival']['goals']);
        $case = self::SUITE['cases']['festival'];
        self::assertSame($case['protected'] + $case['goals'], $proposal['cases']['festival']['protected']);
        self::assertSame(1, $this->attempt->report($id)['suite']);
    }

    #[TestWith(['inscricoes', 'fail', 'failed', ['protected.inscricoes'], []])]
    #[TestWith(['cancelamentos', 'fail', 'failed', ['goal.cancelamentos'], []])]
    #[TestWith(['cancelamentos', 'inconclusive', 'incomplete', [], ['goal.cancelamentos']])]
    public function test_a_passing_repetition_cannot_compensate_for_another(
        string $criterion, string $verdict, string $status, array $failures, array $pending
    ): void {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(2);
        $ratings = self::RATINGS;
        $ratings[$criterion]['verdict'] = $verdict;
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->attempt->review($id, 'festival.1', $ratings);
        self::assertSame($status, $this->attempt->report($id)['status']);
        $this->attempt->execute($id, 'festival.2', $lab);
        $this->attempt->review($id, 'festival.2', self::RATINGS);
        $report = $this->attempt->report($id);
        self::assertSame($status, $report['status']);
        self::assertSame(compact('failures', 'pending'), $report['results']['festival.1']);

        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_a_missing_execution_or_review_blocks_the_proposal(bool $executed): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->attempt->execute($id, 'festival.1', $this->lab());
        $this->attempt->review($id, 'festival.1', self::RATINGS);
        if ($executed) {
            $this->attempt->execute($id, 'festival.2', $this->lab());
        }
        self::assertSame('incomplete', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    #[TestWith(['status'])]
    #[TestWith(['queue'])]
    public function test_a_positive_review_cannot_hide_a_structural_failure(string $defect): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->attempt->execute($id, 'festival.1', $this->lab());
        $run = $this->store->read($id)['runs']['festival.1'];
        $this->store->update($run, $this->store->read($run)['step'], static function (array $state) use ($defect): array {
            if ($defect === 'status') {
                $state['progress']['/cards/users.primary-actors']['status'] = 'resolved';
            } else {
                $state['remaining'] = array_values(array_diff($state['remaining'], ['/cards/users.primary-actors']));
            }

            return $state;
        });
        $sample = $this->attempt->review($id, 'festival.1', self::RATINGS);
        self::assertSame(['failures' => [$defect], 'pending' => []], $sample['result']);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    public function test_review_requires_an_execution(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->expectException(LogicException::class);
        $this->attempt->review($id, 'festival.1', self::RATINGS);
    }

    public function test_a_repetition_cannot_be_rerun_before_review(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab();
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->expectException(LogicException::class);
        $this->attempt->execute($id, 'festival.1', $lab);
    }

    public function test_review_cannot_be_overwritten(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->attempt->execute($id, 'festival.1', $this->lab());
        $ratings = self::RATINGS;
        $ratings['cancelamentos']['verdict'] = 'inconclusive';
        $this->attempt->review($id, 'festival.1', $ratings);
        $this->expectException(LogicException::class);
        try {
            $this->attempt->review($id, 'festival.1', self::RATINGS);
        } finally {
            self::assertSame($ratings, $this->attempt->inspect($id, 'festival.1')['ratings']);
        }
    }

    #[TestWith([['quote' => null]])]
    #[TestWith([['quote' => '  ']])]
    #[TestWith([['quote' => 'A diretoria aprova.', 'verdict' => 'fail']])]
    #[TestWith([['path' => null]])]
    #[TestWith([['path' => '/cards/unknown']])]
    #[TestWith([['field' => 'finding']])]
    #[TestWith([['field' => 'status', 'quote' => 'open']])]
    #[TestWith([['note' => null]])]
    #[TestWith([['note' => ' ']])]
    #[TestWith([['verdict' => 'maybe']])]
    public function test_invalid_evidence_leaves_all_criteria_pending(array $replacement): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $sample = $this->attempt->execute($id, 'festival.1', $this->lab());
        $ratings = self::RATINGS;
        $ratings['cancelamentos'] = $replacement + $ratings['cancelamentos'];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->attempt->review($id, 'festival.1', $ratings);
        } finally {
            self::assertSame($sample, $this->attempt->inspect($id, 'festival.1'));
        }
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_review_requires_exactly_the_expected_criteria(bool $extra): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->attempt->execute($id, 'festival.1', $this->lab());
        $ratings = self::RATINGS;
        if ($extra) {
            $ratings['outro'] = $ratings['inscricoes'];
        } else {
            unset($ratings['cancelamentos']);
        }
        $this->expectException(InvalidArgumentException::class);
        $this->attempt->review($id, 'festival.1', $ratings);
    }

    #[TestWith(['outra-assinatura', 1])]
    #[TestWith(['assinatura', 2])]
    public function test_a_changed_signature_or_manifest_requires_a_new_attempt(string $signature, int $revision): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $suite = new BehaviorSuite(['revision' => $revision] + self::SUITE);
        $changed = new TrainingAttempt($this->store, $suite, $signature);
        $this->expectException(LogicException::class);
        $changed->report($id);
    }

    public function test_history_keeps_original_evidence_without_allowing_reuse_after_an_upgrade(): void
    {
        $id = $this->attempt->start(self::CONFIG + ['model' => 'modelo', 'effort' => 'low']);
        $this->attempt->execute($id, 'festival.1', $this->lab());
        $this->attempt->review($id, 'festival.1', self::RATINGS);
        $new = new TrainingAttempt($this->store, new BehaviorSuite(self::SUITE), 'nova');
        self::assertSame($this->attempt->report($id), TrainingAttempt::history($this->store, $id));
        $history = TrainingAttempt::history($this->store, $id, 'festival.1');
        self::assertSame(self::RATINGS, $history['ratings']);
        self::assertSame(self::SUITE['cases']['festival'], $history['expected']);
        self::assertSame(['model' => 'modelo', 'effort' => 'low'], $history['preferences']);
        $this->expectException(LogicException::class);
        $new->proposal($id);
    }

    public function test_a_repetition_cannot_be_read_as_a_campaign(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->expectException(InvalidArgumentException::class);
        TrainingAttempt::history($this->store, $this->store->read($id)['runs']['festival.1']);
    }

    public function test_criteria_cannot_be_rewritten_under_the_same_revision(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $manifest = self::SUITE;
        $manifest['cases']['festival']['goals']['cancelamentos'] = 'Aceitar qualquer decisão.';
        $changed = new TrainingAttempt($this->store, new BehaviorSuite($manifest), 'assinatura');
        $this->expectException(LogicException::class);
        $changed->report($id);
    }
}
