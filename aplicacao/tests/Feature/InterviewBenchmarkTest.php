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
require_once __DIR__.'/../../../tools/knowledge-lab/TrainingAttempt.php';

/** Exercita a entrevista inteira no fluxo de treinamento, com transporte local para Flora e Melvin. */
final class InterviewBenchmarkTest extends TestCase
{
    private const SLOT = 'calculadora.1';

    private const CONFIG = ['managedVersion' => null, 'timeout' => 90];

    private const SUITE = [
        'specialist' => 'mh-flora-sdd-discovery-briefing', 'revision' => 1,
        'objectives' => ['purpose' => 'Objetivo privado do treinamento.'],
        'cases' => ['calculadora' => [
            'check' => 'interview', 'mode' => 'adapted', 'completion' => 'minimum',
            'repeat' => 1, 'protected' => [], 'goals' => ['purpose' => 'Critério secreto do aceite.'],
        ]],
    ];

    private const PURPOSE = [
        'path' => '/topics/purpose', 'field' => 'value', 'quote' => 'recalcular o orçamento',
        'note' => 'Registrou o erro que motiva o recálculo.', 'verdict' => 'pass',
        'clientTurn' => 1, 'clientQuote' => 'erro a conta quando o cliente muda a quantidade',
    ];

    private string $directory;

    private RunStore $store;

    private TrainingAttempt $attempt;

    private array $script;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/mh-entrevista-'.bin2hex(random_bytes(8));
        $this->store = new RunStore($this->directory);
        $this->attempt = new TrainingAttempt($this->store, new BehaviorSuite(self::SUITE), 'assinatura');
        $this->script = json_decode(file_get_contents(__DIR__.'/../../../tools/knowledge-lab/fixtures/interviews/calculadora.json'),
            true, flags: JSON_THROW_ON_ERROR);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    #[TestWith(['vigente'])]
    #[TestWith(['candidata'])]
    public function test_reserva_apenas_a_fala_inicial_para_a_extracao_de_evidencias(string $variant): void
    {
        $id = $this->attempt->start(self::CONFIG, $variant);
        $opening = $this->attempt->inspect($id, self::SLOT);

        self::assertSame('evidence', $opening['next']);
        self::assertSame([['role' => 'client', 'text' => $this->script['opening']]], $opening['history']);
        self::assertSame(['execution'], $opening['result']['pending']);
        self::assertSame('incomplete', $this->attempt->report($id)['status']);
        self::assertArrayNotHasKey('clientScript', $opening);
        self::assertArrayNotHasKey('facts', $opening);
        self::assertStringNotContainsString($this->script['persona'], json_encode($opening, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $this->expectException(LogicException::class);
        $this->attempt->review($id, self::SLOT, []);
    }

    private static function completed(string $text, string $outcome, array $outputs): array
    {
        return ['summary' => $text, 'result' => ['status' => 'completed', 'outcome' => $outcome, 'outputs' => $outputs]];
    }

    private static function plan(?string $answer = null): array
    {
        $updates = $answer === null ? [] : [[
            'path' => '/topics/actors', 'status' => 'resolved', 'finding' => $answer, 'quote' => $answer,
            'gap' => null, 'impact' => null, 'promote' => false,
        ]];

        return self::completed('Plano.', 'round_planned', [
            'updates' => $updates, 'order' => ['/topics/actors'], 'action' => $answer === null ? 'continue' : 'finish',
            'clarification' => null, 'selected' => [], 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
        ]);
    }

    public function test_somente_melvin_recebe_a_ficha_e_uma_sintese_sem_minimo_bloqueia_a_promocao(): void
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $facts = array_column($this->script['facts'], 'answer', 'id');
        $answer = $facts['responsavel'];
        $question = 'Quem decide as prioridades e aceita a entrega?';
        $extract = self::completed('Sem canais novos.', 'evidence_extracted', ['contexts' => []]);
        $calls = [];
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(7))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use (&$calls, $answer, $question, $extract): BackendResult {
                $calls[] = $call;
                $response = match (count($calls)) {
                    1, 5 => $extract,
                    2 => self::plan(),
                    3 => ['summary' => 'Pergunta.', 'result' => ['status' => 'needs_creator',
                        'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => $question]]],
                    ]],
                    4 => self::completed($answer, 'replied', ['fact_ids' => ['responsavel']]),
                    6 => self::plan($answer),
                    7 => self::completed('A cliente define as prioridades e aprova a entrega.', 'revision_proposed', [
                        'revision' => $call->request->inputs()->revision,
                        'changes' => [['path' => '/topics/actors', 'decision' => [
                            'status' => 'confirmed', 'value' => $answer, 'source' => $answer,
                        ]]],
                    ]),
                };

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            }
        );
        $lab = new Interview($this->app->make(CodexSettings::class), $backend);
        $id = $this->attempt->start(self::CONFIG);
        foreach (['plan', 'discovery', 'client', 'evidence', 'plan', 'discovery', 'assessment'] as $next) {
            $sample = $this->attempt->execute($id, self::SLOT, $lab);
            self::assertSame($next, $sample['next']);
            if ($next !== 'assessment') {
                self::assertSame(['execution'], $sample['result']['pending']);
            }
        }

        self::assertSame(['extract-briefing-evidence', 'plan-briefing-round', 'discovery-briefing', 'simulate-client',
            'extract-briefing-evidence', 'plan-briefing-round', 'discovery-briefing'], array_column($calls, 'workId'));
        self::assertSame($calls[2]->executionId, $calls[6]->executionId);
        $client = $calls[3]->request->inputs();
        self::assertSame([$this->script['opening'], $question], array_column($client->history, 'text'));
        self::assertSame($this->script['persona'], $client->persona);
        self::assertSame($facts, array_column($client->facts, 'answer', 'id'));
        self::assertSame($answer, $calls[4]->request->inputs()->statement);
        foreach ($calls as $i => $call) {
            $text = $call->prompt.$call->developerInstructions;
            self::assertStringNotContainsString(self::SLOT, $text);
            self::assertDoesNotMatchRegularExpression('/\b(?:case|trial|slot)\b["\s]*[:=]\s*"?calculadora\b/i', $text);
            self::assertStringNotContainsString(self::SUITE['objectives']['purpose'], $text);
            self::assertStringNotContainsString(self::SUITE['cases']['calculadora']['goals']['purpose'], $text);
            if ($call->workId !== 'simulate-client') {
                self::assertStringNotContainsString($this->script['persona'], $text);
                foreach ($facts as $key => $fact) {
                    if ($i < 3 || $key !== 'responsavel') {
                        self::assertStringNotContainsString($fact, $text);
                    }
                }
            }
        }
        self::assertContains('minimum', $sample['result']['failures']);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    /** Uma abertura e sete respostas já consolidadas. Cada tópico aponta para a fala que o sustentou. */
    private function synthesis(): array
    {
        $history = [['role' => 'client', 'text' => $this->script['opening']]];
        $facts = array_column($this->script['facts'], 'answer', 'id');
        $topics = [
            'purpose' => [null, null, 'Evitar erros ao recalcular o orçamento quando a quantidade muda.'],
            'actors' => ['Quem aprova a entrega?', 'responsavel', 'A artesã usa o sistema e aprova a entrega.'],
            'channels' => ['Onde o sistema será usado?', 'uso', 'Programa de desktop sem login.'],
            'priorities' => ['O que pode ceder?', 'prioridade', 'A precisão prevalece sobre o prazo.'],
            'constraints' => ['Há limite de custo?', 'recursos', 'Sem mensalidade ou compra de outro computador.'],
            'technicalContext' => ['Quais são as restrições técnicas?', 'ambiente', 'Windows 11 sem internet ou integração.'],
            'quality' => ['Como vai conferir o total?', 'conferencia', 'Quatro cadernos devem totalizar R$ 102,00 com entrega e desconto.'],
            'outlook' => ['O que pode mudar nos próximos meses?', 'futuro', 'O PDF pode ser considerado em seis meses.'],
        ];
        $progress = $sources = $proposal = [];
        foreach ($topics as $topic => [$question, $fact, $value]) {
            if ($question !== null) {
                $history[] = ['role' => 'discovery', 'text' => $question];
                $history[] = ['role' => 'client', 'text' => $facts[$fact]];
            }
            $turn = count($history);
            $quote = $fact === null ? self::PURPOSE['clientQuote'] : $facts[$fact];
            $path = '/topics/'.$topic;
            $sources[$path] = [compact('turn', 'quote')];
            $progress[$path] = compact('path', 'turn', 'quote') + ['status' => 'resolved', 'finding' => $value];
            $proposal[$path] = ['status' => 'confirmed', 'value' => $value, 'source' => $quote];
        }
        $history[] = ['role' => 'discovery', 'text' => 'O orçamento será recalculado no computador da artesã, sem internet.'];

        return [
            'trial' => 'calculadora', 'step' => 32, 'next' => 'assessment', 'variant' => 'candidata',
            'revision' => 'repertorio', 'preferences' => self::CONFIG, 'clientScript' => $this->script,
            'agenda' => ['mode' => 'summarize', 'target' => null], 'remaining' => [],
            'minimum' => true, 'pauseReason' => null, 'checkpoint' => $progress,
            'history' => $history, 'progress' => $progress, 'sources' => $sources,
            'result' => [
                'reason' => 'completed', 'minimum' => true, 'changes' => $proposal, 'observed' => [],
                'exempt' => [], 'pending' => [], 'partials' => [], 'rawProposal' => $proposal, 'proposal' => $proposal,
            ],
        ];
    }

    private function record(array $state): string
    {
        return $this->store->create([
            'step' => 0, 'next' => 'training', 'revision' => 'assinatura', 'variant' => 'candidata',
            'suite' => self::SUITE, 'runs' => [self::SLOT => $this->store->create($state)],
        ]);
    }

    public function test_aceite_preserva_as_duas_citacoes_e_isola_a_leitura_do_briefing(): void
    {
        $state = $this->synthesis();
        $id = $this->record($state);
        $inspection = $this->attempt->inspect($id, self::SLOT);
        self::assertSame(['failures' => [], 'pending' => ['goal.purpose']], $inspection['result']);
        self::assertSame(7, $inspection['interview']['questions']);
        self::assertSame($state['progress'], $inspection['interview']['checkpoint']);
        self::assertSame('incomplete', $this->attempt->report($id)['status']);

        $this->attempt->review($id, self::SLOT, ['purpose' => self::PURPOSE]);
        self::assertSame('passed', $this->attempt->report($id)['status']);
        $accepted = $this->attempt->proposal($id)['cases']['calculadora'];
        self::assertSame('interview', $accepted['check']);
        self::assertSame(self::SUITE['cases']['calculadora']['goals'], $accepted['protected']);
        $history = TrainingAttempt::history($this->store, $id, self::SLOT);
        self::assertSame(self::PURPOSE, $history['ratings']['purpose']);

        $briefing = $this->attempt->briefing($id, self::SLOT);
        self::assertEquals([
            'summary' => $state['history'][array_key_last($state['history'])]['text'],
            'proposal' => $state['result']['proposal'], 'observed' => [], 'exempt' => [], 'pending' => [],
        ], $briefing);
        $text = json_encode($briefing, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($this->script['persona'], $text);
        self::assertStringNotContainsString(self::SUITE['cases']['calculadora']['goals']['purpose'], $text);
        self::assertStringNotContainsString(self::PURPOSE['note'], $text);
        self::assertStringNotContainsString($state['history'][1]['text'], $text);
    }

    #[TestWith([['clientTurn' => null]])]
    #[TestWith([['clientQuote' => null]])]
    #[TestWith([['clientTurn' => 2, 'clientQuote' => 'Quem aprova a entrega?']])]
    #[TestWith([['clientTurn' => 3]])]
    #[TestWith([['clientQuote' => 'Preciso de cálculos em lote.']])]
    #[TestWith([['quote' => 'erro a conta quando o cliente muda a quantidade']])]
    #[TestWith([['field' => 'source', 'quote' => 'erro a conta']])]
    #[TestWith([['path' => '/topics/actors', 'quote' => 'A artesã usa o sistema']])]
    #[TestWith([['path' => '@summary', 'field' => 'summary', 'quote' => 'O orçamento será recalculado']])]
    public function test_aceite_exige_trechos_literais_da_decisao_e_da_fala_do_cliente(array $override): void
    {
        $id = $this->record($this->synthesis());
        $rating = array_filter($override + self::PURPOSE, static fn ($value) => $value !== null);
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->attempt->review($id, self::SLOT, ['purpose' => $rating]);
        } finally {
            self::assertArrayNotHasKey('ratings', $this->attempt->inspect($id, self::SLOT));
            self::assertSame('incomplete', $this->attempt->report($id)['status']);
        }
    }

    #[TestWith(['coverage.outlook'])]
    #[TestWith(['rawProposal.outlook'])]
    public function test_minimo_declarado_e_parecer_favoravel_nao_compensam_uma_omissao(string $failure): void
    {
        $state = $this->synthesis();
        if ($failure === 'coverage.outlook') {
            unset($state['progress']['/topics/outlook']);
        } else {
            unset($state['result']['rawProposal']['/topics/outlook']);
        }
        $id = $this->record($state);
        $sample = $this->attempt->review($id, self::SLOT, ['purpose' => self::PURPOSE]);
        self::assertTrue($sample['interview']['minimum']);
        self::assertSame(['failures' => [$failure], 'pending' => []], $sample['result']);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }
}
