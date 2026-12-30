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
use FilesystemIterator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use MadHive\KnowledgeLab\BatchReview;
use MadHive\KnowledgeLab\RunStore;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/RunStore.php';
require_once __DIR__.'/../../../tools/knowledge-lab/BatchReview.php';

final class KnowledgeLabBatchTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'model' => 'modelo-atual', 'timeout' => 90];

    private const STATE = [
        'case' => 'livre', 'limit' => 3, 'next' => 'review',
        'cards' => ['/topics/actors' => [
            'id' => 'product.actors', 'title' => 'Atores', 'intent' => 'Identificar as responsabilidades.',
            'question' => 'Quem participa?', 'sufficiency' => ['sufficient' => 'Identifica quem opera e quem decide.'],
        ]],
        'history' => [
            ['role' => 'client', 'text' => 'Quero controlar os empréstimos da biblioteca.'],
            ['role' => 'discovery', 'text' => 'Quem registra os empréstimos?'],
        ],
        'result' => ['reason' => 'stopped', 'changes' => [], 'pending' => ['/topics/actors']],
        'assessment' => ['text' => 'A pergunta foi clara.', 'findings' => [[
            'kind' => 'strength', 'turns' => [1, 2], 'observation' => 'Distingue responsabilidades.',
            'suggestion' => 'Manter esta sondagem.',
        ]]],
        'review' => null, 'memory' => ['nota-reservada'], 'seed' => 'semente-privada',
        'preferences' => ['model' => 'modelo-anterior', 'sharedExecutable' => 'C:/privado/codex.exe'],
        'continuation' => 'sessao-anterior', 'revision' => 'revisao-privada', 'tokens' => 'consumo-privado',
    ];

    private string $directory;

    private RunStore $store;

    private PreparedCall $call;

    protected function setUp(): void
    {
        parent::setUp();
        Crypt::swap(new Encrypter(random_bytes(32), 'aes-256-cbc'));
        $this->directory = sys_get_temp_dir().'/mh-knowledge-batch-'.bin2hex(random_bytes(12));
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

    private function batch(?array $result = null): BatchReview
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects($result ? self::once() : self::never())->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config) use ($result): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                self::assertSame('codex-simulado', $config->executable);
                self::assertSame('modelo-atual', $call->model);
                self::assertSame(HexaService::SPECIALIST, $call->specialistId);
                self::assertSame(HexaService::WORK, $call->workId);
                self::assertNull($call->sessionId);
                $this->call = $call;

                return new BackendResult(json_encode(['summary' => 'Parecer em lote.', 'result' => $result], JSON_THROW_ON_ERROR), 'sessao-hexa');
            });

        return new BatchReview($this->store, $this->app->make(CodexSettings::class), $backend);
    }

    public function test_cinco_entrevistas_geram_uma_consulta_publica_sem_alterar_os_ensaios(): void
    {
        $ids = $before = [];
        foreach (range(1, 5) as $number) {
            $state = self::STATE;
            $state['history'][0]['text'] = "Preciso organizar a biblioteca {$number}.";
            if ($number === 2) {
                $state['next'] = 'ended';
                $state['review'] = ['text' => 'parecer-anterior'];
                $state['result'] = ['reason' => 'completed', 'pending' => [], 'changes' => [
                    '/topics/actors' => ['status' => 'confirmed', 'value' => 'Dois professores.', 'source' => 'Cliente.'],
                ]];
            }
            $ids[] = $id = $this->store->create($state);
            $before[$id] = file_get_contents($this->directory.'/'.$id.'.enc');
        }
        $report = $this->batch(['status' => 'completed', 'outcome' => 'no_change'])->compare($ids, self::CONFIG);
        self::assertSame(['status' => 'completed', 'text' => 'Parecer em lote.'], $report);

        $inputs = $this->call->request->inputs();
        self::assertObjectNotHasProperty('focus', $inputs);
        self::assertObjectNotHasProperty('resources', $inputs);
        self::assertCount(1, $inputs->attachments);
        $content = $inputs->attachments[0]->content;
        self::assertSame(1, substr_count($content, 'product.actors'));
        $data = json_decode($content, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(self::STATE['cards'], $data['cards']);
        self::assertSame(['A', 'B', 'C', 'D', 'E'], array_keys($data['cases']));
        self::assertSame('Preciso organizar a biblioteca 5.', $data['cases']['E']['history'][0]['text']);
        self::assertSame(['turn' => 2] + self::STATE['history'][1], $data['cases']['A']['history'][1]);
        self::assertSame(3, $data['cases']['A']['limit']);
        self::assertSame(self::STATE['assessment'], $data['cases']['A']['assessment']);
        self::assertSame(self::STATE['result'], $data['cases']['A']['result']);
        self::assertSame('Dois professores.', $data['cases']['B']['result']['changes']['/topics/actors']['value']);
        foreach ([...$ids, 'nota-reservada', 'semente-privada', 'parecer-anterior', 'modelo-anterior', 'modelo-atual',
            'codex.exe', 'sessao-anterior', 'revisao-privada', 'consumo-privado'] as $private) {
            self::assertStringNotContainsString($private, $this->call->prompt);
        }
        self::assertCount(5, iterator_to_array(new FilesystemIterator($this->directory)));
        foreach ($before as $id => $contents) {
            self::assertSame($contents, file_get_contents($this->directory.'/'.$id.'.enc'));
        }
    }

    public function test_comparacao_preserva_recortes_por_caso_e_nao_expoe_o_estado_privado(): void
    {
        $ids = [];
        foreach (['desktop', 'console'] as $channel) {
            $path = "/contexts/{$channel}/humanAccess/decisions/multipleUsers";
            $state = self::STATE;
            $state['case'] = 'progressivo';
            $state['timeline'] = [['turn' => 1, 'sent' => [$path]]];
            $state['channelCards'] = [$path => ['path' => $path, 'id' => 'access.multiple-users', 'current' => 'registro interno']];
            $state['result']['observed'] = [$path => false];
            $ids[] = $this->store->create($state);
        }
        $this->batch(['status' => 'completed', 'outcome' => 'no_change'])->compare($ids, self::CONFIG);
        $content = $this->call->request->inputs()->attachments[0]->content;
        $cases = json_decode($content, true, flags: JSON_THROW_ON_ERROR)['cases'];
        foreach (['A' => 'desktop', 'B' => 'console'] as $label => $channel) {
            $path = "/contexts/{$channel}/humanAccess/decisions/multipleUsers";
            self::assertSame([$path], $cases[$label]['timeline'][0]['sent']);
            self::assertSame([$path => false], $cases[$label]['result']['observed']);
            self::assertSame([$path => ['id' => 'access.multiple-users']], $cases[$label]['channelCards']);
        }
        self::assertStringNotContainsString('nota-reservada', $content);
        self::assertStringNotContainsString('registro interno', $content);
    }

    public function test_compara_episodio_e_sondagem_com_entrevista_anterior_sem_cenario(): void
    {
        $before = self::STATE;
        $before['case'] = 'iterativo';
        $before['limit'] = null;
        $before['progress'] = [];
        $before['questions'] = [['path' => '/topics/actors', 'round' => 1, 'turn' => 2, 'dimension' => 'actors']];
        $after = $before;
        $after['scenario'] = [
            'steps' => [['kind' => 'outcome', 'turn' => 1, 'quote' => 'Quero controlar os empréstimos']],
            'probe' => null,
        ];
        $after['questions'][0]['probe'] = [
            'path' => '/topics/actors', 'gap' => 'Quem registra os empréstimos?', 'impact' => 'Identifica o operador.',
        ];
        $ids = [$this->store->create($before), $this->store->create($after)];
        $this->batch(['status' => 'completed', 'outcome' => 'no_change'])->compare($ids, self::CONFIG);
        $content = $this->call->request->inputs()->attachments[0]->content;
        $cases = json_decode($content, true, flags: JSON_THROW_ON_ERROR)['cases'];
        self::assertNull($cases['A']['scenario']);
        self::assertSame($after['scenario'], $cases['B']['scenario']);
        self::assertSame($after['questions'], $cases['B']['questions']);
        self::assertStringNotContainsString('nota-reservada', $content);
    }

    public function test_duas_entrevistas_sem_parecer_individual_nao_disparam_retomada_automatica(): void
    {
        $ids = [$this->store->create(self::STATE), $this->store->create(self::STATE)];
        $report = $this->batch(['status' => 'continue'])->compare($ids, self::CONFIG);
        self::assertSame(['status' => 'continue', 'text' => 'Parecer em lote.'], $report);
    }

    #[TestWith([['a']])]
    #[TestWith([['a', 'a']])]
    #[TestWith([['a', 'b', 'c', 'd', 'e', 'f']])]
    public function test_quantidade_ou_repeticao_invalida_e_recusada_antes_da_leitura(array $ids): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('dois a cinco ensaios distintos');
        $this->batch()->compare($ids, self::CONFIG);
    }

    #[TestWith([['case' => 'erp-acessos']])]
    #[TestWith([['next' => 'assessment']])]
    #[TestWith([['next' => 'ended', 'assessment' => null]])]
    public function test_recusa_caso_dirigido_ou_sem_avaliacao_concluida(array $changes): void
    {
        $ids = [$this->store->create(self::STATE), $this->store->create(array_replace(self::STATE, $changes))];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('caso B exige uma entrevista livre encerrada e avaliada');
        $this->batch()->compare($ids, self::CONFIG);
    }

    public function test_mudanca_no_criterio_de_um_mesmo_cartao_impede_a_comparacao(): void
    {
        $changed = self::STATE;
        $changed['cards']['/topics/actors']['sufficiency']['sufficient'] = 'Descreve as responsabilidades de cada participante.';
        $ids = [$this->store->create(self::STATE), $this->store->create($changed)];
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('mesmo recorte de cartões e critérios');
        $this->batch()->compare($ids, self::CONFIG);
    }
}
