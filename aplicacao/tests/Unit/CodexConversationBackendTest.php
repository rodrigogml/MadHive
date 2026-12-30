<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexConversationBackend;
use App\Discovery\Service\BriefingReviewService;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\KnowledgeCatalog;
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
use PHPUnit\Framework\Attributes\TestWith;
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
            if (getenv('MH_MODE') === 'split') {
                echo '{"type":"response.reasoning_summary_text.done","padding":"', str_repeat('x', 131072), '","text":"Revis', "\xc3";
                fflush(STDOUT);
                fwrite(STDERR, '{"type":"response.reasoning_summary_text.done","text":"marcador-stderr"}'."\n");
                usleep(50000);
                echo "\xa3", 'o completa."}', "\n";
            }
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
                case 'schema':
                    $schema = $argv[array_search('--output-schema', $argv, true) + 1];
                    file_put_contents($out, file_get_contents($schema));
                    exit;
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

    private function call(string $mode = 'ok', float $timeout = 10, bool $keep = false, array $instructions = []): array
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
            developerInstructions: $instructions,
        ));

        return [$call, $config];
    }

    public static function transports(): array
    {
        return [
            'padrão, somente texto' => [[], ['text']],
            'com opções e pergunta' => [['serviceTier' => 'priority', 'reasoningSummary' => 'concise'], ['text', 'question']],
        ];
    }

    #[DataProvider('transports')]
    public function test_cli_da_hexa_so_oferece_proposta_quando_o_recorte_esta_na_entrada_atual(array $options, array $blocks): void
    {
        $reviews = new CardReview(new KnowledgeCatalog);
        $modules = $reviews->catalog()['modules'];
        $cards = array_column(array_merge(...array_column($modules, 'cards')), null, 'id');
        $review = $reviews->resolve('operation.channels', $cards['operation.channels']['reviewRevision']);
        $history = json_encode([['author' => 'creator', 'text' => json_encode($review, JSON_THROW_ON_ERROR)]], JSON_THROW_ON_ERROR);
        $request = "Histórico recente da conversa\n".$history."\n\nPedido atual\nAvalie a ideia.";
        $config = new ExecutorConfig(
            catalogPaths: [__DIR__.'/../../../specialists'],
            executable: PHP_BINARY, temporaryDirectory: $this->root, environment: ['MH_MODE' => 'schema'],
            supportedBlockTypes: ['text', 'question'],
        );
        $executor = new BigHeadsExecutor($config);
        $backend = new CodexConversationBackend($options);
        foreach ([[], $review] as $selection) {
            $call = $executor->prepare(new ExecutionRequest(
                specialistId: 'mh-hexa-knowledge-curator', workId: 'curate-knowledge', workingDirectory: $this->root,
                inputs: ['request' => $request, ...$selection], allowedBlockTypes: $blocks,
            ));
            $original = $call->outputSchema();
            $cli = json_decode($backend->run($call, $config)->rawResponse, flags: JSON_THROW_ON_ERROR);
            self::assertEquals($original, $call->outputSchema());
            $branches = $cli->properties->result->anyOf;
            $statuses = array_map(static fn ($branch) => $branch->properties->status->const, $branches);
            self::assertEqualsCanonicalizing(['completed', 'needs_creator', 'continue', 'failed'], array_values(array_unique($statuses)));
            $outcomes = array_map(static fn ($branch) => $branch->properties->outcome->const ?? null, $branches);
            self::assertEqualsCanonicalizing($selection ? ['change_proposed', 'no_change'] : ['no_change'], array_values(array_filter($outcomes)));
            $pause = $branches[array_search('needs_creator', $statuses, true)];
            $items = $pause->properties->message_to_creator->properties->blocks->items->anyOf;
            self::assertSame($blocks, array_map(static fn ($item) => $item->properties->type->const, $items));

            $expected = $call->outputSchema();
            if (! $selection) {
                $index = array_find_key($expected->properties->result->anyOf,
                    static fn ($branch) => ($branch->properties->outcome->const ?? null) === 'change_proposed');
                self::assertNotNull($index);
                array_splice($expected->properties->result->anyOf, $index, 1);
            }
            self::assertEquals($expected, $cli);
        }
    }

    #[DataProvider('transports')]
    public function test_cli_da_flora_separa_extracao_planejamento_e_entrevista_inclusive_na_retomada(array $options, array $blocks): void
    {
        $config = new ExecutorConfig(
            catalogPaths: [__DIR__.'/../../../specialists'], supportedBlockTypes: ['text', 'question'],
            executable: PHP_BINARY, temporaryDirectory: $this->root, environment: ['MH_MODE' => 'schema'],
        );
        $pause = $this->createMock(ExecutionBackend::class);
        $pause->expects(self::once())->method('run')->willReturn(new BackendResult(json_encode([
            'result' => ['status' => 'needs_creator', 'message_to_creator' => [
                'version' => 1, 'blocks' => [['type' => 'text', 'text' => 'Quem usará a calculadora?']],
            ]],
            'summary' => 'Falta esclarecer o público.',
        ], JSON_THROW_ON_ERROR), '66a4ea47-5e50-4aec-b8f8-91f59678f233'));
        $executor = new BigHeadsExecutor($config, $pause);
        $backend = new CodexConversationBackend($options);
        $extract = $executor->prepare(new ExecutionRequest(
            specialistId: BriefingReviewService::SPECIALIST, workId: 'extract-briefing-evidence',
            workingDirectory: $this->root, prompt: 'Identificar os canais.', allowedBlockTypes: $blocks,
        ));
        $plan = $executor->prepare(new ExecutionRequest(
            specialistId: BriefingReviewService::SPECIALIST, workId: 'plan-briefing-round',
            workingDirectory: $this->root, prompt: 'Ordenar as lacunas.', allowedBlockTypes: $blocks,
        ));
        $interview = $executor->prepare(new ExecutionRequest(
            specialistId: BriefingReviewService::SPECIALIST, workId: 'discovery-briefing',
            workingDirectory: $this->root, prompt: 'Quero uma calculadora.', allowedBlockTypes: $blocks,
        ));
        $answer = 'Somente os vendedores.';
        $continued = $executor->prepareResume($executor->execute($interview)->continuation, $answer);
        self::assertSame($answer, $continued->prompt);
        self::assertNotNull($continued->sessionId);

        foreach ([$extract, $plan, $interview, $continued] as $call) {
            $original = $call->outputSchema();
            $cli = json_decode($backend->run($call, $config)->rawResponse, flags: JSON_THROW_ON_ERROR);
            self::assertEquals($original, $call->outputSchema());
            $branches = $cli->properties->result->anyOf;
            $labels = array_map(static fn ($branch) => $branch->properties->outcome->const ?? $branch->properties->status->const, $branches);
            self::assertEqualsCanonicalizing(match ($call) {
                $extract => ['evidence_extracted', 'failed'],
                $plan => ['round_planned', 'failed'],
                default => ['revision_proposed', 'no_change', 'needs_creator', 'continue', 'failed'],
            }, $labels);
            foreach ($branches as $branch) {
                self::assertContainsEquals($branch, $original->properties->result->anyOf);
            }
        }
    }

    #[TestWith([[]])]
    #[TestWith([['serviceTier' => 'priority']])]
    public function test_cli_de_outro_especialista_recebe_o_schema_integral_do_bigheads(array $options): void
    {
        [$call, $config] = $this->call('schema');
        $original = $call->outputSchema();
        $result = (new CodexConversationBackend($options))->run($call, $config);
        self::assertEquals($original, json_decode($result->rawResponse, flags: JSON_THROW_ON_ERROR));
        self::assertEquals($original, $call->outputSchema());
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

    public function test_instrucoes_maiores_que_o_limite_do_cmd_chegam_inteiras_com_as_opcoes_seguintes(): void
    {
        $instructions = str_repeat('a', 5500)."\n".'Revisão 🐝 "ação" %MH_MODE% ! ^ | & < > ( ) C:\pasta com espaços'."\n"
            .str_repeat('b', 5500).' FIM-DO-RECORTE';
        [$call, $config] = $this->call(instructions: [$instructions]);
        $backend = new CodexConversationBackend(['reasoningSummary' => 'detailed']);
        $result = $backend->run($call, $config);
        $body = json_decode($result->rawResponse, true, flags: JSON_THROW_ON_ERROR);
        $args = $body['args'];
        self::assertSame(['-c', "model_reasoning_summary='detailed'"], array_slice($args, 1, 2));
        $prefix = 'developer_instructions=';
        $index = array_find_key($args, static fn (string $arg) => str_starts_with($arg, $prefix));
        self::assertNotNull($index, 'O processo filho não recebeu o argumento developer_instructions.');
        self::assertSame('-c', $args[$index - 1]);
        $received = json_decode(substr($args[$index], strlen($prefix)), true, flags: JSON_THROW_ON_ERROR);
        self::assertStringContainsString('FIM-DO-RECORTE', $received);
        self::assertSame($call->developerInstructions, $received);
        self::assertSame('--output-last-message', $args[$index + 1]);
        self::assertSame('response.json', basename($args[$index + 2]));
        self::assertSame('--output-schema', $args[count($args) - 4]);
        self::assertSame('output-schema.json', basename($args[count($args) - 3]));
        self::assertSame(['--json', '-'], array_slice($args, -2));
        self::assertSame($call->prompt, $body['prompt']);
        self::assertNull($result->temporaryDirectory);
        self::assertSame([], glob($this->root.'/bigheads-call-*'));
    }

    public function test_recompoe_evento_longo_partido_no_meio_do_utf8_e_separa_o_stderr(): void
    {
        $backend = new CodexConversationBackend(['reasoningSummary' => 'concise']);
        $events = [];
        [$call, $config] = $this->call('split');
        $result = $backend->run($call, $config, function (ExecutionEvent $event) use (&$events): void {
            $events[] = $event;
        });
        self::assertSame([
            ['kind' => 'summary', 'text' => 'Revisão completa.'],
            ['kind' => 'summary', 'text' => 'Resumo fornecido.'],
            ['kind' => 'summary', 'text' => 'Resumo explícito.'],
            ['kind' => 'summary', 'text' => 'Resumo concluído.'],
        ], $backend->activity());
        $serialized = json_encode($events, JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString('marcador-stderr', $serialized);
        self::assertStringNotContainsString('privado', $serialized);
        self::assertSame(['input_tokens' => 12], $result->usage);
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
