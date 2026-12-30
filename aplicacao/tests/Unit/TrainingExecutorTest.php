<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexInstaller;
use App\Codex\Service\CodexSettings;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\ExecutionError;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\SpecialistNotFoundError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionEvent;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/** O transporte usa um dublê em memória ou o próprio PHP com um script local chamado exec. */
final class TrainingExecutorTest extends TestCase
{
    private const ID = 'mh-melvin-client-simulator';

    private const PREFERENCES = ['managedVersion' => null, 'model' => 'modelo-fixo', 'effort' => 'high', 'timeout' => 90];

    private string $root;

    private string $catalog;

    private string $workspace;

    private CodexSettings $settings;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh treino '.bin2hex(random_bytes(10));
        $this->catalog = $this->root.DIRECTORY_SEPARATOR.'copia';
        $this->workspace = $this->root.DIRECTORY_SEPARATOR.'turno';
        mkdir($this->workspace, 0700, true);
        (new Filesystem)->copyDirectory(__DIR__.'/../../../specialists/testing/'.self::ID, $this->catalog.'/'.self::ID);
        $diagnostics = $this->createStub(CodexDiagnostics::class);
        $diagnostics->method('systemExecutable')->willReturn(PHP_BINARY);
        $this->settings = new CodexSettings($diagnostics, new CodexInstaller);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
    }

    private function request(array $changes = []): ExecutionRequest
    {
        return new ExecutionRequest(...array_replace([
            'specialistId' => self::ID, 'workId' => 'explore-client', 'workingDirectory' => $this->workspace,
            'inputs' => ['seed' => 'início', 'memory' => [], 'history' => []],
        ], $changes));
    }

    private function executor(?ExecutionBackend $backend = null): SpecialistExecutor
    {
        return SpecialistExecutor::forTraining($this->settings, self::PREFERENCES, $this->catalog, $this->workspace, $backend);
    }

    public function test_copia_sem_acesso_ao_catalogo_vigente_ou_a_sessoes_anteriores(): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturnCallback(function (PreparedCall $call, ExecutorConfig $config) {
            self::assertSame([realpath($this->catalog)], $config->catalogPaths);
            self::assertSame(realpath($this->catalog.'/'.self::ID), $call->specialistDirectory);
            self::assertSame(realpath($this->workspace), $call->workingDirectory);
            self::assertSame(PHP_BINARY, $config->executable);
            self::assertSame('read-only', $config->sandbox);
            self::assertSame([], $config->mcpServers);
            self::assertSame([], $config->developerInstructions);
            self::assertSame([], $call->attachments);
            self::assertSame([], $call->additionalDirectories);
            self::assertSame([], $call->history());
            self::assertNull($call->sessionId);
            self::assertSame('modelo-fixo', $call->model);
            self::assertSame('high', $call->reasoningEffort);
            self::assertSame(90.0, $call->timeoutSeconds);

            return new BackendResult('{"result":{"status":"continue"},"summary":"Continuar."}', '66a4ea47-5e50-4aec-b8f8-91f59678f233');
        });
        $executor = $this->executor($backend);
        $pause = $executor->run($this->request())->continuation;
        self::assertNotNull($pause);
        $this->expectException(InputValidationError::class);
        $executor->run($pause);
    }

    public function test_pacote_ausente_na_copia_nao_usa_o_catalogo_da_aplicacao(): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        $this->expectException(SpecialistNotFoundError::class);
        $this->executor($backend)->run($this->request(['specialistId' => 'mh-hexa-knowledge-curator']));
    }

    #[TestWith([['specialistId' => null, 'specialistPath' => __DIR__.'/../../../specialists/testing/'.self::ID]])]
    #[TestWith([['workingDirectory' => __DIR__]])]
    #[TestWith([['additionalDirectories' => [__DIR__]]])]
    #[TestWith([['attachments' => [__FILE__]]])]
    #[TestWith([['developerInstructions' => ['Orientação externa']]])]
    #[TestWith([['inputs' => null, 'prompt' => 'Entrada sem contrato']])]
    #[TestWith([['structuredOutput' => false]])]
    #[TestWith([['model' => 'outro']])]
    #[TestWith([['reasoningEffort' => 'low']])]
    #[TestWith([['timeoutSeconds' => 600]])]
    public function test_chamada_nao_pode_alterar_o_isolamento_ou_a_reserva(array $changes): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        $this->expectException(InputValidationError::class);
        $this->executor($backend)->run($this->request($changes));
    }

    public function test_recusa_configuracao_do_projeto_na_pasta_de_trabalho(): void
    {
        mkdir($this->workspace.'/.codex');
        $this->expectException(ConfigurationError::class);
        $this->executor();
    }

    #[TestWith(['ausente', 'turno'])]
    #[TestWith(['copia', 'ausente'])]
    #[TestWith(['copia', 'copia'])]
    public function test_exige_pastas_existentes_e_distintas(string $catalog, string $workspace): void
    {
        $this->expectException(ConfigurationError::class);
        SpecialistExecutor::forTraining($this->settings, self::PREFERENCES, $this->root.'/'.$catalog, $this->root.'/'.$workspace);
    }

    #[TestWith([['timeout' => 14]])]
    #[TestWith([['effort' => 3]])]
    #[TestWith([['managedVersion' => 'indisponível']])]
    public function test_revalida_a_reserva_e_a_instalacao(array $changes): void
    {
        $this->expectException(ConfigurationError::class);
        SpecialistExecutor::forTraining($this->settings, $changes + self::PREFERENCES, $this->catalog, $this->workspace);
    }

    public function test_evento_de_ferramenta_invalida_a_execucao_mesmo_sem_atividade_publica(): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturnCallback(function (PreparedCall $call, ExecutorConfig $config, callable $emit) {
            $emit(new ExecutionEvent('tool.started', $call->callId, ['type' => 'command_execution']));
            self::fail('O uso de uma ferramenta deveria interromper o treinamento.');
        });
        $this->expectException(ExecutionError::class);
        $this->executor($backend)->run($this->request());
    }

    public function test_cli_interrompe_atividade_que_o_bigheads_ainda_nao_reconhece(): void
    {
        file_put_contents($this->workspace.'/exec', <<<'PHP'
            <?php
            stream_get_contents(STDIN);
            echo '{"type":"item.started","item":{"type":"collab_tool_call"}}', "\n";
            PHP);
        $this->expectException(ExecutionError::class);
        $this->expectExceptionMessage('atividade não permitida');
        $this->executor()->run($this->request());
    }

    public function test_cli_exclui_instrucoes_externas_memorias_sessoes_e_ferramentas(): void
    {
        file_put_contents($this->workspace.'/AGENTS.md', 'instrução particular do projeto');
        file_put_contents($this->root.'/gabarito.txt', 'resposta que o aluno não deve conhecer');
        file_put_contents($this->workspace.'/exec', <<<'PHP'
            <?php
            $out = $argv[array_search('--output-last-message', $argv, true) + 1];
            $received = ['args' => $argv, 'prompt' => stream_get_contents(STDIN), 'directory' => getcwd()];
            file_put_contents($out, json_encode(['result' => ['status' => 'continue'], 'summary' => json_encode($received)]));
            echo '{"type":"item.completed","item":{"type":"agent_message","text":"Concluído."}}', "\n";
            echo '{"type":"turn.completed","usage":{"input_tokens":5}}', "\n";
            PHP);
        $request = $this->request();
        $result = $this->executor()->run($request);
        $received = json_decode($result->summary, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(realpath($this->workspace), $received['directory']);
        self::assertJsonStringEqualsJsonString(json_encode($request->inputs()), $received['prompt']);
        $args = $received['args'];
        self::assertSame(realpath($this->workspace), $args[array_search('--cd', $args, true) + 1]);
        self::assertSame('read-only', $args[array_search('--sandbox', $args, true) + 1]);
        self::assertSame('disabled', $args[array_search('--web-search', $args, true) + 1]);
        self::assertSame('modelo-fixo', $args[array_search('--model', $args, true) + 1]);
        foreach (['--ephemeral', '--ignore-user-config', '--ignore-rules', '--strict-config', '--no-read-memories',
            '--no-subagents', 'mcp_servers={}', 'project_root_markers=[]', 'project_doc_max_bytes=0',
            'skills.include_instructions=false', 'model_reasoning_effort="high"', '--output-schema'] as $option) {
            self::assertContains($option, $args);
        }
        foreach (['shell_tool', 'unified_exec', 'view_image', 'apps', 'plugins', 'hooks', 'browser_use', 'computer_use',
            'image_generation', 'multi_agent_v2', 'code_mode'] as $feature) {
            self::assertSame('--disable', $args[array_search($feature, $args, true) - 1] ?? null, $feature);
        }
        self::assertStringNotContainsString('instrução particular do projeto', implode(' ', $args));
        self::assertStringNotContainsString('resposta que o aluno não deve conhecer', implode(' ', $args));
        self::assertSame(['input_tokens' => 5], $result->usage);
    }
}
