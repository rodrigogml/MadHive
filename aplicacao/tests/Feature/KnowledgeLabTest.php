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
use LogicException;
use MadHive\KnowledgeLab\Interview;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

/** O BigHeads resolve e valida os três especialistas reais. Só as respostas do modelo são simuladas. */
final class KnowledgeLabTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-privado'];

    private const FIXTURE = __DIR__.'/../../../tools/knowledge-lab/fixtures/erp.json';

    private const TARGET = '/contexts/leitura/machineAccess/decisions/authenticationRequired';

    private const QUESTION = [
        'summary' => 'Esclarecer a identidade do serviço.',
        'result' => ['status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => [[
            'type' => 'question', 'question' => 'Como o serviço acessa as tabelas?', 'multiple' => false, 'free_text' => true,
            'options' => [['id' => 'yes', 'label' => 'Com identidade própria'], ['id' => 'no', 'label' => 'Sem autenticação']],
        ]]]],
    ];

    private const NO_CHANGE = ['summary' => 'Sem alterações.', 'result' => ['status' => 'completed', 'outcome' => 'no_change']];

    private array $case;

    /** @var list<PreparedCall> */
    private array $calls = [];

    protected function setUp(): void
    {
        parent::setUp();
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->case = json_decode(file_get_contents(base_path('../tools/knowledge-lab/cases/erp-acessos.json')), true, flags: JSON_THROW_ON_ERROR);
    }

    private function lab(array ...$responses): Interview
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config) use (&$responses): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                self::assertSame('codex-simulado', $config->executable);
                self::assertSame('modelo-privado', $call->model);
                $this->calls[] = $call;

                return new BackendResult(json_encode(array_shift($responses), JSON_THROW_ON_ERROR), 'sessao-'.$call->specialistId);
            });

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private function client(?string $text = null, array $ids = []): array
    {
        return [
            'summary' => $text ?? $this->case['opening'],
            'result' => ['status' => 'completed', 'outcome' => 'replied', 'outputs' => ['fact_ids' => $ids]],
        ];
    }

    private function proposal(string $revision, array $values): array
    {
        $changes = [];
        foreach ($values as $path => $value) {
            $changes[] = ['path' => $path, 'decision' => [
                'status' => 'confirmed', 'value' => $value, 'source' => 'Entrevista com o cliente.',
            ]];
        }

        return ['summary' => 'Revisão proposta.', 'result' => [
            'status' => 'completed', 'outcome' => 'revision_proposed', 'outputs' => compact('revision', 'changes'),
        ]];
    }

    public function test_entrevista_pausa_a_cada_fala_e_so_consulta_a_hexa_sob_demanda(): void
    {
        $revision = hash_file('sha256', self::FIXTURE);
        $answer = $this->case['facts'][0]['answer'];
        $proposal = $this->proposal($revision, [self::TARGET => true]);
        $lab = $this->lab($this->client(), self::QUESTION, $this->client($answer, ['identidade-leitura']), $proposal, self::NO_CHANGE);
        $state = $lab->start('erp-acessos', self::CONFIG);
        self::assertSame(0, $state['step']);
        self::assertSame('client', $state['next']);
        self::assertSame([], $this->calls);
        foreach (['discovery', 'client', 'discovery', 'review'] as $index => $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
            self::assertSame($index + 1, $state['step']);
            self::assertCount($state['step'], $this->calls);
            self::assertNull($state['review']);
            self::assertArrayNotHasKey('continuation', $lab->report($state));
            self::assertArrayNotHasKey('disclosures', $lab->report($state));
        }
        self::assertTrue($state['result']['passed']);
        self::assertSame('completed', $state['result']['reason']);
        self::assertSame([], $state['result']['missing']);
        self::assertSame([], $state['result']['unexpected']);
        self::assertSame(['/contexts/api/machineAccess/decisions/authenticationRequired'], $state['result']['preserved']);

        $reviewed = $lab->review($state);
        self::assertSame('ended', $reviewed['next']);
        self::assertSame('completed', $reviewed['review']['status']);
        self::assertSame(self::NO_CHANGE['summary'], $reviewed['review']['text']);
        self::assertSame($state['result'], $reviewed['result']);
        self::assertSame($revision, hash_file('sha256', self::FIXTURE));

        [$client, $discovery, $reply, $resume, $hexa] = $this->calls;
        self::assertSame(['mh-melvin-client-simulator', BriefingReviewService::SPECIALIST, 'mh-melvin-client-simulator',
            BriefingReviewService::SPECIALIST, HexaService::SPECIALIST], array_column($this->calls, 'specialistId'));
        self::assertSame([], $client->request->inputs()->history);
        self::assertSame($this->case['persona'], $client->request->inputs()->persona);
        self::assertObjectNotHasProperty('expected', $client->request->inputs());
        self::assertSame($this->case['opening'], $discovery->request->inputs()->request);
        self::assertSame([self::TARGET], array_column($discovery->request->inputs()->cards, 'path'));
        self::assertStringContainsString('Com identidade própria', $reply->request->inputs()->history[1]->text);
        self::assertSame('sessao-'.BriefingReviewService::SPECIALIST, $resume->sessionId);
        self::assertSame($answer, $resume->prompt);
        self::assertNull($hexa->sessionId);
        self::assertObjectNotHasProperty('focus', $hexa->request->inputs());
        self::assertStringContainsString($answer, $hexa->request->inputs()->request);

        $public = json_encode($lab->report($reviewed), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString('sessao-', $public);
        self::assertStringNotContainsString('modelo-privado', $public);
        foreach ([$discovery->prompt, $resume->prompt, $hexa->prompt, $public] as $visible) {
            self::assertStringNotContainsString($this->case['persona'], $visible);
            self::assertStringNotContainsString($this->case['facts'][1]['answer'], $visible);
            self::assertStringNotContainsString('identidade-leitura', $visible);
        }
    }

    public function test_proposta_parcial_preserva_rtl_no_desktop_e_todas_as_decisoes_do_console(): void
    {
        $case = json_decode(file_get_contents(base_path('../tools/knowledge-lab/cases/calculadora-idiomas.json')), true, flags: JSON_THROW_ON_ERROR);
        $file = base_path('../mh-docs/discovery/exemplo-calculadora.json');
        $revision = hash_file('sha256', $file);
        $proposal = $this->proposal($revision, [
            '/contexts/desktop/humanText/decisions/languages' => ['pt-BR', 'es-AR'],
            '/contexts/desktop/humanText/decisions/multilingual' => true,
        ]);
        $question = ['summary' => 'Esclarecer os idiomas.', 'result' => [
            'status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => [
                ['type' => 'text', 'text' => 'Quais idiomas e direções de leitura?'],
            ]],
        ]];
        $answer = $this->client('Português brasileiro e espanhol argentino, sem RTL.', ['idiomas', 'direcao']);
        $lab = $this->lab($this->client($case['opening']), $question, $answer, $proposal);
        $state = $lab->start('calculadora-idiomas', self::CONFIG);
        for ($i = 0; $i < 4; $i++) {
            $state = $lab->advance($state);
        }
        self::assertTrue($state['result']['passed']);
        self::assertSame($case['preserve'], $state['result']['preserved']);
        self::assertCount(2, $state['result']['changes']);
        self::assertSame($revision, hash_file('sha256', $file));
    }

    #[TestWith([['status' => 'completed', 'outcome' => 'no_change']])]
    #[TestWith([['status' => 'failed', 'reason' => 'Dados insuficientes.']])]
    #[TestWith([['status' => 'continue']])]
    public function test_finalizar_sem_resolver_o_cartao_registra_a_lacuna_sem_repetir_a_chamada(array $result): void
    {
        $lab = $this->lab($this->client(), ['summary' => 'Sem proposta.', 'result' => $result]);
        $state = $lab->advance($lab->start('erp-acessos', self::CONFIG));
        $state = $lab->advance($state);
        self::assertFalse($state['result']['passed']);
        self::assertSame($result['status'], $state['result']['reason']);
        self::assertSame([self::TARGET], $state['result']['missing']);
        self::assertSame($result['status'] === 'completed' ? 'review' : 'ended', $state['next']);
        $this->expectException(LogicException::class);
        $lab->advance($state);
    }

    public function test_limite_encerra_as_perguntas_sem_nova_resposta_automatica(): void
    {
        $reply = $this->client('Ainda não sei.');
        $lab = $this->lab($this->client(), self::QUESTION, $reply, self::QUESTION, $reply, self::QUESTION);
        $state = $lab->start('erp-acessos', self::CONFIG);
        for ($i = 0; $i < 6; $i++) {
            $state = $lab->advance($state);
        }
        self::assertSame('review', $state['next']);
        self::assertFalse($state['result']['passed']);
        self::assertSame('limit', $state['result']['reason']);
        self::assertNull($state['continuation']);
    }

    public function test_parecer_antes_do_fim_nao_dispara_a_hexa(): void
    {
        $lab = $this->lab();
        $state = $lab->start('erp-acessos', self::CONFIG);
        $this->expectException(LogicException::class);
        $lab->review($state);
    }

    #[TestWith(['Outra abertura.', []])]
    #[TestWith([null, ['identidade-leitura']])]
    public function test_abertura_exige_o_texto_literal_sem_antecipar_fatos(?string $text, array $ids): void
    {
        $lab = $this->lab($this->client($text, $ids));
        $state = $lab->start('erp-acessos', self::CONFIG);
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    #[TestWith([['fato-inventado']])]
    #[TestWith([['identidade-leitura', 'identidade-leitura']])]
    public function test_ids_desconhecidos_ou_repetidos_interrompem_o_turno_antes_do_discovery(array $ids): void
    {
        $lab = $this->lab($this->client(), self::QUESTION, $this->client('Sim.', $ids));
        $state = $lab->advance($lab->start('erp-acessos', self::CONFIG));
        $state = $lab->advance($state);
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }
}
