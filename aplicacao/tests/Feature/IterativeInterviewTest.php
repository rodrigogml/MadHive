<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Knowledge\Service\HexaService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Closure;
use MadHive\KnowledgeLab\CoverageNote;
use MadHive\KnowledgeLab\Interview;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

/** Executa os contratos de Melvin, Flora e Hexa com um transporte em memória. */
final class IterativeInterviewTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-privado'];

    private const OPENING = 'A equipe anota os empréstimos no computador da escola.';

    private const NOTE = 'Ficha reservada de Melvin sobre a diretora.';

    private const OBSERVATION = [
        'quote' => 'anota os empréstimos', 'candidates' => ['/topics/actors'],
        'decision' => 'Separar a responsabilidade pelo registro da custódia.',
        'reason' => 'O recorte distingue quem opera e decide, mas não define a custódia.',
        'impact' => 'A devolução pode depender de um terceiro.',
    ];

    private const QUESTION = 'Quem decide quais mudanças nos empréstimos estão aprovadas?';

    private const ANSWER = 'A diretora aprova tudo. Usamos o computador sem login. Pode concluir por aqui.';

    private const AXIS = '/topics/actors';

    private const FINDING = 'A equipe registra os empréstimos e a diretora aprova as mudanças.';

    /** @var list<PreparedCall> */
    private array $calls = [];

    private function lab(array|Closure ...$responses): Interview
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config) use (&$responses): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                $this->calls[] = $call;
                $response = array_shift($responses);
                if ($response instanceof Closure) {
                    $response = $response($call);
                }

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            });

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private static function completed(string $summary, string $outcome, array $outputs): array
    {
        return ['summary' => $summary, 'result' => ['status' => 'completed', 'outcome' => $outcome, 'outputs' => $outputs]];
    }

    private static function evidence(string $statement, string $card, bool $value): array
    {
        return self::completed('Leitura de acesso humano.', 'evidence_extracted', ['contexts' => [[
            'id' => 'escola', 'active' => true, 'evidence' => $statement,
            'facts' => [['branch' => 'humanAccess', 'applies' => true]],
            'answers' => [compact('card', 'value')],
        ]]]);
    }

    private static function plan(bool $answered): array
    {
        return self::completed('Planejamento interno de atores.', 'round_planned', [
            'updates' => [[
                'path' => self::AXIS, 'status' => $answered ? 'resolved' : 'open', 'promote' => false,
                'finding' => $answered ? self::FINDING : 'A equipe registra os empréstimos.',
                'quote' => $answered ? 'A diretora aprova tudo.' : self::OPENING,
                'gap' => $answered ? null : 'Falta o decisor.',
                'impact' => $answered ? null : 'Não sabemos quem aprova as mudanças.',
            ]],
            'order' => $answered ? [] : [self::AXIS], 'clarification' => null,
            'action' => $answered ? 'finish' : 'continue', 'selected' => [],
            'coverageNote' => null,
            'scenario' => null, 'urgency' => $answered ? null : [
                'path' => self::AXIS, 'turn' => 1, 'quote' => self::OPENING,
                'impact' => 'Identificar quem pode aprovar a troca da rotina.',
            ],
        ]);
    }

    private static function proposal(PreparedCall $call): array
    {
        return self::completed('A equipe registra e a diretora aprova.', 'revision_proposed', [
            'revision' => $call->request->inputs()->revision,
            'changes' => [['path' => self::AXIS, 'decision' => [
                'status' => 'confirmed', 'value' => self::FINDING, 'source' => 'A equipe e a diretora.',
            ]]],
        ]);
    }

    private function untilQuestion(Interview $lab): array
    {
        $state = $lab->start('iterativo', self::CONFIG);
        foreach (['evidence', 'plan', 'discovery'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertSame(['mode' => 'ask', 'target' => self::AXIS], $state['agenda']);
        self::assertSame('open', $state['progress'][self::AXIS]['status']);
        self::assertSame('Falta o decisor.', $state['progress'][self::AXIS]['gap']);
        self::assertFalse($state['minimum']);
        self::assertSame([], $state['questions']);
        self::assertCount(1, $state['history']);

        return $state;
    }

    #[TestWith([['/topics/actors']])]
    #[TestWith([[]])]
    #[TestWith([['/topics/actors', '/contexts/escola/humanAccess/decisions/authenticationRequired']])]
    public function test_observacao_preserva_recorte_sem_alterar_a_pergunta_ou_chamar_hexa(array $candidates): void
    {
        $plan = self::plan(false);
        $plan['result']['outputs']['coverageNote'] = compact('candidates') + self::OBSERVATION;
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            $plan,
            ['summary' => 'Confirmar o decisor.', 'result' => ['status' => 'needs_creator',
                'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => self::QUESTION]]],
            ]],
        );
        $state = $this->untilQuestion($lab);
        $item = $state['coverageNotes'][1];
        self::assertSame(3, $item['step']);
        self::assertSame(self::OBSERVATION['quote'], $item['quote']);
        self::assertSame($candidates, array_keys($item['candidates']));
        self::assertSame($state['revision'], $item['revision']);
        self::assertContains('product.actors', $item['active']);
        self::assertSame(64, strlen($item['selection']));
        self::assertArrayNotHasKey('coverageWarnings', $state);
        self::assertSame($state['coverageNotes'], $lab->report($state)['coverageNotes']);
        $cards = array_column($state['opening']['cards'], null, 'path') + $state['channelCards'];
        $again = CoverageNote::record($state, $cards, self::OBSERVATION);
        self::assertSame($state['coverageNotes'], $again['coverageNotes']);
        $next = $lab->advance($state);
        self::assertSame('client', $next['next']);
        self::assertSame($state['coverageNotes'], $next['coverageNotes']);
        self::assertSame('discovery-briefing', $this->calls[3]->workId);
        self::assertStringNotContainsString(self::OBSERVATION['reason'], $this->calls[3]->prompt);
    }

    #[TestWith([['quote' => 'A diretora confirmou.']])]
    #[TestWith([['candidates' => ['/topics/actors', '/topics/actors']]])]
    #[TestWith([['candidates' => ['/contexts/escola/humanText/decisions/rtl']]])]
    public function test_aviso_sem_fonte_ou_candidato_valido_fica_fora_da_fila_sem_bloquear_a_entrevista(array $changes): void
    {
        $plan = self::plan(false);
        $plan['result']['outputs']['coverageNote'] = $changes + self::OBSERVATION;
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            $plan,
        );
        $state = $this->untilQuestion($lab);
        self::assertArrayNotHasKey('coverageNotes', $state);
        self::assertNotEmpty($lab->report($state)['coverageWarnings'][1]);
    }

    public function test_replaneja_na_mesma_conversa_e_conserva_lacunas_ao_concluir_a_pedido_do_cliente(): void
    {
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            self::plan(false),
            ['summary' => 'Confirmar o decisor.', 'result' => ['status' => 'needs_creator',
                'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => self::QUESTION]]],
            ]],
            self::completed(self::ANSWER, 'improvised', ['notes' => []]),
            self::evidence('Usamos o computador sem login.', 'access.authentication', false),
            self::plan(true),
            self::proposal(...),
            self::completed('A pergunta ajudou.', 'assessed', ['findings' => [[
                'kind' => 'strength', 'turns' => [2, 3],
                'observation' => 'Ficou claro quem aprova.', 'suggestion' => 'Preservar a distinção dos papéis.',
            ]]]),
            ['summary' => 'A decisão tem fundamento.', 'result' => ['status' => 'completed', 'outcome' => 'no_change']],
        );

        $state = $lab->advance($this->untilQuestion($lab));
        self::assertSame('client', $state['next']);
        self::assertArrayNotHasKey('coverageNotes', $state);
        self::assertNotNull($pause = $state['continuation']);
        foreach (['evidence', 'plan', 'discovery'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
            self::assertSame($pause, $state['continuation']);
        }
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertSame('resolved', $state['progress'][self::AXIS]['status']);
        self::assertCount(1, $state['questions']);
        self::assertSame('product.actors', $state['questions'][0]['dimension']);
        self::assertSame(2, $state['questions'][0]['turn']);
        self::assertSame(self::OPENING, $state['questions'][0]['urgency']['quote']);
        self::assertNull($state['urgency']);

        $state = $lab->advance($state);
        self::assertNull($state['continuation']);
        self::assertSame('assessment', $state['next']);
        self::assertSame('completed', $state['result']['reason']);
        self::assertFalse($state['result']['minimum']);
        self::assertSame(self::FINDING, $state['result']['changes'][self::AXIS]['value']);
        self::assertContains('/topics/purpose', $state['result']['pending']);
        self::assertNotContains(self::AXIS, $state['result']['pending']);
        self::assertFalse($state['result']['observed']['/contexts/escola/humanAccess/decisions/authenticationRequired']);
        self::assertSame([1, 3], array_column($state['timeline'], 'turn'));
        $state = $lab->assess($state);
        self::assertSame('review', $state['next']);
        self::assertSame([2, 3], $state['assessment']['findings'][0]['turns']);
        $state = $lab->review($state);
        self::assertSame('ended', $state['next']);

        self::assertSame([
            'explore-client', 'extract-briefing-evidence', 'plan-briefing-round', 'discovery-briefing',
            'explore-client', 'extract-briefing-evidence', 'plan-briefing-round', 'discovery-briefing',
            'assess-interview', HexaService::WORK,
        ], array_column($this->calls, 'workId'));
        [, $extract, $plan, $ask, $client, $update, $replan, $resume, $assess, $hexa] = $this->calls;
        self::assertNull($plan->request->inputs()->focus);
        self::assertSame(self::AXIS, $replan->request->inputs()->focus);
        self::assertSame(self::QUESTION, $update->request->inputs()->question);
        self::assertObjectNotHasProperty('opening', $extract->request->inputs());
        self::assertObjectNotHasProperty('focus', $update->request->inputs());
        self::assertSame(self::OPENING, $update->request->inputs()->opening);
        $scope = json_decode($ask->request->inputs()->scope, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($state['questions'][0]['urgency'], $scope['urgency']);
        self::assertSame([self::OPENING, self::QUESTION], array_column($client->request->inputs()->history, 'text'));
        self::assertSame([self::NOTE], $client->request->inputs()->memory);
        self::assertSame([self::NOTE], $assess->request->inputs()->memory);
        self::assertSame(array_column($state['history'], 'text'), array_column($assess->request->inputs()->history, 'text'));
        self::assertSame($ask->executionId, $resume->executionId);
        self::assertSame('sessao-discovery-briefing', $resume->sessionId);
        $payload = json_decode($resume->prompt, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(self::ANSWER, $payload['statement']);
        self::assertSame('summarize', $payload['mode']);
        self::assertNull($payload['urgency']);
        self::assertFalse($payload['minimum']);
        $public = json_encode($lab->report($state), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([$extract->prompt, $plan->prompt, $ask->prompt, $update->prompt, $replan->prompt, $resume->prompt, $hexa->prompt, $public] as $visible) {
            self::assertStringNotContainsString(self::NOTE, $visible);
            self::assertStringNotContainsString($state['seed'], $visible);
        }
        self::assertStringNotContainsString('Planejamento interno de atores.', $public);
    }

    public function test_leitura_da_resposta_recebe_o_canal_da_pergunta_quando_existe_um_alvo_ativo(): void
    {
        $path = '/contexts/escola/humanAccess/decisions/authenticationRequired';
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            self::evidence('Usamos o computador sem login.', 'access.authentication', false),
        );
        $state = $lab->advance($lab->advance($lab->start('iterativo', self::CONFIG)));
        self::assertArrayHasKey($path, $state['channelCards']);
        $state['agenda'] = ['mode' => 'ask', 'target' => $path];
        $state['history'][] = ['role' => 'discovery', 'text' => 'A equipe precisa se identificar?'];
        $state['history'][] = ['role' => 'client', 'text' => self::ANSWER];
        $state['next'] = 'evidence';
        $state = $lab->advance($state);

        $inputs = $this->calls[2]->request->inputs();
        self::assertSame($path, $inputs->focus);
        self::assertSame(self::OPENING, $inputs->opening);
        self::assertSame(self::ANSWER, $inputs->statement);
        self::assertFalse($state['channelCards'][$path]['current']['value']);
        self::assertStringNotContainsString(self::NOTE, $this->calls[2]->prompt);
    }

    #[TestWith([3])]
    #[TestWith([4])]
    public function test_entrevista_anterior_reabre_com_as_falas_publicas_em_uma_nova_sessao_da_flora(int $version): void
    {
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            self::plan(false),
            ['summary' => 'Confirmar o decisor.', 'result' => ['status' => 'needs_creator',
                'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => self::QUESTION]]],
            ]],
            self::completed(self::ANSWER, 'improvised', ['notes' => []]),
            self::evidence('Usamos o computador sem login.', 'access.authentication', false),
            self::plan(true),
            self::proposal(...),
        );
        $state = $lab->advance($this->untilQuestion($lab));
        $pause = json_decode($state['continuation'], true, flags: JSON_THROW_ON_ERROR);
        $pause['specialist_version'] = $version;
        $state['continuation'] = json_encode($pause, JSON_THROW_ON_ERROR);
        if ($version === 3) {
            unset($state['urgency'], $state['questions'][0]['urgency']);
        }
        foreach (['evidence', 'plan', 'discovery', 'assessment'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        $fresh = $this->calls[7];
        self::assertNotSame($this->calls[3]->executionId, $fresh->executionId);
        self::assertNull($fresh->sessionId);
        $scope = json_decode($fresh->request->inputs()->scope, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame([self::OPENING, self::QUESTION, self::ANSWER], array_column($scope['history'], 'text'));
        self::assertStringNotContainsString(self::NOTE, $fresh->prompt);
        self::assertStringNotContainsString($state['seed'], $fresh->prompt);
        self::assertCount(1, $state['questions']);
        self::assertSame(self::FINDING, $state['result']['changes'][self::AXIS]['value']);
    }

    public function test_sintese_prematura_nao_substitui_uma_pergunta_planejada(): void
    {
        $lab = $this->lab(
            self::completed(self::OPENING, 'improvised', ['notes' => [self::NOTE]]),
            self::evidence(self::OPENING, 'access.multiple-users', true),
            self::plan(false),
            self::proposal(...),
        );
        $state = $this->untilQuestion($lab);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('pausa válida');
        $lab->advance($state);
    }

    public function test_sondagem_do_cenario_tem_precedencia_e_a_resposta_chega_a_sintese_com_a_fonte_correta(): void
    {
        $opening = 'Quando muda a sala de uma oficina, a recepção anota o aviso na planilha.';
        $question = 'Ao assumir o balcão, como a equipe precisa reconhecer o que mudou?';
        $outcome = 'Basta ver a sala atual e as tarefas pendentes, sem o histórico.';
        $answer = $outcome.' Pode concluir por aqui.';
        $path = '/topics/priorities';
        $steps = [
            ['kind' => 'trigger', 'turn' => 1, 'quote' => 'Quando muda a sala de uma oficina'],
            ['kind' => 'actor', 'turn' => 1, 'quote' => 'a recepção'],
            ['kind' => 'action', 'turn' => 1, 'quote' => 'anota o aviso na planilha'],
        ];
        $probe = [
            'path' => $path, 'gap' => 'O que a equipe precisa ver ao assumir o balcão?',
            'impact' => 'A entrega pode exigir um quadro atual ou o histórico por turno.',
        ];
        $initial = compact('steps', 'probe');
        $updated = [
            'steps' => [...$steps, ['kind' => 'outcome', 'turn' => 3, 'quote' => $outcome]],
            'probe' => null,
        ];
        $evidence = self::completed('Sem canais adicionais.', 'evidence_extracted', ['contexts' => []]);
        $lab = $this->lab(
            self::completed($opening, 'improvised', ['notes' => [self::NOTE]]),
            $evidence,
            self::completed('A passagem de turno precisa de esclarecimento.', 'round_planned', [
                'updates' => [$probe + ['status' => 'open', 'finding' => 'A recepção registra o aviso.',
                    'quote' => $opening, 'promote' => false]],
                'order' => [self::AXIS, $path], 'clarification' => null, 'action' => 'continue',
                'selected' => [], 'scenario' => $initial, 'urgency' => null, 'coverageNote' => null,
            ]),
            ['summary' => 'Esclarecer a entrega.', 'result' => ['status' => 'needs_creator',
                'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => $question]]],
            ]],
            self::completed($answer, 'improvised', ['notes' => []]),
            $evidence,
            self::completed('O quadro atual é suficiente.', 'round_planned', [
                'updates' => [['path' => $path, 'status' => 'resolved', 'finding' => $outcome,
                    'quote' => $outcome, 'promote' => false, 'gap' => null, 'impact' => null]],
                'order' => [self::AXIS], 'clarification' => null, 'action' => 'finish',
                'selected' => [], 'scenario' => $updated, 'urgency' => null, 'coverageNote' => null,
            ]),
            static fn (PreparedCall $call) => self::completed($outcome, 'revision_proposed', [
                'revision' => $call->request->inputs()->revision,
                'changes' => [['path' => $path, 'decision' => [
                    'status' => 'confirmed', 'value' => $outcome, 'source' => $outcome,
                ]]],
            ]),
        );

        $state = $lab->start('iterativo', self::CONFIG);
        foreach (['evidence', 'plan', 'discovery', 'client', 'evidence', 'plan', 'discovery', 'assessment'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }

        [, , , $ask, $client, , $replan, $resume] = $this->calls;
        $scope = json_decode($ask->request->inputs()->scope, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('ask', $scope['mode']);
        self::assertSame($path, $scope['target']);
        self::assertSame($initial, $scope['scenario']);
        self::assertSame([$path], array_column($state['questions'], 'path'));
        self::assertSame($probe, $state['questions'][0]['probe']);
        self::assertSame([$opening, $question], array_column($client->request->inputs()->history, 'text'));
        self::assertSame($path, $replan->request->inputs()->focus);
        $context = json_decode($replan->request->inputs()->context, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('plan', $context['signal']);
        self::assertSame($initial, $context['scenario']);
        self::assertSame($ask->executionId, $resume->executionId);
        self::assertSame('sessao-discovery-briefing', $resume->sessionId);
        $summary = json_decode($resume->prompt, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame('summarize', $summary['mode']);
        self::assertSame($answer, $summary['statement']);
        self::assertSame($updated, $summary['scenario']);
        $report = $lab->report($state);
        self::assertSame($updated, $report['scenario']);
        self::assertSame($outcome, $report['result']['changes'][$path]['value']);
        self::assertContains(self::AXIS, $report['result']['pending']);
        self::assertFalse($report['result']['minimum']);
        foreach ([$ask->prompt, $replan->prompt, $resume->prompt, json_encode($report, JSON_THROW_ON_ERROR)] as $visible) {
            self::assertStringNotContainsString(self::NOTE, $visible);
            self::assertStringNotContainsString($state['seed'], $visible);
        }
    }

    public function test_a_funcao_do_projeto_em_aberto_impede_atingir_o_minimo_mesmo_com_o_proposito_anterior_resolvido(): void
    {
        $opening = 'Eu mesma uso e aprovo. Preciso ganhar tempo no trabalho. Quero só um aplicativo local para celular, rápido e sem integrações. Precisa funcionar sem internet.';
        $updates = array_map(static fn ($path) => [
            'path' => $path, 'status' => 'resolved', 'promote' => false, 'finding' => $opening,
            'quote' => $opening, 'gap' => null, 'impact' => null,
        ], ['/topics/purpose', '/topics/actors', '/topics/priorities', '/topics/constraints',
            '/topics/channels', '/topics/quality', '/topics/technicalContext']);
        $lab = $this->lab(
            self::completed($opening, 'improvised', ['notes' => [self::NOTE]]),
            self::completed('Sem canais adicionais.', 'evidence_extracted', ['contexts' => []]),
            self::completed('Plano.', 'round_planned', [
                'updates' => $updates, 'action' => 'continue', 'selected' => [], 'order' => [],
                'clarification' => null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ])
        );
        $state = $lab->start(preferences: self::CONFIG);
        for ($step = 1; $step <= 3; $step++) {
            $state = $lab->advance($state);
        }
        self::assertFalse($state['minimum']);
        self::assertSame(['/topics/projectPurpose'], $state['remaining']);
        self::assertSame(['mode' => 'ask', 'target' => '/topics/projectPurpose'], $state['agenda']);
    }

    public function test_minimo_permite_escolher_aprofundamento_sem_gastar_pergunta_com_oferta_ou_reuso(): void
    {
        $opening = 'Eu mesma aprovo e uso um script local para conferir totais sem internet, sem integrações nem outras entregas. Preciso de totais exatos.';
        $choice = 'Quero detalhar a evolução.';
        $answer = 'Daqui a seis meses vou conferir arquivos de outra loja.';
        $plan = static function (array $paths, string $quote, string $action = 'continue', array $selected = []) {
            $updates = array_map(static fn ($path) => [
                'path' => $path, 'status' => 'resolved', 'promote' => false, 'finding' => $quote,
                'quote' => $quote, 'gap' => null, 'impact' => null,
            ], $paths);

            return self::completed('Plano.', 'round_planned', compact('updates', 'action', 'selected') + [
                'order' => [], 'clarification' => null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ]);
        };
        $say = static fn ($text) => self::completed($text, 'improvised', ['notes' => $text === $opening ? [self::NOTE] : []]);
        $ask = static fn ($text) => ['summary' => 'Aguardando.', 'result' => ['status' => 'needs_creator',
            'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => $text]]]]];
        $evidence = self::completed('Sem canais adicionais.', 'evidence_extracted', ['contexts' => []]);
        $lab = $this->lab(
            $say($opening), $evidence,
            $plan(['/topics/purpose', '/topics/projectPurpose', '/topics/actors', '/topics/priorities', '/topics/constraints',
                '/topics/channels', '/topics/quality', '/topics/technicalContext'], $opening),
            $plan([], $opening),
            $ask('Quer detalhar a evolução ou concluir?'),
            $say($choice), $evidence, $plan([], $choice, 'select', ['/topics/outlook']),
            $ask('Que mudanças prevê no próximo semestre?'),
            $say($answer), $evidence, $plan(['/topics/outlook'], $answer),
            static fn (PreparedCall $call) => self::completed('O script também deverá evoluir para a outra loja.', 'revision_proposed', [
                'revision' => $call->request->inputs()->revision,
                'changes' => [['path' => '/topics/outlook', 'decision' => [
                    'status' => 'confirmed', 'value' => $answer, 'source' => $answer,
                ]]],
            ])
        );
        $state = $lab->start(preferences: self::CONFIG);
        for ($step = 1; $step <= 13; $step++) {
            $state = $lab->advance($state);
            if ($step === 3) {
                self::assertSame('check', $state['next']);
            }
            if ($step === 4) {
                $context = json_decode($this->calls[3]->request->inputs()->context, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame('check', $context['signal']);
                self::assertSame($state['scenario'], $context['scenario']);
                self::assertTrue($state['minimum']);
                self::assertSame('offer', $state['agenda']['mode']);
                self::assertSame(['/topics/outlook'], $state['offered']);
            }
            if ($step === 8) {
                self::assertSame(['mode' => 'ask', 'target' => '/topics/outlook'], $state['agenda']);
                self::assertSame([], $state['questions']);
            }
        }
        self::assertSame('assessment', $state['next']);
        self::assertCount(1, $state['questions']);
        self::assertSame([], $state['result']['pending']);
        self::assertCount(9, $state['result']['changes']);
        self::assertSame($opening, $state['result']['changes']['/topics/projectPurpose']['value']);
        self::assertTrue($state['result']['minimum']);
        self::assertSame($answer, $state['result']['changes']['/topics/outlook']['value']);
    }
}
