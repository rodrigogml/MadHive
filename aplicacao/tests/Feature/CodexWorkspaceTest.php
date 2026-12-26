<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Installer\WindowsCodexPackage;
use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexInstaller;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class CodexWorkspaceTest extends AuthenticatedPilotTestCase
{
    private const CONFIG = '/api/codex';

    private const SYSTEM = 'C:/Codex CLI/codex.exe';

    private const CHOICES = ['model' => 'modelo-teste', 'effort' => 'low', 'timeout' => 80];

    private const DEFAULTS = self::CHOICES + [
        'serviceTier' => null, 'showComments' => false, 'reasoningSummary' => 'none', 'showExecution' => false,
    ];

    private const CUSTOM = self::CHOICES + [
        'serviceTier' => 'priority', 'showComments' => true, 'reasoningSummary' => 'concise', 'showExecution' => true,
    ];

    private ?string $defaultModel = null;

    private string $systemVersion = '1.0.0';

    private string $systemPath = self::SYSTEM;

    private ?string $originalPath = null;

    protected function setUp(): void
    {
        parent::setUp();
        Process::fake()->preventStrayProcesses();
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('version')->willReturnCallback(fn () => $this->systemVersion);
        $probe->method('systemExecutable')->willReturnCallback(fn () => $this->systemPath);
        $probe->method('originalExecutable')->willReturnCallback(fn () => $this->originalPath);
        $probe->method('sharedExecutables')->willReturnCallback(fn () => [$this->systemPath]);
        $probe->method('sharedExecutable')->willReturnCallback(fn (string $path) => $path === $this->systemPath ? $path : null);
        $probe->method('inspect')->willReturnCallback(fn (?string $path) => [
            'version' => $path === $this->systemPath ? $this->systemVersion : ($path ? file_get_contents($path) : null),
            'authenticated' => true,
            'defaultModel' => $this->defaultModel,
            'models' => [[
                'id' => 'modelo-teste', 'efforts' => ['low', 'medium'], 'defaultEffort' => 'medium', 'label' => 'Modelo',
                'serviceTiers' => [['id' => 'priority', 'label' => 'Fast']],
            ]],
        ]);
        $this->app->instance(CodexDiagnostics::class, $probe);
        $package = $this->createStub(WindowsCodexPackage::class);
        $package->method('npm')->willReturnCallback(static function (array $arguments): string {
            self::assertSame('view', $arguments[0], 'Consultar uma atualização não deve instalar outra cópia.');

            return '"1.1.0"';
        });
        $this->app->instance(CodexInstaller::class, new CodexInstaller($package, Storage::fake('versions')->path('')));
    }

    #[TestWith(['192.0.2.20', 'https://madhive.example.test'])]
    #[TestWith(['2001:db8::20', 'http://[2001:db8::10]:8787'])]
    public function test_usuario_autenticado_configura_executor_e_envia_ao_discovery(string $client, string $server): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $client]);
        $headers = ['Origin' => $server];
        $config = $server.self::CONFIG;
        $this->getJson($config)->assertOk()->assertJsonPath('ready', true);
        $this->getJson($config.'/release')->assertOk()->assertJsonPath('version', '1.1.0');
        $this->postJson($config.'/install', ['version' => 'inválida'], $headers)->assertUnprocessable();
        $this->postJson($config.'/system', [], $headers)->assertOk();
        $this->postJson($config, self::CHOICES, $headers)->assertOk()->assertJsonPath('settings', self::DEFAULTS);

        $this->getJson($server.'/api/workspace')->assertOk()->assertJsonMissingPath('executable');
        $workspace = $this->getJson($server.'/api/discovery/workspace')->assertOk()->assertJsonPath('transport', 'codex');
        $id = (string) Str::uuid();
        $conversation = $server.'/api/discovery/conversations/'.$id;
        $this->postJson($conversation.'/messages', [
            'clientMessageId' => (string) Str::uuid(),
            'text' => 'Revisar idiomas.',
            'revision' => $workspace->json('revision'),
        ], $headers)->assertAccepted();
        $this->getJson($conversation)->assertOk()->assertJsonPath('state', 'queued');
        $this->assertDatabaseHas('turns', ['conversation_id' => $id, 'transport' => 'codex']);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_executor_recusa_formulario_e_json_enviado_por_outro_site(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20']);
        $server = 'https://madhive.example.test';
        $this->post($server.self::CONFIG, self::CHOICES, ['Origin' => $server])->assertUnsupportedMediaType();
        $this->postJson($server.self::CONFIG, self::CHOICES, ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->assertDatabaseCount('codex_preferences', 0);
    }

    #[TestWith(['127.0.0.1'])]
    #[TestWith(['::1'])]
    public function test_selecao_por_tunel_https_local_preserva_a_origem_publica(string $proxy): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $proxy]);
        $url = 'http://madhive.example.test'.self::CONFIG.'/system';
        $headers = ['Origin' => 'https://madhive.example.test', 'X-Forwarded-Proto' => 'https'];
        $this->postJson($url, ['executable' => self::SYSTEM], $headers)
            ->assertOk()->assertJsonPath('sharedExecutable', self::SYSTEM);
        $this->postJson($url, [], ['Origin' => 'https://externo.invalid'] + $headers)->assertForbidden();
    }

    public function test_cliente_direto_nao_pode_reescrever_o_protocolo_da_origem(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.20']);
        $this->postJson('http://madhive.example.test'.self::CONFIG.'/system', [], [
            'Origin' => 'https://madhive.example.test', 'X-Forwarded-Proto' => 'https',
        ])->assertForbidden();
    }

    public function test_configuracao_preserva_apenas_preferencias_validadas(): void
    {
        $this->getJson(self::CONFIG)->assertOk()->assertJsonPath('ready', true)->assertJsonPath('settings.timeout', 120);
        $this->postJson(self::CONFIG, self::CHOICES + ['executable' => 'outro.exe', 'managed_version' => '1.3.0'])
            ->assertOk()->assertJsonPath('settings', self::DEFAULTS);
        $this->getJson(self::CONFIG)->assertJsonPath('settings', self::DEFAULTS)->assertJsonPath('source', 'path');
        $this->postJson(self::CONFIG.'/system')->assertOk()->assertJsonPath('managedVersion', null);
        $this->postJson(self::CONFIG, ['model' => null, 'effort' => null, 'timeout' => 15])
            ->assertOk()->assertJsonPath('settings.model', null);
    }

    public function test_padrao_global_aceita_os_niveis_do_modelo_implicito_e_preserva_opcoes_omitidas(): void
    {
        $this->defaultModel = 'modelo-teste';
        $choices = ['model' => null] + self::CUSTOM;
        $this->postJson(self::CONFIG, $choices)->assertOk()->assertJsonPath('settings', $choices);
        $this->assertDatabaseHas('codex_preferences', ['specialist' => '*', 'model' => null, 'service_tier' => 'priority']);
        $this->postJson(self::CONFIG, ['model' => null, 'effort' => 'medium'])->assertOk();
        $this->getJson(self::CONFIG)->assertOk()->assertJsonPath('settings', array_replace($choices, ['effort' => 'medium']))
            ->assertJsonPath('workspace', dirname(base_path()).DIRECTORY_SEPARATOR.'Work');
        $this->defaultModel = null;
        $this->getJson(self::CONFIG)->assertOk()->assertJsonPath('ready', false);
        $this->postJson(self::CONFIG, self::DEFAULTS)->assertOk()->assertJsonPath('ready', true);
    }

    public static function invalid(): iterable
    {
        yield 'velocidade ausente no catálogo' => [['serviceTier' => 'unknown']];
        yield 'resumo desconhecido' => [['reasoningSummary' => 'raw']];
        yield 'resumo nulo' => [['reasoningSummary' => null]];
        yield 'execução em texto' => [['showExecution' => 'true']];
        yield 'comentários em número' => [['showComments' => 1]];
        yield 'modelo inexistente' => [['model' => 'outro']];
        yield 'esforço incompatível' => [['effort' => 'high']];
        yield 'esforço sem modelo' => [['model' => null]];
        yield 'tempo curto' => [['timeout' => 14]];
        yield 'tempo acima do limite' => [['timeout' => 121]];
        yield 'tempo nulo' => [['timeout' => null]];
    }

    #[DataProvider('invalid')]
    public function test_rejeita_preferencias_invalidas(array $changes): void
    {
        $this->postJson(self::CONFIG, $changes + self::CHOICES)->assertUnprocessable();
        $this->assertDatabaseCount('codex_preferences', 0);
    }

    public function test_instalacao_exige_versao_correspondente_e_alteracao_exclusiva(): void
    {
        $this->getJson(self::CONFIG.'/release')->assertOk()->assertJsonPath('version', '1.1.0');
        $this->postJson(self::CONFIG.'/install', ['version' => '../1.1.0'])->assertUnprocessable();
        $this->postJson(self::CONFIG.'/install', ['version' => '1.0.0'])->assertConflict();
        $lock = Cache::lock('codex.preferences', 60);
        $lock->get();
        try {
            $this->postJson(self::CONFIG.'/install', ['version' => '1.1.0'])->assertConflict();
        } finally {
            $lock->release();
        }
        $this->assertDatabaseCount('codex_preferences', 0);
    }

    public function test_consulta_de_atualizacao_recusa_comparar_uma_instalacao_que_ja_mudou(): void
    {
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $headers = ['X-Codex-Installation' => $id];
        $this->getJson(self::CONFIG.'/release', $headers)->assertOk()->assertJsonPath('version', '1.1.0');
        $this->systemPath = 'C:/outro/codex.exe';
        $this->getJson(self::CONFIG.'/release', $headers)->assertConflict();
        Process::assertNothingRan();
    }

    public function test_atualizador_standalone_usa_raiz_e_entrada_da_mesma_instalacao_sem_mudar_o_perfil_da_sessao(): void
    {
        $this->systemPath = 'D:/Codex CLI/packages/standalone/current/bin/codex.exe';
        $this->originalPath = 'C:/binarios/Codex/bin/codex.exe';
        $profile = getenv('CODEX_HOME', true);
        Process::fake(function ($process): int {
            self::assertSame('D:/Codex CLI', $process->environment['CODEX_HOME']);
            self::assertSame('C:/binarios/Codex/bin', $process->environment['CODEX_INSTALL_DIR']);
            self::assertSame('1.1.0', $process->environment['CODEX_RELEASE']);
            $this->systemVersion = '1.1.0';

            return 0;
        });
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $this->postJson(self::CONFIG.'/update', ['installationId' => $id, 'version' => '1.1.0'])
            ->assertOk()->assertJsonPath('executable', $this->systemPath)->assertJsonPath('version', '1.1.0');
        Process::assertRanInOrder([[$this->systemPath, 'update']]);
        self::assertSame($profile, getenv('CODEX_HOME', true));
    }

    public function test_nao_cria_outra_entrada_quando_o_diretorio_do_standalone_nao_pode_ser_confirmado(): void
    {
        $this->systemPath = 'D:/Codex CLI/packages/standalone/current/bin/codex.exe';
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $this->postJson(self::CONFIG.'/update', ['installationId' => $id, 'version' => '1.1.0'])->assertConflict();
        Process::assertNothingRan();
    }

    public function test_falha_de_deteccao_do_atualizador_indica_a_causa_sem_expor_a_saida_privada(): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'Could not detect the Codex installation method. detalhe privado', exitCode: 1));
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $response = $this->postJson(self::CONFIG.'/update', ['installationId' => $id, 'version' => '1.1.0'])
            ->assertStatus(502)->assertDontSee('detalhe privado');
        self::assertStringContainsString('método de instalação', $response->json('message'));
    }

    public function test_atualiza_o_codex_do_sistema_pelo_proprio_executavel_e_preserva_as_preferencias(): void
    {
        Process::fake(function (): int {
            $this->systemVersion = '1.1.0';

            return 0;
        });
        $id = $this->postJson(self::CONFIG, self::CHOICES)->assertOk()->json('installationId');
        $result = $this->postJson(self::CONFIG.'/update', [
            'installationId' => $id, 'version' => '1.1.0', 'executable' => 'C:/outro/codex.exe',
        ])->assertOk()->assertJsonPath('version', '1.1.0')->assertJsonPath('executable', self::SYSTEM)
            ->assertJsonPath('source', 'path')->assertJsonPath('managedVersion', null)
            ->assertJsonPath('settings', self::DEFAULTS);
        self::assertNotSame($id, $result->json('installationId'));
        $this->assertDatabaseHas('codex_preferences', self::CHOICES + ['managed_version' => null]);
        Process::assertRanInOrder([[self::SYSTEM, 'update']]);
    }

    public function test_recusa_versao_esperada_em_outro_executavel_se_o_path_mudar_durante_a_atualizacao(): void
    {
        Process::fake(function (): int {
            $this->systemPath = 'C:/outra-instalacao/codex.exe';
            $this->systemVersion = '1.1.0';

            return 0;
        });
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $this->postJson(self::CONFIG.'/update', ['installationId' => $id, 'version' => '1.1.0'])->assertConflict();
        $this->assertDatabaseCount('codex_preferences', 0);
        Process::assertRanInOrder([[self::SYSTEM, 'update']]);
    }

    #[TestWith([0, 409])]
    #[TestWith([1, 502])]
    public function test_recusa_sucesso_sem_confirmar_a_versao_e_nao_instala_outra_copia(int $exitCode, int $status): void
    {
        Process::fake(fn () => Process::result(errorOutput: 'detalhe privado', exitCode: $exitCode));
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $this->postJson(self::CONFIG.'/update', ['installationId' => $id, 'version' => '1.1.0'])
            ->assertStatus($status)->assertDontSee('detalhe privado');
        $this->getJson(self::CONFIG)->assertJsonPath('installationId', $id)->assertJsonPath('source', 'path');
        $this->assertDatabaseCount('codex_preferences', 0);
        Process::assertRanInOrder([[self::SYSTEM, 'update']]);
    }

    public function test_atualizacao_requer_instalacao_confirmada_versao_mais_recente_e_acesso_exclusivo(): void
    {
        $route = self::CONFIG.'/update';
        $id = $this->getJson(self::CONFIG)->assertOk()->json('installationId');
        $payload = ['installationId' => $id, 'version' => '1.1.0'];
        $this->postJson($route, ['version' => '1.1.0'])->assertUnprocessable();
        $this->postJson($route, ['version' => '../1.1.0'] + $payload)->assertUnprocessable();
        foreach (['0.9.0', '1.0.0', '1.2.0'] as $version) {
            $this->postJson($route, ['version' => $version] + $payload)->assertConflict();
        }
        $lock = Cache::lock('codex.preferences', 60);
        self::assertTrue($lock->get());
        try {
            $this->postJson($route, $payload)->assertConflict();
        } finally {
            $lock->release();
        }
        $this->systemVersion = '1.0.1';
        $this->postJson($route, $payload)->assertConflict();
        $this->assertDatabaseCount('codex_preferences', 0);
        Process::assertNothingRan();
    }

    public function test_progresso_da_atualizacao_compartilhada_expoe_apenas_etapas_e_diagnostico_final(): void
    {
        $before = $this->postJson(self::CONFIG.'/system', ['executable' => self::SYSTEM])->assertOk()->json();
        $result = Process::result(output: 'saída privada', errorOutput: 'detalhe privado');
        // Process::fake() não chama o callback de leitura de um processo síncrono.
        $process = $this->createMock(PendingProcess::class);
        $process->expects(self::once())->method('env')->willReturnSelf();
        $process->expects(self::once())->method('run')->with([self::SYSTEM, 'update'], self::isCallable())
            ->willReturnCallback(function (array $command, callable $output) use ($result) {
                $output('out', 'saída privada. Down');
                $output('out', "loading Codex CLI\nInstalling Codex CLI\n");
                $output('err', 'detalhe privado');
                $this->systemVersion = '1.1.0';

                return $result;
            });
        Process::shouldReceive('timeout')->once()->andReturn($process);

        $events = $this->progress('/update', ['installationId' => $before['installationId'], 'version' => '1.1.0']);
        $current = $this->getJson(self::CONFIG)->assertOk()->assertJsonPath('sharedExecutable', self::SYSTEM)
            ->assertJsonPath('version', '1.1.0')->json();
        self::assertSame([
            ['step' => 'check'], ['step' => 'run'], ['step' => 'download'], ['step' => 'install'],
            ['step' => 'confirm'], ['result' => $current],
        ], $events);
    }

    public function test_progresso_encerrado_com_erro_preserva_a_instalacao_ativa_e_omite_a_saida_do_cli(): void
    {
        Process::fake(fn () => Process::result(output: 'saída privada', errorOutput: 'detalhe privado', exitCode: 1));
        $before = $this->getJson(self::CONFIG)->assertOk()->json();
        $events = $this->progress('/update', ['installationId' => $before['installationId'], 'version' => '1.1.0']);
        $failure = array_pop($events);
        self::assertSame([['step' => 'check'], ['step' => 'run']], $events);
        self::assertSame(['error'], array_keys($failure));
        self::assertStringContainsString('não concluiu', $failure['error']);
        self::assertSame($before, $this->getJson(self::CONFIG)->assertOk()->json());
        Process::assertRanInOrder([[self::SYSTEM, 'update']]);
    }

    public function test_progresso_da_instalacao_termina_com_a_copia_selecionada(): void
    {
        $this->fakePackageRegistry();
        $this->postJson(self::CONFIG, self::CHOICES)->assertOk();
        $events = $this->progress('/install', ['version' => '1.1.0']);
        $current = $this->getJson(self::CONFIG)->assertOk()->assertJsonPath('source', 'managed')
            ->assertJsonPath('managedVersion', '1.1.0')->assertJsonPath('version', '1.1.0')
            ->assertJsonPath('settings', self::DEFAULTS)->json();
        self::assertSame([
            ['step' => 'check'], ['step' => 'download'], ['step' => 'verify'], ['step' => 'install'],
            ['step' => 'activate'], ['result' => $current],
        ], $events);
        Process::assertNothingRan();
    }

    public function test_progresso_recusa_confirmacao_obsoleta_antes_do_download(): void
    {
        $before = $this->getJson(self::CONFIG)->assertOk()->json();
        $events = $this->progress('/install', ['version' => '1.0.0']);
        self::assertSame([
            ['step' => 'check'],
            ['error' => 'A versão disponível mudou. Consulte novamente antes de instalar.'],
        ], $events);
        $this->systemVersion = '1.0.1';
        $events = $this->progress('/update', ['installationId' => $before['installationId'], 'version' => '1.1.0']);
        self::assertSame([
            ['step' => 'check'],
            ['error' => 'A instalação mudou ou está indisponível. Recarregue o painel e tente novamente.'],
        ], $events);
        $this->assertDatabaseCount('codex_preferences', 0);
        Process::assertNothingRan();
    }

    public function test_progresso_com_operacao_em_curso_recusa_o_pedido_sem_iniciar_nenhuma_etapa(): void
    {
        $lock = Cache::lock('codex.preferences', 60);
        self::assertTrue($lock->get());
        try {
            $events = $this->progress('/install', ['version' => '1.1.0']);
            self::assertSame([['error' => 'Outra alteração do Codex está em andamento.']], $events);
            self::assertTrue($lock->isOwnedByCurrentProcess());
        } finally {
            $lock->release();
        }
        $this->assertDatabaseCount('codex_preferences', 0);
        Process::assertNothingRan();
    }

    private function progress(string $route, array $payload): array
    {
        $response = $this->postJson(self::CONFIG.$route, $payload, ['Accept' => 'application/x-ndjson, application/json;q=0.9'])
            ->assertOk()->assertStreamed()->assertHeader('Content-Type', 'application/x-ndjson')
            ->assertHeader('X-Accel-Buffering', 'no');
        $body = $response->streamedContent();
        self::assertStringEndsWith("\n", $body);
        self::assertStringNotContainsString('privad', $body);

        return array_map(static fn (string $line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            explode("\n", substr($body, 0, -1)));
    }

    private function fakePackageRegistry(): void
    {
        $package = $this->createStub(WindowsCodexPackage::class);
        $package->method('npm')->willReturnCallback(function (array $arguments, string $work): string {
            if ($arguments[0] === 'view') {
                return '"1.1.0"';
            }
            self::assertSame('@openai/codex@1.1.0', $arguments[1]);
            $this->stagePackage($work.'/node_modules/@openai/codex-win32-x64/vendor/x86_64-pc-windows-msvc', '1.1.0');

            return '';
        });
        $root = Storage::disk('versions')->path('');
        $this->app->instance(CodexInstaller::class, new CodexInstaller($package, $root));
    }

    public function test_gerencia_copias_separadamente_e_atualiza_no_mesmo_caminho(): void
    {
        $this->fakePackageRegistry();
        $root = Storage::disk('versions')->path('');
        $this->getJson(self::CONFIG.'/installations')->assertExactJson(['system' => true, 'shared' => [self::SYSTEM], 'managed' => []]);
        $this->stagePackage($root.'/MadHive/codex/versions/1.0.0', '1.0.0');
        $copy = ['id' => '1.0.0', 'version' => '1.0.0'];
        $this->getJson(self::CONFIG.'/installations')->assertExactJson(['system' => true, 'shared' => [self::SYSTEM], 'managed' => [$copy]]);
        $this->postJson(self::CONFIG.'/managed', ['id' => '../1.0.0'] + $copy)->assertUnprocessable();
        $this->postJson(self::CONFIG.'/managed', ['id' => '2.0.0'] + $copy)->assertConflict();
        $this->assertDatabaseCount('codex_preferences', 0);
        $before = $this->postJson(self::CONFIG.'/managed', $copy)->assertOk()->assertJsonPath('source', 'managed');
        $this->postJson(self::CONFIG.'/update', ['installationId' => $before->json('installationId'), 'version' => '1.1.0'])
            ->assertOk()->assertJsonPath('source', 'managed')->assertJsonPath('version', '1.1.0')
            ->assertJsonPath('executable', $before->json('executable'));
        $updated = ['id' => '1.0.0', 'version' => '1.1.0'];
        $this->getJson(self::CONFIG.'/installations')->assertExactJson(['system' => true, 'shared' => [self::SYSTEM], 'managed' => [$updated]]);
        $this->postJson(self::CONFIG.'/system', ['executable' => self::SYSTEM])->assertOk()
            ->assertJsonPath('executable', self::SYSTEM)->assertJsonPath('sharedExecutable', self::SYSTEM)
            ->assertJsonPath('managedVersion', null);
        $this->postJson(self::CONFIG.'/managed', $copy)->assertConflict();
        $this->getJson(self::CONFIG)->assertJsonPath('source', 'path');
        $this->postJson(self::CONFIG.'/managed', $updated)->assertOk()->assertJsonPath('version', '1.1.0')
            ->assertJsonPath('sharedExecutable', null);
        Process::assertNothingRan();
    }

    private function stagePackage(string $directory, string $version): void
    {
        foreach (['bin', 'codex-resources', 'codex-path'] as $folder) {
            mkdir($directory.'/'.$folder, 0700, true);
        }
        foreach (['bin/codex.exe', 'bin/codex-code-mode-host.exe', 'codex-path/rg.exe',
            'codex-resources/codex-command-runner.exe', 'codex-resources/codex-windows-sandbox-setup.exe'] as $file) {
            file_put_contents($directory.'/'.$file, $version);
        }
        file_put_contents($directory.'/codex-package.json', json_encode([
            'version' => $version, 'variant' => 'codex', 'target' => 'x86_64-pc-windows-msvc', 'entrypoint' => 'bin/codex.exe',
        ], JSON_THROW_ON_ERROR));
    }

    public function test_retomada_preserva_preferencias_e_separa_o_historico_por_transporte(): void
    {
        $id = (string) Str::uuid();
        $discovery = '/api/discovery/conversations/'.$id;
        $pilot = '/api/conversations/'.$id;
        $data = [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Pergunta ao Discovery',
            'revision' => $this->getJson('/api/discovery/workspace')->assertJsonPath('transport', 'codex')->json('revision'),
        ];

        $this->postJson(self::CONFIG, self::CUSTOM)->assertOk();
        $this->postJson($discovery.'/messages', $data)->assertAccepted();
        $this->getJson('/api/workspace')->assertJsonPath('conversations', []);
        $this->getJson($pilot)->assertNotFound();
        $this->postJson($pilot.'/messages', $data)->assertNotFound();
        $this->getJson($discovery)->assertOk()->assertDontSee('modelo-teste')->assertDontSee('executor_config');
        $this->postJson(self::CONFIG, ['model' => null, 'effort' => null, 'timeout' => 120] + self::DEFAULTS)->assertOk();

        $question = (string) Str::uuid();
        DB::table('turns')->where('conversation_id', $id)->update(['state' => 'needs_creator', 'response_id' => $question]);
        $this->postJson($discovery.'/messages', ['clientMessageId' => (string) Str::uuid(), 'replyTo' => $question] + $data)->assertAccepted();
        $snapshots = DB::table('turns')->where('conversation_id', $id)->orderBy('id')->pluck('executor_config');
        self::assertCount(2, $snapshots);
        self::assertSame($snapshots[0], $snapshots[1]);
        self::assertSame(self::CUSTOM + ['managedVersion' => null, 'sharedExecutable' => null], json_decode($snapshots[1], true));

        $simulated = (string) Str::uuid();
        $this->postJson('/api/conversations/'.$simulated.'/messages', ['transport' => 'codex'] + $data)->assertAccepted();
        $this->assertDatabaseHas('turns', ['conversation_id' => $simulated, 'transport' => 'simulated', 'executor_config' => null]);
        $this->getJson('/api/discovery/conversations/'.$simulated)->assertNotFound();
    }
}
