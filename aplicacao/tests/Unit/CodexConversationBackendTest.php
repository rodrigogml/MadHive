<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexConversationBackend;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\ExecutionCancelledError;
use BigHeads\Executor\Exception\ExecutionError;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionEvent;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Composer\InstalledVersions;
use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** O executável é sempre o PHP deste teste com um script exec isolado, sem Codex ou rede. */
final class CodexConversationBackendTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh turno '.bin2hex(random_bytes(10));
        mkdir($this->root, 0700);
        file_put_contents($this->root.'/exec', <<<'PHP'
            <?php
            $prompt = stream_get_contents(STDIN);
            echo '{"type":"thread.started","thread_id":"66a4ea47-5e50-4aec-b8f8-91f59678f233"}', "\n";
            echo '{"type":"item.completed","item":{"type":"agent_message","text":"Conferindo o pedido."}}', "\n";
            echo '{"type":"item.completed","item":{"type":"command_execution","command":"segredo","output":"segredo"}}', "\n";
            echo '{"type":"item.completed","item":{"type":"reasoning","text":"privado","summary":[{"type":"summary_text","text":"Resumo fornecido."},{"type":"raw","text":"privado"}]}}', "\n";
            echo '{"type":"item.completed","item":{"type":"reasoning_summary","text":"Resumo explícito."}}', "\n";
            echo '{"type":"item.completed","item":{"type":"reasoning_summary","text":"privado","visibility":"private"}}', "\n";
            echo '{"type":"response.reasoning_summary_text.done","text":{"raw":"privado"}}', "\n";
            echo '{"type":"response.reasoning_summary_text.done","text":"Resumo concluído."}', "\n";
            echo '{"type":"item.completed","item":{"type":"agent_message","text":"{\"status\":\"completed\"}"}}', "\n";
            echo '{"type":"turn.completed","usage":{"input_tokens":12}}';
            $out = $argv[array_search('--output-last-message',$argv,true) + 1];
            switch (getenv('MH_MODE')) {
                case 'sleep': sleep(5); exit;
                case 'error': fwrite(STDERR,'segredo'); exit(2);
                case 'missing': exit;
                case 'invalid': file_put_contents($out, "\xff"); exit;
                case 'empty': file_put_contents($out, "\n"); exit;
            }
            file_put_contents($out, "\xef\xbb\xbf".json_encode([
                'args' => $argv, 'prompt' => $prompt, 'leak' => getenv('MH_LARAVEL_ONLY'),
            ]));
            PHP);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
    }

    private function call(string $mode = 'ok', float $timeout = 10, bool $keep = false): array
    {
        $config = new ExecutorConfig(
            catalogPaths: [InstalledVersions::getInstallPath('bigheads/executor').'/catalog'],
            executable: PHP_BINARY,
            temporaryDirectory: $this->root,
            environment: ['MH_MODE' => $mode],
            timeoutSeconds: $timeout,
            keepTemporaryFiles: $keep,
        );
        $call = (new BigHeadsExecutor($config))->prepare(new ExecutionRequest(
            specialistId: 'tlf-sdd-1-discovery-briefing',
            workId: 'discovery-briefing',
            workingDirectory: $this->root,
            prompt: 'Iniciar o briefing.',
        ));

        return [$call, $config];
    }

    public function test_opcoes_preservam_entrada_schema_sessao_uso_e_apenas_atividade_publica(): void
    {
        [$call, $config] = $this->call();
        $backend = new CodexConversationBackend([
            'serviceTier' => 'priority', 'reasoningSummary' => 'concise',
            'showComments' => true, 'showExecution' => true,
        ]);
        $events = [];
        $_ENV['MH_LARAVEL_ONLY'] = 'segredo';
        try {
            $result = $backend->run($call, $config, function (ExecutionEvent $event) use (&$events): void {
                $events[] = $event;
            });
        } finally {
            unset($_ENV['MH_LARAVEL_ONLY']);
        }
        $body = json_decode($result->rawResponse, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($call->prompt, $body['prompt']);
        self::assertFalse($body['leak']);
        self::assertSame(['-c', "service_tier='priority'", '-c', "model_reasoning_summary='concise'"], array_slice($body['args'], 1, 4));
        self::assertContains('--output-schema', $body['args']);
        self::assertContains('read-only', $body['args']);
        self::assertSame(['--json', '-'], array_slice($body['args'], -2));
        self::assertSame('66a4ea47-5e50-4aec-b8f8-91f59678f233', $result->sessionId);
        self::assertSame(['input_tokens' => 12], $result->usage);
        self::assertContains('call.started', array_column($events, 'type'));
        self::assertContains('usage.updated', array_column($events, 'type'));
        self::assertSame([$call->callId], array_unique(array_column($events, 'callId')));
        self::assertStringNotContainsString('privado', json_encode($events));
        self::assertSame([
            ['kind' => 'comment', 'text' => 'Conferindo o pedido.'],
            ['kind' => 'execution', 'text' => 'Execução de comando'],
            ['kind' => 'summary', 'text' => 'Resumo fornecido.'],
            ['kind' => 'summary', 'text' => 'Resumo explícito.'],
            ['kind' => 'summary', 'text' => 'Resumo concluído.'],
        ], $backend->activity());
        self::assertNull($result->temporaryDirectory);
        self::assertSame([], glob($this->root.'/bigheads-call-*'));
    }

    public function test_padrao_utiliza_transporte_do_bigheads_sem_expor_atividade(): void
    {
        $backend = new CodexConversationBackend(['showComments' => 'true', 'showExecution' => 1]);
        $result = $backend->run(...$this->call());
        $args = json_decode($result->rawResponse, true, flags: JSON_THROW_ON_ERROR)['args'];
        self::assertSame('--color', $args[1]);
        self::assertSame([], $backend->activity());
        self::assertSame([], glob($this->root.'/bigheads-call-*'));
    }

    public function test_nivel_sem_resumo_preserva_somente_schema_e_resposta_quando_solicitado(): void
    {
        $backend = new CodexConversationBackend(['serviceTier' => 'fast', 'reasoningSummary' => 'none']);
        $result = $backend->run(...$this->call(keep: true));
        $args = json_decode($result->rawResponse, true, flags: JSON_THROW_ON_ERROR)['args'];
        self::assertSame(['-c', "service_tier='priority'", '--color'], array_slice($args, 1, 3));
        self::assertSame([], $backend->activity());
        self::assertSame(['output-schema.json', 'response.json'], array_map('basename', glob($result->temporaryDirectory.'/*')));
    }

    public function test_backend_injetado_recebe_cancelamento_e_separa_mensagens_da_resposta_final(): void
    {
        [$call, $config] = $this->call();
        $cancel = static fn () => false;
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(2))->method('run')->willReturnCallback(
            function (PreparedCall $actual, ExecutorConfig $settings, callable $emit, callable $stop) use ($call, $config, $cancel): BackendResult {
                static $first = true;
                self::assertSame($call, $actual);
                self::assertSame($config, $settings);
                self::assertSame($cancel, $stop);
                if ($first) {
                    $first = false;
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['phase' => 'commentary', 'text' => 'Analisando.']));
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['phase' => 'final_answer', 'text' => 'Omitir.']));
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['text' => 'Resposta final.']));
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['text' => '{"status":"completed"}']));
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['text' => 'Resposta: {"status":"completed"}']));
                    $emit(new ExecutionEvent('agent.message', $call->callId, ['text' => 'Privado.', 'private' => true]));
                    $emit(new ExecutionEvent('reasoning', $call->callId, ['text' => 'Privado.']));
                    $emit(new ExecutionEvent('reasoning.summary', $call->callId, ['text' => 'Resumo público.']));
                    $emit(new ExecutionEvent('tool.completed', $call->callId, ['type' => 'web_search', 'query' => 'segredo']));
                }

                return new BackendResult('Resposta final.');
            });
        $adapter = new CodexConversationBackend([
            'showExecution' => true, 'showComments' => true, 'reasoningSummary' => 'auto',
        ], $backend);
        $result = $adapter->run($call, $config, isCancelled: $cancel);
        self::assertSame('Resposta final.', $result->rawResponse);
        self::assertSame([
            ['kind' => 'comment', 'text' => 'Analisando.'],
            ['kind' => 'summary', 'text' => 'Resumo público.'],
            ['kind' => 'execution', 'text' => 'Pesquisa na web'],
        ], $adapter->activity());
        $adapter->run($call, $config, isCancelled: $cancel);
        self::assertSame([], $adapter->activity());
    }

    public function test_opcoes_malformadas_sao_recusadas_antes_do_transporte(): void
    {
        $args = $this->call();
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        foreach ([['serviceTier' => "priority'\nfoo='bar"], ['serviceTier' => []], ['reasoningSummary' => 'raw']] as $options) {
            try {
                (new CodexConversationBackend($options, $backend))->run(...$args);
                self::fail('Configuração inválida aceita.');
            } catch (ConfigurationError $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
    }

    public static function failures(): array
    {
        return [
            'processo' => ['error', ExecutionError::class],
            'arquivo ausente' => ['missing', ExecutionError::class],
            'UTF-8 inválido' => ['invalid', ExecutionError::class],
            'resposta vazia' => ['empty', ExecutionError::class],
            'tempo esgotado' => ['sleep', ExecutionTimeoutError::class],
        ];
    }

    #[DataProvider('failures')]
    public function test_falha_descarta_atividade_e_arquivos(string $mode, string $errorClass): void
    {
        $backend = new CodexConversationBackend(['reasoningSummary' => 'detailed', 'showExecution' => true]);
        try {
            $backend->run(...$this->call($mode, $mode === 'sleep' ? 0.2 : 10));
            self::fail('A chamada deveria ter falhado.');
        } catch (ExecutionError $error) {
            self::assertInstanceOf($errorClass, $error);
            self::assertStringNotContainsString('segredo', $error->getMessage());
            self::assertSame([], $backend->activity());
            self::assertSame([], glob($this->root.'/bigheads-call-*'));
        }
    }

    public function test_cancelamento_antes_e_durante_a_chamada(): void
    {
        [$call, $config] = $this->call('sleep');
        $backend = new CodexConversationBackend(['reasoningSummary' => 'auto']);
        foreach ([0, 1] as $count) {
            try {
                $backend->run($call, $config, isCancelled: static function () use (&$count): bool {
                    return $count-- === 0;
                });
                self::fail('A chamada deveria ter sido cancelada.');
            } catch (ExecutionCancelledError) {
                self::assertSame([], $backend->activity());
                self::assertSame([], glob($this->root.'/bigheads-call-*'));
            }
        }
    }
}
