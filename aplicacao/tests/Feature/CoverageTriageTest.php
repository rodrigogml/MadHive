<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use App\Knowledge\Service\HexaService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use FilesystemIterator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\CoverageNote;
use MadHive\KnowledgeLab\CoverageTriage;
use MadHive\KnowledgeLab\RunStore;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/RunStore.php';
require_once __DIR__.'/../../../tools/knowledge-lab/InterviewRounds.php';
require_once __DIR__.'/../../../tools/knowledge-lab/CoverageTriage.php';

final class CoverageTriageTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-da-triagem'];

    private const PATH = '/contexts/painel-reservado/humanText/decisions/rtl';

    private const CRITERIA = [
        'id' => 'language.rtl', 'question' => 'O canal precisa exibir texto da direita para a esquerda?',
        'sufficiency' => ['sufficient' => 'A direção de leitura está definida.'],
        'probes' => ['A equipe lerá mensagens escritas?'],
    ];

    private const NOTE = [
        'quote' => 'apenas dígitos e símbolos', 'candidates' => [self::PATH],
        'decision' => 'Distinguir sinalização numérica de mensagens escritas.',
        'reason' => 'O cartão pressupõe que o canal use texto.',
        'impact' => 'Investigar idiomas em um painel sem texto.',
    ];

    private const COMPLETED = ['status' => 'completed', 'outcome' => 'no_change'];

    private const OPINION = 'Conferir o gatilho antes de investigar idiomas.';

    private string $directory;

    private RunStore $store;

    private PreparedCall $call;

    protected function setUp(): void
    {
        parent::setUp();
        Crypt::swap(new Encrypter(random_bytes(32), 'aes-256-cbc'));
        $this->directory = sys_get_temp_dir().'/mh-coverage-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
        $this->store = new RunStore($this->directory);
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
    }

    protected function tearDown(): void
    {
        try {
            foreach (new FilesystemIterator($this->directory) as $file) {
                unlink($file->getPathname());
            }
            rmdir($this->directory);
        } finally {
            parent::tearDown();
        }
    }

    private function state(): array
    {
        $cards = [
            self::PATH => self::CRITERIA + ['path' => self::PATH, 'current' => ['source' => 'fonte-privada']],
            '/contexts/tela/humanText/decisions/rtl' => self::CRITERIA + ['path' => '/contexts/tela/humanText/decisions/rtl'],
            '/topics/actors' => ['path' => '/topics/actors', 'id' => 'product.actors', 'question' => 'outro-criterio'],
        ];

        return CoverageNote::record([
            'case' => 'iterativo', 'step' => 7, 'next' => 'discovery', 'revision' => 'revisao-local',
            'continuation' => 'pausa-da-flora', 'memory' => ['ficha-privada'], 'seed' => 'semente-privada',
            'history' => [
                ['role' => 'client', 'text' => 'abertura-privada'],
                ['role' => 'discovery', 'text' => 'pergunta-privada'],
                ['role' => 'client', 'text' => 'Preciso de apenas dígitos e símbolos no painel.'],
            ],
        ], $cards, self::NOTE);
    }

    private function triage(array ...$results): CoverageTriage
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($results)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config) use (&$results): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                self::assertSame(HexaService::SPECIALIST, $call->specialistId);
                self::assertSame(HexaService::WORK, $call->workId);
                self::assertNull($call->sessionId);
                $this->call = $call;

                return new BackendResult(json_encode(['summary' => self::OPINION, 'result' => array_shift($results)], JSON_THROW_ON_ERROR), 'sessao-hexa');
            });

        return new CoverageTriage($this->store, $this->app->make(CodexSettings::class), $backend);
    }

    public function test_caixa_preserva_a_entrevista_encerrada_e_guarda_um_unico_parecer_cifrado_por_ocorrencia(): void
    {
        self::assertSame([], $this->store->observations());
        $this->store->create(['case' => 'livre', 'next' => 'ended']);
        $other = $this->store->create($this->state());
        $id = $this->store->create(['next' => 'ended', 'continuation' => null] + $this->state());
        $before = file_get_contents($this->directory.'/'.$id.'.enc');
        $pending = [
            'id' => $id, 'turn' => 3, 'status' => 'pending', 'decision' => self::NOTE['decision'],
            'reason' => self::NOTE['reason'], 'impact' => self::NOTE['impact'],
            'candidates' => ['language.rtl'], 'opinion' => null,
        ];
        self::assertSame([$pending], $this->store->observations($id));

        $triage = $this->triage(self::COMPLETED);
        $opinion = $triage->review($id, 3, preferences: self::CONFIG);
        self::assertSame(['status' => 'completed', 'text' => self::OPINION, 'specialist' => HexaService::SPECIALIST, 'related' => []], $opinion);
        self::assertSame($opinion, $triage->review($id, 3, preferences: self::CONFIG));
        $reopened = new RunStore($this->directory);
        self::assertEqualsCanonicalizing([
            ['id' => $other] + $pending,
            ['status' => 'reviewed', 'opinion' => $opinion] + $pending,
        ], $reopened->observations());
        self::assertSame($before, file_get_contents($this->directory.'/'.$id.'.enc'));
        self::assertStringNotContainsString('abertura-privada', $before);
        $encrypted = file_get_contents($this->directory.'/'.$id.'.coverage.3.enc');
        self::assertStringNotContainsString(self::OPINION, $encrypted);
        self::assertSame($opinion, json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR)['state']);
    }

    public function test_anexo_conserva_os_criterios_sem_caminhos_falas_ou_sessao_da_entrevista(): void
    {
        $state = $this->state();
        $id = $this->store->create($state);
        $this->triage(self::COMPLETED)->review($id, 3, preferences: self::CONFIG);
        self::assertSame($state, $this->store->read($id));
        $inputs = $this->call->request->inputs();
        self::assertObjectNotHasProperty('focus', $inputs);
        self::assertObjectNotHasProperty('revision', $inputs);
        self::assertObjectNotHasProperty('resources', $inputs);
        self::assertCount(1, $inputs->attachments);
        self::assertSame('observacao.json', $inputs->attachments[0]->name);
        $content = $inputs->attachments[0]->content;
        self::assertEquals([
            'origin' => 'simulation', 'work' => 'plan-briefing-round', 'decision' => self::NOTE['decision'],
            'reason' => self::NOTE['reason'], 'impact' => self::NOTE['impact'],
            'active' => ['language.rtl', 'product.actors'], 'candidates' => [self::CRITERIA], 'related' => [],
        ], json_decode($content, true, flags: JSON_THROW_ON_ERROR));
        foreach ([$id, self::NOTE['quote'], 'abertura-privada', 'pergunta-privada', 'ficha-privada', 'semente-privada',
            'fonte-privada', 'outro-criterio', 'pausa-da-flora', 'revisao-local', 'painel-reservado', $state['coverageNotes'][3]['selection']] as $private) {
            self::assertStringNotContainsString($private, $this->call->prompt);
        }
    }

    public function test_comparacao_com_cartao_corporativo_preserva_a_revisao_e_omite_templates(): void
    {
        $id = $this->store->create($this->state());
        $opinion = $this->triage(self::COMPLETED)->review($id, 3, ['language.locales'], self::CONFIG);
        $data = json_decode($this->call->request->inputs()->attachments[0]->content, true, flags: JSON_THROW_ON_ERROR);
        self::assertCount(1, $data['related']);
        $snapshot = $data['related'][0];
        self::assertSame('language.locales', $snapshot['focus']);
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $snapshot['revision']);
        self::assertSame(['language.locales' => $snapshot['revision']], $opinion['related']);
        self::assertNotContains('template', array_column($snapshot['resources'], 'kind'));
        $resources = array_column($snapshot['resources'], 'content', 'id');
        self::assertSame('language.locales', json_decode($resources['language.locales'], true, flags: JSON_THROW_ON_ERROR)['id']);
        self::assertSame([self::CRITERIA], $data['candidates']);
    }

    #[TestWith([['language.locales']])]
    #[TestWith([['language.locales', 'language.rtl']])]
    public function test_parecer_reutilizado_nao_pode_ser_atribuido_a_outro_recorte(array $different): void
    {
        $id = $this->store->create($this->state());
        $triage = $this->triage(self::COMPLETED);
        $related = ['language.locales', 'language.multilingual'];
        $opinion = $triage->review($id, 3, $related, self::CONFIG);
        self::assertSame($opinion, $triage->review($id, 3, array_reverse($related), self::CONFIG));
        self::assertSame($opinion, $triage->review($id, 3, preferences: self::CONFIG));
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Esta fala já foi avaliada com outro recorte.');
        try {
            $triage->review($id, 3, $different, self::CONFIG);
        } finally {
            self::assertSame($opinion, $this->store->observations($id)[0]['opinion']);
        }
    }

    public function test_proposta_formal_em_consulta_sem_revisao_nao_conclui_a_triagem(): void
    {
        $id = $this->store->create($this->state());
        $proposal = ['status' => 'completed', 'outcome' => 'change_proposed', 'outputs' => [
            'revision' => 'indevida', 'changes' => [[
                'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => 'language.rtl',
                'proposal' => 'Alterar a pergunta.', 'rationale' => 'Cobrir símbolos.',
                'evidence' => ['language.rtl'], 'impact' => 'Altera a investigação de idiomas.',
            ]],
        ]];
        $this->expectException(OutputValidationError::class);
        $this->expectExceptionMessage('Uma proposta de curadoria exige evidências e revisão de origem.');
        try {
            $this->triage($proposal)->review($id, 3, ['language.rtl'], self::CONFIG);
        } finally {
            self::assertSame('pending', $this->store->observations($id)[0]['status']);
        }
    }

    public function test_falha_da_hexa_preserva_a_pendencia_para_uma_nova_tentativa(): void
    {
        $id = $this->store->create($this->state());
        $triage = $this->triage(['status' => 'failed', 'reason' => 'Falha temporária.'], self::COMPLETED);
        $failed = $triage->review($id, 3, preferences: self::CONFIG);
        self::assertSame('failed', $failed['status']);
        self::assertSame('Falha temporária.', $failed['text']);
        self::assertSame('pending', $this->store->observations($id)[0]['status']);
        $retry = $triage->review($id, 3, preferences: self::CONFIG);
        self::assertSame('completed', $retry['status']);
        self::assertSame($retry, $this->store->observations($id)[0]['opinion']);
    }

    public function test_em_triagem_a_entrevista_pode_avancar_mas_a_mesma_observacao_nao_pode_ser_processada_duas_vezes(): void
    {
        $id = $this->store->create($this->state());
        $other = new RunStore($this->directory);
        $this->store->reviewNote($id, 3, function () use ($other, $id) {
            $other->update($id, 7, static fn ($state) => ['step' => 8, 'next' => 'client'] + $state);
            try {
                $other->reviewNote($id, 3, fn () => self::fail('Triagem concorrente iniciou.'));
                self::fail('Triagem concorrente aceita.');
            } catch (LogicException $error) {
                self::assertStringContainsString('Já existe uma operação', $error->getMessage());
            }

            return ['status' => 'completed', 'text' => self::OPINION];
        });
        self::assertSame(8, $this->store->read($id)['step']);
        self::assertSame('client', $this->store->read($id)['next']);
        self::assertSame('reviewed', $other->observations($id)[0]['status']);
    }

    #[TestWith(['../', 3, []])]
    #[TestWith(['', 0, []])]
    #[TestWith(['', 2, []])]
    #[TestWith(['', 3, ['inexistente']])]
    #[TestWith(['', 3, ['language.rtl', 'language.rtl']])]
    #[TestWith(['', 3, ['language.rtl', 'language.locales', 'language.multilingual', 'product.actors']])]
    public function test_identificador_fala_ou_comparacao_invalidos_nao_chamam_hexa(string $prefix, int $turn, array $related): void
    {
        $id = $this->store->create($this->state());
        $this->expectException(InvalidArgumentException::class);
        $this->triage()->review($prefix.$id, $turn, $related, self::CONFIG);
    }

    #[TestWith(['iterativo', 'project', 3])]
    #[TestWith(['livre', 'simulation', 3])]
    #[TestWith(['iterativo', 'simulation', 1])]
    public function test_triagem_exige_origem_sintetica_iterativa_e_turno_correspondente(string $case, string $origin, int $turn): void
    {
        $state = $this->state();
        $state['case'] = $case;
        $state['coverageNotes'][3]['origin'] = $origin;
        $state['coverageNotes'][3]['turn'] = $turn;
        $id = $this->store->create($state);
        $this->expectException(InvalidArgumentException::class);
        $this->triage()->review($id, 3, preferences: self::CONFIG);
    }
}
