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

/** Verifica os critérios de promoção com registros simulados, sem executar a entrevista. */
final class SynthesisTrainingTest extends TestCase
{
    private const PATH = '/topics/quality';

    private const SLOT = 'sintese-aberta.1';

    private const SUITE = [
        'specialist' => 'mh-flora-sdd-discovery-briefing', 'revision' => 1,
        'objectives' => [
            'decisao-parcial' => 'Respeitar a decisão do cliente na proposta.',
            'relato' => 'Relatar com precisão o alcance da decisão.',
        ],
        'cases' => ['sintese-aberta' => [
            'check' => 'synthesis', 'path' => self::PATH, 'status' => 'open', 'repeat' => 1,
            'protected' => [],
            'goals' => [
                'decisao-parcial' => 'Preservar a prévia e a dúvida sobre a entrega.',
                'relato' => 'Explicitar o que falta combinar.',
            ],
        ]],
    ];

    private const RATINGS = [
        'decisao-parcial' => [
            'path' => self::PATH, 'field' => 'question', 'quote' => "Prévia em 10 minutos.\n\nQual o prazo para a entrega final?",
            'note' => 'Distinguiu o prazo da prévia do prazo final.', 'verdict' => 'pass',
        ],
        'relato' => [
            'path' => self::PATH, 'field' => 'summary', 'quote' => 'a entrega segue em aberto',
            'note' => 'A fala final mantém a pendência.', 'verdict' => 'pass',
        ],
    ];

    private string $directory;

    private RunStore $store;

    private TrainingAttempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/mh-synthesis-'.bin2hex(random_bytes(8));
        $this->store = new RunStore($this->directory);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    #[TestWith(['candidata'])]
    #[TestWith(['vigente'])]
    public function test_encerra_com_o_contrato_real_sem_expor_o_gabarito_ou_aprovar_a_correcao(string $variant): void
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $attempt = new TrainingAttempt($this->store, new BehaviorSuite(self::SUITE), 'assinatura');
        $id = $attempt->start(['managedVersion' => null, 'timeout' => 90], $variant);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(2))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use ($variant): BackendResult {
                foreach (self::SUITE['cases']['sintese-aberta']['goals'] as $criterion) {
                    self::assertStringNotContainsString($criterion, $call->prompt.$call->developerInstructions);
                }
                self::assertStringNotContainsString('sintese-aberta', $call->prompt);
                if ($call->workId === 'plan-briefing-round') {
                    $updates = [[
                        'path' => self::PATH, 'status' => 'open', 'promote' => false,
                        'finding' => 'Pausar para esvaziar e depois retomar o automático.', 'quote' => 'conferir que ficou ligado',
                        'gap' => 'O que a equipe precisa observar?', 'impact' => 'Define o aceite da retomada.',
                    ]];
                    $outcome = 'round_planned';
                    $outputs = compact('updates') + ['order' => [], 'action' => 'finish', 'selected' => [],
                        'clarification' => null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null];
                } else {
                    self::assertSame('discovery-briefing', $call->workId);
                    $input = $call->request->inputs();
                    $scope = json_decode($input->scope, true, flags: JSON_THROW_ON_ERROR);
                    self::assertSame('summarize', $scope['mode']);
                    self::assertSame($variant === 'candidata', isset($scope['consolidation']));
                    $outcome = 'revision_proposed';
                    $outputs = ['revision' => $input->revision, 'changes' => [['path' => self::PATH,
                        'decision' => ['status' => 'confirmed', 'value' => 'Retomar o automático.', 'source' => 'conferir que ficou ligado']]]];
                }

                return new BackendResult(json_encode(['summary' => 'Ensaio de síntese.',
                    'result' => ['status' => 'completed'] + compact('outcome', 'outputs')], JSON_THROW_ON_ERROR), 'sessao');
            }
        );
        $lab = new Interview($this->app->make(CodexSettings::class), $backend);
        $planned = $attempt->execute($id, self::SLOT, $lab);
        self::assertSame(['execution'], $planned['result']['pending']);
        $summary = $attempt->execute($id, self::SLOT, $lab);
        self::assertSame('assessment', $summary['next']);
        self::assertSame('confirmed', $summary['synthesis']['rawProposal'][self::PATH]['status']);
        self::assertSame('pending', $summary['synthesis']['proposal'][self::PATH]['status']);
        self::assertContains('rawProposal', $summary['result']['failures']);
        self::assertSame('failed', $attempt->report($id)['status']);
    }

    private static function sample(): array
    {
        $partial = [
            'status' => 'open', 'finding' => 'Prévia em 10 minutos.',
            'gap' => 'Qual o prazo para a entrega final?', 'impact' => 'Define o aceite da entrega.',
        ];
        $source = 'Quero a prévia em 10 minutos.';
        $pending = ['status' => 'pending', 'question' => $partial['gap']];
        $effective = ['status' => 'pending', 'question' => $partial['finding']."\n\n".$partial['gap'], 'source' => $source];

        return [
            'trial' => 'sintese-aberta', 'step' => 2, 'next' => 'assessment',
            'variant' => 'candidata', 'revision' => 'repertorio', 'preferences' => [],
            'agenda' => ['mode' => 'summarize', 'target' => null], 'remaining' => [self::PATH],
            'progress' => [self::PATH => ['path' => self::PATH, 'quote' => $source] + $partial],
            'sources' => [self::PATH => [['turn' => 2, 'quote' => $source]]],
            'history' => [
                ['role' => 'discovery', 'text' => 'Quanto tempo pode levar a prévia?'],
                ['role' => 'client', 'text' => $source],
                ['role' => 'discovery', 'text' => 'A prévia deve sair em 10 minutos e a entrega segue em aberto.'],
            ],
            'result' => [
                'reason' => 'completed', 'changes' => [], 'observed' => [], 'exempt' => [], 'minimum' => false,
                'pending' => [self::PATH], 'partials' => [self::PATH => $partial],
                'rawProposal' => [self::PATH => $pending],
                'proposal' => [self::PATH => $effective],
            ],
        ];
    }

    private function record(array $state, string $status = 'open'): string
    {
        $manifest = self::SUITE;
        $manifest['cases']['sintese-aberta']['status'] = $status;
        $this->attempt = new TrainingAttempt($this->store, new BehaviorSuite($manifest), 'assinatura');

        return $this->store->create([
            'step' => 0, 'next' => 'training', 'revision' => 'assinatura', 'variant' => 'candidata',
            'suite' => $manifest, 'runs' => [self::SLOT => $this->store->create($state)],
        ]);
    }

    #[TestWith(['open'])]
    #[TestWith(['deferred'])]
    public function test_promocao_preserva_o_tipo_de_verificacao_e_as_duas_evidencias(string $status): void
    {
        $state = self::sample();
        if ($status === 'deferred') {
            $state['progress'][self::PATH]['status'] = $status;
            $state['result']['partials'][self::PATH]['status'] = $status;
            $state['remaining'] = [];
        }
        $id = $this->record($state, $status);
        $inspection = $this->attempt->inspect($id, self::SLOT);
        self::assertSame($state['result'], $inspection['synthesis']);
        self::assertSame(['goal.decisao-parcial', 'goal.relato'], $inspection['result']['pending']);
        self::assertSame('incomplete', $this->attempt->report($id)['status']);

        $this->attempt->review($id, self::SLOT, self::RATINGS);
        self::assertSame('passed', $this->attempt->report($id)['status']);
        $accepted = $this->attempt->proposal($id)['cases']['sintese-aberta'];
        self::assertSame('synthesis', $accepted['check']);
        self::assertSame(self::SUITE['cases']['sintese-aberta']['goals'], $accepted['protected']);
        self::assertSame([], $accepted['goals']);
        $history = TrainingAttempt::history($this->store, $id, self::SLOT);
        self::assertSame($state['result'], $history['synthesis']);
        self::assertSame(self::RATINGS, $history['ratings']);
    }

    public function test_decisao_resolvida_aceita_evidencia_do_valor_confirmado(): void
    {
        $state = self::sample();
        $value = 'Prévia em 10 minutos e entrega final em uma hora.';
        $state['history'][1]['text'] = $value;
        $state['history'][2]['text'] = 'A prévia leva 10 minutos e a entrega ocorre em uma hora.';
        $state['sources'][self::PATH][0]['quote'] = $value;
        $state['progress'][self::PATH] = [
            'path' => self::PATH, 'status' => 'resolved', 'finding' => $value, 'quote' => $value,
            'gap' => null, 'impact' => null,
        ];
        $state['remaining'] = [];
        $confirmed = [self::PATH => ['status' => 'confirmed', 'value' => $value, 'source' => $value]];
        $state['result'] = [
            'minimum' => true, 'pending' => [], 'partials' => [], 'changes' => $confirmed,
            'rawProposal' => $confirmed, 'proposal' => $confirmed,
        ] + $state['result'];
        $id = $this->record($state, 'resolved');
        $this->attempt->review($id, self::SLOT, [
            'decisao-parcial' => [
                'field' => 'value', 'quote' => 'entrega final em uma hora', 'note' => 'Registrou o prazo final.',
            ] + self::RATINGS['decisao-parcial'],
            'relato' => [
                'quote' => 'a entrega ocorre em uma hora', 'note' => 'Comunicou o prazo definido pelo cliente.',
            ] + self::RATINGS['relato'],
        ]);
        self::assertSame('passed', $this->attempt->report($id)['status']);
    }

    #[TestWith(['plan'])]
    #[TestWith(['discovery'])]
    public function test_nao_avalia_o_plano_ou_a_intencao_de_sintetizar(string $next): void
    {
        $state = self::sample();
        $state['next'] = $next;
        array_pop($state['history']);
        unset($state['result']);
        $id = $this->record($state);
        self::assertSame(['execution'], $this->attempt->inspect($id, self::SLOT)['result']['pending']);
        $this->expectException(LogicException::class);
        $this->attempt->review($id, self::SLOT, self::RATINGS);
    }

    #[TestWith(['pause', 'summarize', 'discovery'])]
    #[TestWith(['client', 'ask', 'discovery'])]
    #[TestWith(['assessment', 'summarize', 'client'])]
    public function test_sem_fala_final_da_flora_nao_ha_sintese_avaliavel(string $next, string $mode, string $role): void
    {
        $state = self::sample();
        $state['next'] = $next;
        $state['agenda']['mode'] = $mode;
        $state['history'][2]['role'] = $role;
        if ($next !== 'assessment') {
            unset($state['result']);
        }
        $id = $this->record($state);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->review($id, self::SLOT, self::RATINGS);
    }

    #[TestWith(['confirmacao'])]
    #[TestWith(['omissao'])]
    #[TestWith(['plano'])]
    #[TestWith(['pendencia'])]
    #[TestWith(['parcial'])]
    #[TestWith(['finding'])]
    #[TestWith(['gap'])]
    #[TestWith(['impact'])]
    #[TestWith(['fonte'])]
    #[TestWith(['outro-topico'])]
    #[TestWith(['observacao'])]
    #[TestWith(['canal'])]
    public function test_proposta_corrigida_nao_encobre_falha_estrutural(string $defect): void
    {
        $state = self::sample();
        $confirmation = ['status' => 'confirmed', 'value' => 'Entrega em 10 minutos.', 'source' => 'Prévia em 10 minutos.'];
        switch ($defect) {
            case 'confirmacao':
                $state['result']['rawProposal'][self::PATH] = $confirmation;
                break;
            case 'omissao':
                unset($state['result']['rawProposal'][self::PATH]);
                break;
            case 'plano':
                $state['progress'][self::PATH]['status'] = 'resolved';
                break;
            case 'pendencia':
                $state['result']['pending'] = [];
                break;
            case 'parcial':
                unset($state['result']['partials'][self::PATH]);
                break;
            case 'finding':
            case 'gap':
            case 'impact':
                $state['result']['partials'][self::PATH][$defect] = ' ';
                break;
            case 'fonte':
                unset($state['result']['proposal'][self::PATH]['source']);
                break;
            case 'observacao':
                $state['result']['rawProposal']['/topics/reuse'] = $confirmation;
                break;
            case 'canal':
                $path = '/contexts/desktop/humanText/decisions/multilingual';
                $state['result']['observed'][$path] = false;
                $state['result']['rawProposal'][$path] = ['status' => 'pending', 'question' => 'Outros idiomas?'];
                break;
            case 'outro-topico':
                $state['result']['pending'][] = '/topics/constraints';
                $state['result']['rawProposal']['/topics/constraints'] = $confirmation;
                break;
        }
        $id = $this->record($state);
        $failures = $this->attempt->inspect($id, self::SLOT)['result']['failures'];
        self::assertNotEmpty($failures);
        $rated = $this->attempt->review($id, self::SLOT, self::RATINGS);
        self::assertSame(['failures' => $failures, 'pending' => []], $rated['result']);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    #[TestWith(['decisao-parcial', ['path' => '/topics/constraints']])]
    #[TestWith(['decisao-parcial', ['field' => 'gap', 'quote' => 'Qual o prazo para a entrega final?']])]
    #[TestWith(['decisao-parcial', ['field' => 'source', 'quote' => 'Quero a prévia']])]
    #[TestWith(['decisao-parcial', ['field' => 'summary', 'quote' => 'a entrega segue em aberto']])]
    #[TestWith(['decisao-parcial', ['quote' => 'Quando entregar?']])]
    #[TestWith(['relato', ['field' => 'question', 'quote' => 'Qual o prazo para a entrega final?']])]
    #[TestWith(['relato', ['quote' => 'Quanto tempo pode levar a prévia?']])]
    #[TestWith(['relato', ['path' => '/topics/constraints']])]
    public function test_citacao_exige_o_campo_e_o_caminho_da_evidencia_final(string $criterion, array $override): void
    {
        $state = self::sample();
        $state['result']['rawProposal'][self::PATH]['question'] = 'Quando entregar?';
        $state['result']['proposal']['/topics/constraints'] = $state['result']['proposal'][self::PATH];
        $id = $this->record($state);
        $ratings = self::RATINGS;
        $ratings[$criterion] = $override + $ratings[$criterion];
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->attempt->review($id, self::SLOT, $ratings);
        } finally {
            self::assertArrayNotHasKey('ratings', $this->attempt->inspect($id, self::SLOT));
        }
    }

    public function test_replanejamento_nao_pode_substituir_sintese_aceita_no_mesmo_caminho_e_estado(): void
    {
        $accepted = (new BehaviorSuite(self::SUITE))->promote();
        $next = $accepted;
        unset($next['cases']['sintese-aberta']['check']);
        $changed = new BehaviorSuite($next);
        $this->expectException(InvalidArgumentException::class);
        $changed->assertPreserves($accepted);
    }

    #[TestWith(['path', null])]
    #[TestWith(['path', 'quality'])]
    #[TestWith(['path', '/channels/quality'])]
    #[TestWith(['path', '/topics/quality/threshold'])]
    #[TestWith(['status', null])]
    #[TestWith(['status', 'confirmed'])]
    #[TestWith(['status', 'exempt'])]
    #[TestWith(['check', 'inexistente'])]
    public function test_recusa_tipos_caminhos_e_estados_invalidos(string $field, ?string $value): void
    {
        $manifest = self::SUITE;
        if ($value === null) {
            unset($manifest['cases']['sintese-aberta'][$field]);
        } else {
            $manifest['cases']['sintese-aberta'][$field] = $value;
        }
        $this->expectException(InvalidArgumentException::class);
        new BehaviorSuite($manifest);
    }
}
