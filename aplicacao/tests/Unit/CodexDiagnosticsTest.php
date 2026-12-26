<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Installer\WindowsCodexPackage;
use App\Codex\Service\CodexAuthClient;
use App\Codex\Service\CodexDiagnostics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\RuntimeException;
use Symfony\Component\Process\Process;

final class CodexDiagnosticsTest extends TestCase
{
    private const BINARY = PHP_OS_FAMILY === 'Windows' ? 'C:/Com espaço/codex.exe' : '/Com espaço/codex';

    private const UNAVAILABLE = [
        'version' => null, 'authenticated' => false, 'email' => null, 'defaultModel' => null, 'models' => [],
    ];

    public function test_lookup_ignores_empty_and_relative_directories(): void
    {
        $path = getenv('PATH', true);
        try {
            putenv('PATH='.PATH_SEPARATOR.'.'.PATH_SEPARATOR.'bin');
            self::assertNull((new CodexDiagnostics)->systemExecutable());
        } finally {
            putenv($path === false ? 'PATH' : 'PATH='.$path);
        }
    }

    public static function invalidPaths(): iterable
    {
        yield 'ausente' => [null];
        yield 'vazio' => [''];
        yield 'relativo' => ['bin/'.basename(self::BINARY)];
        yield 'outro programa' => [PHP_BINARY];
        yield 'script de lote' => [dirname(self::BINARY).'/codex.bat'];
        yield 'script de comando' => [dirname(self::BINARY).'/codex.cmd'];
        yield 'nulo' => [self::BINARY."\0"];
    }

    #[DataProvider('invalidPaths')]
    public function test_invalid_paths_never_start_a_process(?string $path): void
    {
        self::assertSame(self::UNAVAILABLE, $this->diagnostics()->inspect($path));
    }

    public function test_app_server_only_exposes_the_active_email_and_visible_model_controls(): void
    {
        $report = $this->appReport(['type' => 'chatgpt', 'email' => 'teste@example.test', 'workspaceName' => 'privado'], [
            ['id' => 'oculto', 'hidden' => true, 'isDefault' => true],
            ['id' => 'modelo-b', 'supportedReasoningEfforts' => null, 'serviceTiers' => 'inválido'],
            [
                'id' => 'id-interno', 'model' => 'modelo-a', 'displayName' => 'Modelo A', 'isDefault' => true,
                'supportedReasoningEfforts' => [
                    ['reasoningEffort' => 'low'], ['reasoningEffort' => 'high'], ['reasoningEffort' => 'low'],
                    ['reasoningEffort' => ''], null,
                ],
                'defaultReasoningEffort' => 'high',
                'serviceTiers' => [
                    ['id' => 'default'], ['id' => 'priority', 'name' => 'Fast', 'description' => 'privado'],
                    ['id' => 'priority', 'name' => 'Duplicata'], ['id' => 'flex', 'name' => "texto\ninválido"],
                    ['id' => ''], ['id' => 'não-válido'], ['id' => str_repeat('a', 41)], null,
                ],
                'upgrade' => 'privado',
            ],
        ]);
        self::assertSame([
            'version' => '0.180.0', 'authenticated' => true, 'email' => 'teste@example.test', 'defaultModel' => 'modelo-a',
            'models' => [
                ['id' => 'modelo-b', 'label' => 'modelo-b', 'efforts' => [], 'defaultEffort' => null, 'serviceTiers' => []],
                [
                    'id' => 'modelo-a', 'label' => 'Modelo A', 'efforts' => ['low', 'high'], 'defaultEffort' => 'high',
                    'serviceTiers' => [['id' => 'priority', 'label' => 'Fast'], ['id' => 'flex', 'label' => 'flex']],
                ],
            ],
        ], $report);
    }

    public static function accountsWithoutEmail(): iterable
    {
        yield 'desconectado' => [null, false];
        yield 'chave de API' => [['type' => 'apiKey', 'email' => 'ignorado@example.test'], true];
        yield 'conta sem endereço' => [['type' => 'chatgpt'], true];
        yield 'endereço de formato inválido' => [['type' => 'chatgpt', 'email' => 'privado'], true];
        yield 'campo inesperado' => [['type' => 'chatgpt', 'email' => ['outros' => 'dados']], true];
    }

    #[DataProvider('accountsWithoutEmail')]
    public function test_connection_status_does_not_depend_on_an_email(?array $account, bool $connected): void
    {
        $report = $this->appReport($account, []);
        self::assertSame($connected, $report['authenticated']);
        self::assertNull($report['email']);
        self::assertNull($report['defaultModel']);
        self::assertSame([], $report['models']);
    }

    public function test_only_public_model_fields_and_supported_efforts_reach_the_caller(): void
    {
        $catalog = json_encode(['models' => [
            [
                'slug' => 'modelo-a', 'visibility' => 'list', 'display_name' => 'Modelo A',
                'supported_reasoning_levels' => [
                    ['effort' => 'low'], ['effort' => 'persistent'], ['effort' => 'low'],
                    ['effort' => 1], ['effort' => ' '], null,
                ],
                'default_reasoning_level' => 'persistent',
                'service_tiers' => [['id' => 'priority', 'name' => 'Fast']],
                'base_instructions' => str_repeat('privado ', 110000),
            ],
            ['slug' => 'oculto', 'visibility' => 'hide'],
            ['slug' => 'sem-visibilidade'],
            ['visibility' => 'list', 'slug' => ' '],
            ['visibility' => 'list', 'slug' => 'modelo-b', 'default_reasoning_level' => 'low'],
        ]], JSON_THROW_ON_ERROR);

        $diagnostics = $this->diagnostics(
            $this->processOutput("codex-cli 0.179.0\r\n"),
            $this->login(0),
            $this->processOutput($catalog),
        );
        self::assertSame([
            'version' => '0.179.0',
            'authenticated' => true,
            'email' => null,
            'defaultModel' => null,
            'models' => [
                [
                    'id' => 'modelo-a', 'label' => 'Modelo A', 'efforts' => ['low', 'persistent'], 'defaultEffort' => 'persistent',
                    'serviceTiers' => [['id' => 'priority', 'label' => 'Fast']],
                ],
                ['id' => 'modelo-b', 'label' => 'modelo-b', 'efforts' => [], 'defaultEffort' => null, 'serviceTiers' => []],
            ],
        ], $diagnostics->inspect(self::BINARY));
    }

    public function test_invalid_version_or_unavailable_process_stops_the_diagnostic(): void
    {
        $unexpected = $this->diagnostics($this->processOutput("codex-cli 0.179.0\nMensagem privada"));
        self::assertSame(self::UNAVAILABLE, $unexpected->inspect(self::BINARY));

        $failure = $this->createMock(Process::class);
        $failure->expects(self::once())->method('run')->willThrowException(new RuntimeException('Diagnóstico privado'));
        self::assertSame(self::UNAVAILABLE, $this->diagnostics($failure)->inspect(self::BINARY));
    }

    public function test_login_and_catalog_failures_preserve_the_version(): void
    {
        $catalog = $this->createMock(Process::class);
        $catalog->method('run')->willReturn(2);
        $catalog->expects(self::never())->method('getOutput');
        $diagnostics = $this->diagnostics($this->processOutput('codex-cli 0.180.0-alpha.1'), $this->login(1), $catalog);
        self::assertSame([
            'version' => '0.180.0-alpha.1', 'authenticated' => false, 'email' => null, 'defaultModel' => null, 'models' => [],
        ], $diagnostics->inspect(self::BINARY));
    }

    public function test_malformed_catalog_preserves_the_login_status(): void
    {
        foreach (['', 'mensagem privada', '{"models":{}}', '{"models":null}'] as $json) {
            $diagnostics = $this->diagnostics($this->processOutput('codex-cli 1.0.0'), $this->login(0), $this->processOutput($json));
            self::assertSame([
                'version' => '1.0.0', 'authenticated' => true, 'email' => null, 'defaultModel' => null, 'models' => [],
            ], $diagnostics->inspect(self::BINARY));
        }
    }

    private function appReport(?array $account, array $models): array
    {
        $client = $this->createMock(CodexAuthClient::class);
        $client->expects(self::once())->method('inspect')->with(self::BINARY)->willReturn([
            'account' => ['account' => $account], 'models' => ['data' => $models],
        ]);
        $diagnostics = $this->getMockBuilder(CodexDiagnostics::class)->setConstructorArgs([new WindowsCodexPackage, $client])
            ->onlyMethods(['process'])->getMock();
        $diagnostics->expects(self::once())->method('process')->with([self::BINARY, '--version'])
            ->willReturn($this->processOutput('codex-cli 0.180.0'));

        return $diagnostics->inspect(self::BINARY);
    }

    private function diagnostics(Process ...$processes): CodexDiagnostics
    {
        $commands = [[self::BINARY, '--version'], [self::BINARY, 'login', 'status'], [self::BINARY, 'debug', 'models']];
        $client = $this->createMock(CodexAuthClient::class);
        $client->expects(count($processes) > 1 ? self::once() : self::never())->method('inspect')->willReturn([]);
        $diagnostics = $this->getMockBuilder(CodexDiagnostics::class)->setConstructorArgs([new WindowsCodexPackage, $client])
            ->onlyMethods(['process'])->getMock();
        $diagnostics->expects(self::exactly(count($processes)))->method('process')
            ->willReturnCallback(static function (array $arguments) use (&$processes, &$commands) {
                self::assertSame(array_shift($commands), $arguments);

                return array_shift($processes);
            });

        return $diagnostics;
    }

    private function processOutput(string $output): Process
    {
        $process = $this->createMock(Process::class);
        $process->method('run')->willReturn(0);
        $process->expects(self::once())->method('getOutput')->willReturn($output);

        return $process;
    }

    private function login(int $code): Process
    {
        $process = $this->createMock(Process::class);
        $process->expects(self::once())->method('disableOutput')->willReturnSelf();
        $process->method('run')->willReturn($code);
        $process->expects(self::never())->method('getOutput');
        $process->expects(self::never())->method('getErrorOutput');

        return $process;
    }
}
