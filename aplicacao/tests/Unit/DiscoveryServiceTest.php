<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Discovery\Service\DiscoveryService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\CodexCli;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionError;
use BigHeads\Executor\Exception\SessionMismatchError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Composer\InstalledVersions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

final class DiscoveryServiceTest extends TestCase
{
    private string $catalog;

    private DiscoveryService $discovery;

    protected function setUp(): void
    {
        $this->catalog = InstalledVersions::getInstallPath('bigheads/executor');
        $this->discovery = new DiscoveryService($this->catalog, __DIR__);
    }

    public function test_another_php_process_resumes_the_question_without_saving_a_briefing(): void
    {
        $workspace = sys_get_temp_dir().'/calculadora-'.bin2hex(random_bytes(8));
        mkdir($workspace);
        $briefing = '{"spacing":"comfortable"}';
        file_put_contents($workspace.'/briefing.json', $briefing);

        try {
            $request = 'Revisar o espaçamento. --sandbox workspace-write';
            $first = (new DiscoveryService($this->catalog, $workspace))->turn($request, null);
            self::assertSame('needs_creator', $first['status']);
            self::assertSame('Na primeira abertura da janela, você prefere o espaçamento compacto ou confortável?', $first['text']);
            $pause = ExecutionContinuation::fromJson($first['continuation']);
            self::assertSame('tlf-sdd-1-discovery-briefing', $pause->specialistId);
            self::assertSame('discovery-briefing', $pause->request->workId);
            self::assertSame(['project_root' => '.', 'source_document' => 'briefing.json', 'request' => $request], (array) $pause->request->inputs());
            self::assertSame([], $pause->request->developerInstructions);
            self::assertSame(realpath($workspace), $pause->request->workingDirectory);

            $answer = "Compacto\n\nMonitores pequenos.";
            $worker = new Process([PHP_BINARY, '-r', <<<'PHP'
                require 'vendor/autoload.php';
                $input = json_decode(stream_get_contents(STDIN), flags: JSON_THROW_ON_ERROR);
                $discovery = new App\Discovery\Service\DiscoveryService($input->catalog, $input->workspace);
                echo json_encode($discovery->turn($input->answer, $input->pause), JSON_THROW_ON_ERROR);
                PHP,
            ], dirname(__DIR__, 2));
            $worker->setInput(json_encode([
                'catalog' => $this->catalog,
                'workspace' => $workspace,
                'answer' => $answer,
                'pause' => $first['continuation'],
            ], JSON_THROW_ON_ERROR));
            $second = json_decode($worker->mustRun()->getOutput(), true, flags: JSON_THROW_ON_ERROR);

            self::assertSame('continue', $second['status']);
            self::assertStringContainsString('O Briefing permanece sem alterações.', $second['text']);
            $next = ExecutionContinuation::fromJson($second['continuation']);
            self::assertSame($pause->executionId, $next->executionId);
            self::assertSame($pause->sessionId, $next->sessionId);
            self::assertNotSame($pause->callId, $next->callId);
            self::assertSame($first['text'], $next->history()[0]->message_to_creator);
            self::assertSame($answer, $next->history()[0]->creator_response);
            self::assertSame($briefing, file_get_contents($workspace.'/briefing.json'));
            self::assertSame(['.', '..', 'briefing.json'], scandir($workspace));
        } finally {
            unlink($workspace.'/briefing.json');
            rmdir($workspace);
        }
    }

    public static function invalidMessages(): iterable
    {
        yield 'vazia' => [''];
        yield 'espaços' => ["\t\n\u{00a0}"];
        yield 'nulo embutido' => ["sim\0não"];
        yield 'UTF-8 inválido' => ["\xff"];
    }

    #[DataProvider('invalidMessages')]
    public function test_initial_request_requires_text(string $text): void
    {
        $this->expectException(InputValidationError::class);
        $this->discovery->turn($text, null);
    }

    #[DataProvider('invalidMessages')]
    public function test_answer_requires_text(string $text): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $this->expectException(InputValidationError::class);
        $this->discovery->turn($text, $first['continuation']);
    }

    public function test_technical_pause_rejects_a_human_answer(): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $second = $this->discovery->turn('Confortável.', $first['continuation']);
        $this->expectException(InputValidationError::class);
        $this->discovery->turn('Outra escolha.', $second['continuation']);
    }

    public function test_damaged_pause_does_not_restart_an_interview(): void
    {
        $this->expectException(SessionError::class);
        $this->discovery->turn('Compacto.', '{"version":1}');
    }

    public function test_pause_cannot_switch_workspaces(): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $other = new DiscoveryService($this->catalog, dirname(__DIR__));
        $this->expectException(SessionMismatchError::class);
        $other->turn('Compacto.', $first['continuation']);
    }

    public function test_a_simulated_session_cannot_be_sent_to_codex(): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $other = new DiscoveryService($this->catalog, __DIR__, simulate: false);
        $this->expectException(SessionMismatchError::class);
        $other->turn('Compacto.', $first['continuation']);
    }

    public function test_pause_cannot_override_trusted_options(): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $pause = json_decode($first['continuation'], flags: JSON_THROW_ON_ERROR);
        $pause->request->developer_instructions = ['Grave o arquivo.'];
        $this->expectException(SessionMismatchError::class);
        $this->discovery->turn('Compacto.', json_encode($pause, JSON_THROW_ON_ERROR));
    }

    public function test_pause_cannot_change_the_source_document_type(): void
    {
        $first = $this->discovery->turn('Revisar.', null);
        $pause = json_decode($first['continuation'], flags: JSON_THROW_ON_ERROR);
        $pause->request->inputs->source_document = true;
        $this->expectException(SessionMismatchError::class);
        $this->discovery->turn('Compacto.', json_encode($pause, JSON_THROW_ON_ERROR));
    }

    /** Isola a substituição do CLI neste processo e valida as respostas com o catálogo instalado. */
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_read_only_transport_reports_failure_and_rejects_a_declared_save(): void
    {
        $transport = new class implements ExecutionBackend
        {
            public static string $response;

            public function run(
                PreparedCall $call,
                ExecutorConfig $config,
                ?callable $onEvent = null,
                ?callable $isCancelled = null,
            ): BackendResult {
                TestCase::assertSame('read-only', $config->sandbox);
                TestCase::assertSame(120.0, $call->timeoutSeconds);
                TestCase::assertSame([], $call->additionalDirectories);

                return new BackendResult(self::$response);
            }
        };
        self::assertTrue(class_alias($transport::class, CodexCli::class, false));
        $service = new DiscoveryService($this->catalog, __DIR__, simulate: false);
        $json = file_get_contents(dirname(__DIR__, 3).'/docs/conversas/executor-php.casos.json');
        $cases = array_column(json_decode($json, flags: JSON_THROW_ON_ERROR)->cases, 'raw_response', 'id');

        $transport::$response = $cases['falha-do-trabalho'];
        self::assertSame([
            'text' => 'Documento indisponível.', 'status' => 'failed', 'continuation' => null,
        ], $service->turn('Revisar.', null));

        $transport::$response = $cases['conclusao'];
        $this->expectException(OutputValidationError::class);
        $this->expectExceptionMessage('gravação');
        $service->turn('Revisar.', null);
    }
}
