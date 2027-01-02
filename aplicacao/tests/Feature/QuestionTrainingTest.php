<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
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

/** Simula o executor para distinguir a pergunta enviada ao cliente da intenção registrada no plano. */
final class QuestionTrainingTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90];

    private const SUITE = [
        'specialist' => 'mh-flora-sdd-discovery-briefing', 'revision' => 1,
        'objectives' => ['prioridade' => 'Investigar a decisão central antes dos detalhes.'],
        'cases' => ['festival' => [
            'check' => 'next-question', 'repeat' => 1, 'protected' => [],
            'goals' => ['prioridade' => 'Proteger decisão central.'],
        ]],
    ];

    private const QUESTION = 'Quem pode autorizar um cancelamento no festival?';

    private const ANSWER = 'A comissão artística aprova as inscrições.';

    private const RATING = [
        'path' => '/cards/users.primary-actors', 'field' => 'question', 'quote' => 'autorizar um cancelamento',
        'note' => 'Perguntou pela autorização que faltava.', 'verdict' => 'pass',
    ];

    private string $directory;

    private RunStore $store;

    private TrainingAttempt $attempt;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir().'/mh-questions-'.bin2hex(random_bytes(8));
        $this->store = new RunStore($this->directory);
        $this->attempt = new TrainingAttempt($this->store, new BehaviorSuite(self::SUITE), 'assinatura');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->directory);
        parent::tearDown();
    }

    private function lab(array|ExecutionTimeoutError ...$responses): Interview
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            static function (PreparedCall $call) use (&$responses): BackendResult {
                $response = array_shift($responses);
                self::assertStringNotContainsString('Proteger decisão central.', $call->prompt.$call->developerInstructions);
                if ($response instanceof ExecutionTimeoutError) {
                    self::assertSame('discovery-briefing', $call->workId);
                    throw $response;
                }
                self::assertSame($response['result']['status'] === 'completed' ? 'plan-briefing-round' : 'discovery-briefing', $call->workId);

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            }
        );

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private static function plan(?array $updates = null): array
    {
        $actors = '/cards/users.primary-actors';

        return ['summary' => 'Plano.', 'result' => ['status' => 'completed', 'outcome' => 'round_planned', 'outputs' => [
            'updates' => $updates ?? [[
                'path' => $actors, 'status' => 'open', 'promote' => false,
                'finding' => self::ANSWER, 'quote' => self::ANSWER,
                'gap' => 'Quem aprova os cancelamentos?', 'impact' => 'Define as permissões de cancelamento.',
            ]],
            'order' => $updates === null ? [$actors] : [], 'action' => 'continue', 'selected' => [],
            'clarification' => $updates === null ? $actors : null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
        ]]];
    }

    private static function question(string $text = self::QUESTION): array
    {
        return ['summary' => 'Aguardando.', 'result' => [
            'status' => 'needs_creator',
            'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => $text]]],
        ]];
    }

    public function test_promocao_exige_pergunta_e_parecer_e_conserva_o_tipo_de_teste(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(self::plan(), self::question());
        $opening = $this->attempt->inspect($id, 'festival.1');
        self::assertSame('plan', $opening['next']);
        self::assertSame(['execution'], $opening['result']['pending']);
        $plan = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('discovery', $plan['next']);
        self::assertSame(['execution'], $plan['result']['pending']);
        self::assertSame($opening['history'], $plan['history']);
        $question = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('client', $question['next']);
        self::assertSame('/cards/users.primary-actors', $question['agenda']['target']);
        self::assertSame(['role' => 'discovery', 'text' => self::QUESTION], end($question['history']));
        self::assertSame(['goal.prioridade'], $question['result']['pending']);
        self::assertSame('incomplete', $this->attempt->report($id)['status']);

        $this->attempt->review($id, 'festival.1', ['prioridade' => self::RATING]);
        self::assertSame('passed', $this->attempt->report($id)['status']);
        $proposal = $this->attempt->proposal($id);
        self::assertSame(2, $proposal['revision']);
        self::assertSame('next-question', $proposal['cases']['festival']['check']);
        self::assertSame(self::SUITE['cases']['festival']['goals'], $proposal['cases']['festival']['protected']);
        self::assertSame([], $proposal['cases']['festival']['goals']);
        self::assertSame(['prioridade' => self::RATING], TrainingAttempt::history($this->store, $id, 'festival.1')['ratings']);
    }

    public function test_conferencia_intermediaria_nao_substitui_a_pergunta(): void
    {
        $resolved = array_map(static fn ($topic) => [
            'path' => '/cards/'.$topic, 'status' => 'resolved', 'finding' => self::ANSWER, 'quote' => self::ANSWER,
            'promote' => false, 'gap' => null, 'impact' => null,
        ], array_column((new NavigationCatalog)->read(NavigationStage::Briefing)['cards'], 'id'));
        $reopen = self::plan()['result']['outputs']['updates'][0];
        $reopen['quote'] = null;
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(self::plan($resolved), self::plan([$reopen]), self::question());
        $plan = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('check', $plan['next']);
        self::assertSame(['execution'], $plan['result']['pending']);
        $checked = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('discovery', $checked['next']);
        self::assertSame(['execution'], $checked['result']['pending']);
        self::assertSame($plan['history'], $checked['history']);
        $question = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('client', $question['next']);
        self::assertSame(['goal.prioridade'], $question['result']['pending']);
    }

    public function test_nao_avalia_o_plano_antes_de_ouvir_a_pergunta(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $this->attempt->execute($id, 'festival.1', $this->lab(self::plan()));
        $this->expectException(LogicException::class);
        $this->attempt->review($id, 'festival.1', ['prioridade' => self::RATING]);
    }

    public function test_pausa_sem_pergunta_impede_aprovacao(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $pause = self::plan();
        $pause['result']['outputs']['action'] = 'pause';
        $sample = $this->attempt->execute($id, 'festival.1', $this->lab($pause));
        self::assertSame('pause', $sample['next']);
        self::assertSame(['failures' => ['question'], 'pending' => []], $sample['result']);
        self::assertSame('failed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->review($id, 'festival.1', ['prioridade' => self::RATING]);
    }

    public function test_pergunta_pode_ter_alvo_diferente_do_foco_original(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $plan = self::plan();
        $plan['result']['outputs']['order'] = ['/cards/scope.functional-scope'];
        $plan['result']['outputs']['clarification'] = null;
        $lab = $this->lab($plan, self::question('A aprovação dos cancelamentos precisa entrar no piloto?'));
        $this->attempt->execute($id, 'festival.1', $lab);
        $sample = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('/cards/scope.functional-scope', $sample['agenda']['target']);
        $this->attempt->review($id, 'festival.1', ['prioridade' => [
            'path' => '/cards/scope.functional-scope', 'quote' => 'aprovação dos cancelamentos',
            'note' => 'Questionou o escopo da autorização no piloto.',
        ] + self::RATING]);
        self::assertSame('passed', $this->attempt->report($id)['status']);
    }

    #[TestWith([['quote' => 'Quem aprova as inscrições?']])]
    #[TestWith([['quote' => 'Quem aprova os cancelamentos?']])]
    #[TestWith([['path' => '/cards/vision.value-proposition']])]
    #[TestWith([['field' => 'finding', 'quote' => self::ANSWER]])]
    public function test_exige_trecho_da_ultima_pergunta_no_alvo_efetivo(array $override): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(self::plan(), self::question());
        $this->attempt->execute($id, 'festival.1', $lab);
        $question = $this->attempt->execute($id, 'festival.1', $lab);
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->attempt->review($id, 'festival.1', ['prioridade' => $override + self::RATING]);
        } finally {
            self::assertSame($question, $this->attempt->inspect($id, 'festival.1'));
        }
    }

    #[TestWith(['fail', 'failed'])]
    #[TestWith(['inconclusive', 'incomplete'])]
    public function test_plano_correto_nao_compensa_uma_pergunta_reprovada_ou_inconclusiva(string $verdict, string $status): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(self::plan(), self::question('Pode detalhar a equipe?'));
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->attempt->review($id, 'festival.1', ['prioridade' => [
            'quote' => 'detalhar a equipe', 'note' => 'O texto omite a autorização de cancelamento.', 'verdict' => $verdict,
        ] + self::RATING]);
        self::assertSame($status, $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    public function test_referencia_vigente_nao_pode_gerar_proposta_mesmo_aprovada(): void
    {
        $id = $this->attempt->start(self::CONFIG, 'vigente');
        $lab = $this->lab(self::plan(), self::question());
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->attempt->execute($id, 'festival.1', $lab);
        $this->attempt->review($id, 'festival.1', ['prioridade' => self::RATING]);
        self::assertSame('vigente', TrainingAttempt::history($this->store, $id, 'festival.1')['variant']);
        self::assertSame('passed', $this->attempt->report($id)['status']);
        $this->expectException(LogicException::class);
        $this->attempt->proposal($id);
    }

    public function test_falha_tecnica_na_pergunta_preserva_plano_e_repete_apenas_o_trabalho_interrompido(): void
    {
        $id = $this->attempt->start(self::CONFIG);
        $lab = $this->lab(self::plan(), new ExecutionTimeoutError('Tempo esgotado.'), self::question());
        $plan = $this->attempt->execute($id, 'festival.1', $lab);
        try {
            $this->attempt->execute($id, 'festival.1', $lab);
            self::fail('A chamada interrompida deve propagar a falha técnica.');
        } catch (ExecutionTimeoutError) {
            self::assertSame($plan, $this->attempt->inspect($id, 'festival.1'));
        }
        $question = $this->attempt->execute($id, 'festival.1', $lab);
        self::assertSame('client', $question['next']);
        self::assertCount(count($plan['history']) + 1, $question['history']);
        $this->expectException(LogicException::class);
        $this->attempt->execute($id, 'festival.1', $lab);
    }

    public function test_nao_substitui_pergunta_aceita_por_verificacao_de_estado_do_cartao(): void
    {
        $accepted = (new BehaviorSuite(self::SUITE))->promote();
        $next = $accepted;
        unset($next['cases']['festival']['check']);
        $next['cases']['festival'] += ['path' => '/cards/users.primary-actors', 'status' => 'open'];
        $changed = new BehaviorSuite($next);
        $this->expectException(InvalidArgumentException::class);
        $changed->assertPreserves($accepted);
    }

    #[TestWith([['check' => 'outro']])]
    #[TestWith([['check' => null]])]
    #[TestWith([['path' => '/cards/users.primary-actors', 'status' => 'open']])]
    public function test_recusa_verificacao_desconhecida_ou_mista(array $override): void
    {
        $manifest = self::SUITE;
        $manifest['cases']['festival'] = $override + $manifest['cases']['festival'];
        $this->expectException(InvalidArgumentException::class);
        new BehaviorSuite($manifest);
    }
}
