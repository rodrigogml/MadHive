<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Discovery\Service\BriefingReviewService;
use App\Knowledge\Service\HexaService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Closure;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\Interview;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

/** Exercita a entrevista livre com os contratos reais e respostas locais no transporte do BigHeads. */
final class ExplorationTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-privado'];

    private const OPENING = 'Quero organizar os empréstimos de instrumentos da minha escola.';

    private const NOTE = 'O acervo inclui um fagote emprestado em 2019.';

    private const ANSWER = 'Só os dois professores registram empréstimos.';

    private const NEW_NOTE = 'Os avisos de atraso ainda saem em papel.';

    private const QUESTION = [
        'summary' => 'Esclarecer os responsáveis.',
        'result' => ['status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => [
            ['type' => 'text', 'text' => 'Quem registra os empréstimos?'],
        ]]],
    ];

    private const DECISION = ['status' => 'confirmed', 'value' => 'Dois professores.', 'source' => 'Resposta do cliente.'];

    private const FINDING = [
        'kind' => 'strength', 'turns' => [1, 2],
        'observation' => 'A pergunta distinguiu quem registra de quem toma emprestado.',
        'suggestion' => 'Preservar a pergunta sobre os responsáveis.',
    ];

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
                self::assertSame('codex-simulado', $config->executable);
                $this->calls[] = $call;
                $response = array_shift($responses);
                if ($response instanceof Closure) {
                    $response = $response($call);
                }

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            });

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private function client(string $text = self::OPENING, array $notes = [self::NOTE]): array
    {
        return ['summary' => $text, 'result' => [
            'status' => 'completed', 'outcome' => 'improvised', 'outputs' => ['notes' => $notes],
        ]];
    }

    private function proposal(string $revision): array
    {
        return ['summary' => 'Dois professores responsáveis.', 'result' => [
            'status' => 'completed', 'outcome' => 'revision_proposed', 'outputs' => [
                'revision' => $revision, 'changes' => [['path' => '/topics/actors', 'decision' => self::DECISION]],
            ],
        ]];
    }

    private function assessment(array $turns = [1, 2]): array
    {
        return ['summary' => 'Foi fácil explicar a rotina.', 'result' => [
            'status' => 'completed', 'outcome' => 'assessed',
            'outputs' => ['findings' => [array_replace(self::FINDING, ['turns' => $turns])]],
        ]];
    }

    private function extracted(array $contexts = []): array
    {
        return ['summary' => 'Leitura interna.', 'result' => [
            'status' => 'completed', 'outcome' => 'evidence_extracted', 'outputs' => ['contexts' => $contexts],
        ]];
    }

    public function test_progressao_recalcula_antes_de_perguntar_e_retoma_a_mesma_sessao_com_as_diferencas(): void
    {
        $first = 'A janela mostra os saldos só para mim. O console também imprime os saldos.';
        $second = 'O console agora é só uma integração com login, sem textos para pessoas.';
        $evidence = $this->extracted([
            ['id' => 'desktop', 'active' => true, 'evidence' => 'A janela mostra os saldos só para mim.',
                'facts' => [['branch' => 'humanAccess', 'applies' => true], ['branch' => 'humanText', 'applies' => true]],
                'answers' => [['card' => 'access.multiple-users', 'value' => false]]],
            ['id' => 'console', 'active' => true, 'evidence' => 'O console também imprime os saldos.',
                'facts' => [['branch' => 'humanText', 'applies' => true]], 'answers' => []],
        ]);
        $update = $this->extracted([
            ['id' => 'console', 'active' => true, 'evidence' => $second, 'facts' => [
                ['branch' => 'humanText', 'applies' => false], ['branch' => 'machineAccess', 'applies' => true],
            ], 'answers' => [['card' => 'machine.authentication', 'value' => true]]],
        ]);
        $question = self::QUESTION;
        $question['result']['message_to_creator']['blocks'][0]['text'] = 'Quem recebe o saldo pelo console?';
        $lab = $this->lab(
            $this->client($first), $evidence, $question, $this->client($second), $update,
            fn (PreparedCall $call) => $this->proposal($call->request->inputs()->revision),
            $this->assessment(), ['summary' => 'Preserve a separação.', 'result' => ['status' => 'completed', 'outcome' => 'no_change']],
        );
        $state = $lab->start('progressivo', self::CONFIG, 2);
        foreach (['evidence', 'discovery', 'client', 'evidence', 'discovery', 'assessment'] as $index => $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
            self::assertSame($index + 1, $state['step']);
            if ($index === 2) {
                $pause = $state['continuation'];
            }
            if (in_array($index, [3, 4], true)) {
                self::assertSame($pause, $state['continuation']);
            }
        }
        [, $read, $open, $client, $reread, $resume] = $this->calls;
        self::assertSame('extract-briefing-evidence', $read->workId);
        self::assertNull($read->request->inputs()->question);
        self::assertSame([], $read->request->inputs()->known);
        self::assertSame($first, $read->request->inputs()->statement);
        self::assertSame($first, $open->request->inputs()->request);
        self::assertSame('discovery-briefing', $open->workId);
        self::assertCount(10 + 5 + 3, $open->request->inputs()->cards);
        self::assertSame('Quem recebe o saldo pelo console?', $reread->request->inputs()->question);
        self::assertFalse($reread->request->inputs()->known[0]->answers[0]->value);
        self::assertNull($reread->sessionId);
        self::assertSame('sessao-discovery-briefing', $resume->sessionId);
        self::assertSame($open->executionId, $resume->executionId);
        self::assertSame([$first, 'Quem recebe o saldo pelo console?'], array_column($client->request->inputs()->history, 'text'));
        $envelope = json_decode($resume->prompt, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($second, $envelope['statement']);
        self::assertSame(['machine.authentication'], array_column($envelope['cards'], 'id'));
        self::assertCount(3, $envelope['removed']);
        self::assertContains('/contexts/console/humanText/decisions/rtl', $envelope['removed']);
        self::assertSame('consume', $envelope['cards'][0]['investigationRole']);
        self::assertSame([1, 3], array_column($state['timeline'], 'turn'));
        self::assertCount(4, $state['history']);
        self::assertSame('completed', $state['result']['reason']);
        self::assertSame([
            '/contexts/desktop/humanAccess/decisions/multipleUsers' => false,
            '/contexts/console/machineAccess/decisions/authenticationRequired' => true,
        ], $state['result']['observed']);
        self::assertContains('/contexts/desktop/humanText/decisions/rtl', $state['result']['pending']);
        self::assertNotContains('/contexts/console/humanText/decisions/rtl', $state['result']['pending']);
        self::assertNotContains('/contexts/desktop/humanAccess/decisions/multipleUsers', $state['result']['pending']);
        $reviewed = $lab->review($lab->assess($state));
        self::assertStringContainsString('timeline', $this->calls[7]->prompt);
        self::assertSame($state['timeline'], $lab->report($reviewed)['timeline']);
        foreach ([$read, $open, $reread, $resume, $this->calls[7]] as $call) {
            self::assertStringNotContainsString(self::NOTE, $call->prompt);
            self::assertStringNotContainsString($state['seed'], $call->prompt);
        }
        self::assertStringNotContainsString('Leitura interna.', json_encode($lab->report($reviewed), JSON_THROW_ON_ERROR));
    }

    public function test_leitura_interna_nao_gasta_pergunta_e_um_erro_nao_avanca_o_passo(): void
    {
        $lab = $this->lab($this->client(), self::QUESTION, $this->extracted(), self::QUESTION);
        $state = $lab->advance($lab->start('progressivo', self::CONFIG, 1));
        try {
            $lab->advance($state);
            self::fail('Uma pergunta interna não pode chegar ao cliente.');
        } catch (UnexpectedValueException $e) {
            self::assertStringContainsString('evidências', $e->getMessage());
        }
        $read = $lab->advance($state);
        self::assertCount(1, $read['history']);
        self::assertSame([], $read['timeline'][0]['sent']);
        $done = $lab->advance($read);
        self::assertSame('limit', $done['result']['reason']);
        self::assertNull($done['continuation']);
        self::assertSame('assessment', $done['next']);
    }

    #[TestWith(['retirado'])]
    #[TestWith(['texto-em-booleano'])]
    #[TestWith(['conflito'])]
    public function test_rejeita_proposta_incompativel_com_a_ultima_selecao(string $invalid): void
    {
        $entry = ['id' => 'desktop', 'active' => true, 'evidence' => 'Eu acesso sem login.',
            'facts' => [['branch' => 'humanAccess', 'applies' => true]],
            'answers' => [['card' => 'access.authentication', 'value' => false]]];
        $removed = ['id' => 'desktop', 'active' => false, 'evidence' => 'Retire o desktop.', 'facts' => [], 'answers' => []];
        $lab = $this->lab(
            $this->client($entry['evidence']), $this->extracted([$entry]), self::QUESTION,
            $this->client($invalid === 'retirado' ? $removed['evidence'] : 'Vamos concluir.'),
            $this->extracted($invalid === 'retirado' ? [$removed] : []),
            function (PreparedCall $call) use ($invalid): array {
                $response = $this->proposal($call->request->inputs()->revision);
                $change = &$response['result']['outputs']['changes'][0];
                $change['path'] = '/contexts/desktop/humanAccess/decisions/authenticationRequired';
                $change['decision']['value'] = $invalid === 'texto-em-booleano' ? 'sim' : true;

                return $response;
            },
        );
        $state = $lab->start('progressivo', self::CONFIG, 2);
        for ($i = 0; $i < 5; $i++) {
            $state = $lab->advance($state);
        }
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    public function test_cliente_inventa_o_produto_e_avalia_a_entrevista_sem_expor_a_memoria(): void
    {
        $lab = $this->lab(
            $this->client(), self::QUESTION, $this->client(self::ANSWER, [self::NEW_NOTE]),
            fn (PreparedCall $call) => $this->proposal($call->request->inputs()->revision),
            $this->assessment(), ['summary' => 'Manter o cartão.', 'result' => ['status' => 'completed', 'outcome' => 'no_change']],
        );
        $state = $lab->start('livre', self::CONFIG, 3);
        self::assertSame('client', $state['next']);
        self::assertSame([], $this->calls);
        foreach (['discovery', 'client', 'discovery', 'assessment'] as $index => $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
            self::assertCount($index + 1, $this->calls);
            $report = $lab->report($state);
            foreach (['memory', 'seed', 'preferences', 'continuation'] as $private) {
                self::assertArrayNotHasKey($private, $report);
            }
        }
        self::assertSame('completed', $state['result']['reason']);
        self::assertArrayNotHasKey('passed', $state['result']);
        self::assertSame(['/topics/actors' => self::DECISION], $state['result']['changes']);
        self::assertContains('/topics/purpose', $state['result']['pending']);
        self::assertNotContains('/topics/actors', $state['result']['pending']);
        self::assertSame(['client', 'discovery', 'client', 'discovery'], array_column($state['history'], 'role'));
        $assessed = $lab->assess($state);
        self::assertCount(5, $this->calls);
        self::assertSame('review', $assessed['next']);
        self::assertSame($this->assessment()['summary'], $assessed['assessment']['text']);
        self::assertSame([self::FINDING], $assessed['assessment']['findings']);
        $reviewed = $lab->review($assessed);
        self::assertSame('ended', $reviewed['next']);
        self::assertSame($assessed['assessment'], $lab->report($reviewed)['assessment']);

        [$opening, $discovery, $reply, $resume, $assessment, $hexa] = $this->calls;
        self::assertSame(['explore-client', 'discovery-briefing', 'explore-client', 'discovery-briefing',
            'assess-interview', HexaService::WORK], array_column($this->calls, 'workId'));
        $first = $opening->request->inputs();
        self::assertNotEmpty($first->seed);
        self::assertSame([], $first->history);
        self::assertSame([], $first->memory);
        $briefing = $discovery->request->inputs();
        self::assertSame(BriefingReviewService::SPECIALIST, $discovery->specialistId);
        self::assertSame(self::OPENING, $briefing->request);
        self::assertNull($briefing->reference);
        self::assertContains('/topics/actors', array_column($briefing->cards, 'path'));
        $cards = array_column($briefing->cards, null, 'id');
        self::assertSame('decide', $cards['vision.project-purpose']->investigationRole);
        self::assertSame('required', $cards['vision.project-purpose']->requirement);
        self::assertSame('decide', $cards['product.purpose']->investigationRole);
        self::assertSame('observe', $cards['engineering.reuse']->investigationRole);
        self::assertSame('optional', $cards['engineering.reuse']->coverage);
        foreach ($briefing->cards as $card) {
            self::assertStringStartsWith('/topics/', $card->path);
            self::assertSame('pending', $card->current->status);
        }
        self::assertSame($first->seed, $reply->request->inputs()->seed);
        self::assertSame([self::NOTE], $reply->request->inputs()->memory);
        self::assertSame([self::OPENING, 'Quem registra os empréstimos?'], array_column($reply->request->inputs()->history, 'text'));
        foreach ([$opening, $reply, $discovery, $resume] as $call) {
            self::assertObjectNotHasProperty('assessment', $call->request->inputs());
            self::assertObjectNotHasProperty('review', $call->request->inputs());
        }
        self::assertSame('sessao-discovery-briefing', $resume->sessionId);
        self::assertSame(self::ANSWER, $resume->prompt);
        $evaluation = $assessment->request->inputs();
        self::assertSame('completed', $evaluation->reason);
        self::assertSame([self::NOTE, self::NEW_NOTE], $evaluation->memory);
        self::assertSame(array_column($state['history'], 'text'), array_column($evaluation->history, 'text'));
        self::assertNull($assessment->sessionId);
        self::assertNull($hexa->sessionId);
        self::assertStringContainsString(self::FINDING['observation'], $hexa->request->inputs()->request);
        self::assertStringContainsString('product.actors', $hexa->request->inputs()->request);
        self::assertStringContainsString('sufficiency', $hexa->request->inputs()->request);
        self::assertStringContainsString(self::DECISION['value'], $hexa->request->inputs()->request);
        self::assertObjectNotHasProperty('focus', $hexa->request->inputs());
        self::assertObjectNotHasProperty('resources', $hexa->request->inputs());
        $public = json_encode($lab->report($reviewed), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        foreach ([$discovery->prompt, $resume->prompt, $hexa->prompt, $public] as $visible) {
            self::assertStringNotContainsString($first->seed, $visible);
            self::assertStringNotContainsString(self::NOTE, $visible);
            self::assertStringNotContainsString(self::NEW_NOTE, $visible);
        }
    }

    public function test_limite_conta_as_respostas_do_discovery_e_preserva_a_ultima_pergunta(): void
    {
        $answer = $this->client('Não sei.', []);
        $lab = $this->lab($this->client(), self::QUESTION, $answer, self::QUESTION, $answer, self::QUESTION, $this->assessment());
        $state = $lab->start('livre', self::CONFIG, 3);
        for ($i = 0; $i < 6; $i++) {
            $state = $lab->advance($state);
        }
        self::assertSame('assessment', $state['next']);
        self::assertSame('limit', $state['result']['reason']);
        self::assertCount(6, $state['history']);
        self::assertNull($state['continuation']);
        $lab->assess($state);
        self::assertSame('limit', $this->calls[6]->request->inputs()->reason);
    }

    public function test_interromper_e_uma_decisao_local_e_o_cliente_pode_avaliar_a_conversa_parcial(): void
    {
        $lab = $this->lab($this->client(), self::QUESTION, $this->assessment());
        $state = $lab->advance($lab->start('livre', self::CONFIG, 3));
        $state = $lab->advance($state);
        $stopped = $lab->stop($state);
        self::assertSame('assessment', $stopped['next']);
        self::assertSame('stopped', $stopped['result']['reason']);
        self::assertSame($state['history'], $stopped['history']);
        self::assertCount(2, $this->calls);
        $lab->assess($stopped);
        self::assertSame('stopped', $this->calls[2]->request->inputs()->reason);
    }

    #[TestWith([[3]])]
    #[TestWith([[2, 2]])]
    public function test_parecer_rejeita_referencias_a_falas_inexistentes_ou_repetidas(array $turns): void
    {
        $lab = $this->lab($this->client(), self::QUESTION, $this->assessment($turns));
        $state = $lab->advance($lab->start('livre', self::CONFIG, 3));
        $stopped = $lab->stop($lab->advance($state));
        $this->expectException(UnexpectedValueException::class);
        $lab->assess($stopped);
    }

    public function test_abertura_sem_memoria_e_recusada(): void
    {
        $lab = $this->lab($this->client(notes: []));
        $state = $lab->start('livre', self::CONFIG, 3);
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    public function test_proposta_de_outra_revisao_e_recusada(): void
    {
        $lab = $this->lab($this->client(), $this->proposal(str_repeat('f', 64)));
        $state = $lab->advance($lab->start('livre', self::CONFIG, 3));
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    #[TestWith(['canal'])]
    #[TestWith(['duplicada'])]
    #[TestWith(['booleana'])]
    public function test_abertura_aceita_apenas_uma_decisao_textual_por_topico_do_recorte(string $invalid): void
    {
        $lab = $this->lab($this->client(), function (PreparedCall $call) use ($invalid): array {
            $response = $this->proposal($call->request->inputs()->revision);
            $changes = &$response['result']['outputs']['changes'];
            match ($invalid) {
                'canal' => $changes[0]['path'] = '/contexts/desktop/humanText/decisions/languages',
                'duplicada' => $changes[] = $changes[0],
                'booleana' => $changes[0]['decision']['value'] = true,
            };

            return $response;
        });
        $state = $lab->advance($lab->start('livre', self::CONFIG));
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    public function test_interromper_antes_da_primeira_pergunta_encerra_sem_parecer(): void
    {
        $lab = $this->lab($this->client());
        $state = $lab->advance($lab->start('livre', self::CONFIG, 3));
        $stopped = $lab->stop($state);
        self::assertSame('ended', $stopped['next']);
        self::assertNull($stopped['assessment']);
    }

    #[TestWith([0])]
    #[TestWith([11])]
    public function test_limite_invalido_impede_o_inicio(int $limit): void
    {
        $lab = $this->lab();
        $this->expectException(InvalidArgumentException::class);
        $lab->start('livre', self::CONFIG, $limit);
    }

    #[TestWith(['assess'])]
    #[TestWith(['review'])]
    public function test_abertura_isolada_nao_autoriza_parecer(string $action): void
    {
        $lab = $this->lab($this->client());
        $state = $lab->advance($lab->start('livre', self::CONFIG, 3));
        $this->expectException(LogicException::class);
        $lab->{$action}($state);
    }
}
