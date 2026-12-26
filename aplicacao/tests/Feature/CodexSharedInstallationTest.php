<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Installer\WindowsCodexPackage;
use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexInstaller;
use App\Codex\Service\CodexSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class CodexSharedInstallationTest extends AuthenticatedPilotTestCase
{
    private string|false $originalPath;

    private string $system;

    private string $configured;

    private array $inspected = [];

    private array $signatures = [];

    private bool $signed = false;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalPath = getenv('PATH', true);
        $storage = Storage::fake('codex-shared');
        $this->system = $this->fixture('sistema');
        $this->configured = $this->fixture('pasta com espaços');
        putenv('PATH='.dirname($this->system).PATH_SEPARATOR.'.'.PATH_SEPARATOR.dirname($this->system));
        config(['madhive.codex_executables' => [$this->configured, $this->system, 'codex.cmd']]);

        $package = $this->createStub(WindowsCodexPackage::class);
        $package->method('verifySignature')->willReturnCallback(function (string $binary): void {
            $this->signatures[] = $binary;
            if (! $this->signed) {
                throw new RuntimeException('Assinatura inválida.');
            }
        });
        $probe = $this->getMockBuilder(CodexDiagnostics::class)->setConstructorArgs([$package])
            ->onlyMethods(['inspect', 'process'])->getMock();
        $probe->expects(self::never())->method('process');
        $probe->method('inspect')->willReturnCallback(function (?string $path): array {
            if ($path !== null) {
                $this->inspected[] = $path;
            }

            return ['version' => $path ? '1.0.0' : null, 'authenticated' => $path !== null, 'models' => []];
        });
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->app->instance(CodexInstaller::class, new CodexInstaller($package, $storage->path('')));
    }

    protected function tearDown(): void
    {
        putenv($this->originalPath === false ? 'PATH' : 'PATH='.$this->originalPath);
        parent::tearDown();
    }

    private function fixture(string $directory): string
    {
        $storage = Storage::disk('codex-shared');
        $file = $directory.(PHP_OS_FAMILY === 'Windows' ? '/codex.exe' : '/codex');
        $storage->put($file, 'Arquivo de teste sem conteúdo executável.');
        chmod($storage->path($file), 0700);

        return realpath($storage->path($file));
    }

    public function test_caminho_explicito_persiste_no_turno_e_nao_recorre_ao_path_se_sumir(): void
    {
        $this->getJson('/api/codex/installations')->assertExactJson([
            'system' => true, 'shared' => [$this->system, $this->configured], 'managed' => [],
        ]);
        self::assertSame([], $this->inspected);
        $this->postJson('/api/codex/system', ['executable' => $this->configured])->assertOk()
            ->assertJsonPath('sharedExecutable', $this->configured)->assertJsonPath('source', 'path')
            ->assertJsonPath('executable', $this->configured)->assertJsonPath('managedVersion', null);
        $conversation = (string) Str::uuid();
        $this->postJson('/api/discovery/conversations/'.$conversation.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Revisar idiomas.',
            'revision' => $this->getJson('/api/discovery/workspace')->json('revision'),
        ])->assertAccepted();
        $snapshot = json_decode(DB::table('turns')->where('conversation_id', $conversation)->value('executor_config'), true);
        self::assertSame($this->configured, $snapshot['sharedExecutable']);

        unlink($this->configured);
        $this->getJson('/api/codex')->assertOk()->assertJsonPath('sharedExecutable', $this->configured)
            ->assertJsonPath('executable', null)->assertJsonPath('source', 'missing')->assertJsonPath('ready', false);
        $this->getJson('/api/codex/installations')->assertJsonPath('shared', [$this->system, $this->configured]);
        self::assertSame([$this->configured], $this->inspected);
        $this->postJson('/api/codex/system')->assertOk()->assertJsonPath('sharedExecutable', null)
            ->assertJsonPath('executable', $this->system);
        $settings = app(CodexSettings::class);
        self::assertNull($settings->executable($snapshot));
        self::assertSame($this->system, $settings->executable(['managedVersion' => null]));
    }

    public function test_selecao_fixa_e_automatica_distinguem_a_mesma_instalacao(): void
    {
        $auto = $this->getJson('/api/codex')->assertOk()->json('installationId');
        $fixed = $this->postJson('/api/codex/system', ['executable' => $this->system])->assertOk()
            ->assertJsonPath('sharedExecutable', $this->system)->json('installationId');
        self::assertNotSame($auto, $fixed);
        self::assertSame([], $this->signatures);
    }

    public function test_pode_fixar_o_segundo_executavel_do_path_e_voltar_ao_primeiro(): void
    {
        $second = $this->fixture('segundo');
        putenv('PATH='.getenv('PATH', true).PATH_SEPARATOR.'"'.dirname($second).'"');
        $this->getJson('/api/codex/installations')->assertJsonPath('shared', [$this->system, $second, $this->configured]);
        $this->postJson('/api/codex/system', ['executable' => $second])->assertOk()->assertJsonPath('executable', $second);
        $this->postJson('/api/codex/system')->assertOk()->assertJsonPath('executable', $this->system);
        self::assertSame([], $this->signatures);
        self::assertSame([$second, $this->system], $this->inspected);
    }

    public function test_aceita_o_caminho_original_do_servidor_e_preserva_a_origem_para_atualizacao(): void
    {
        // A grafia declarada difere do resultado de realpath(), como nas junções do Codex standalone.
        $bin = basename($this->system);
        $directory = dirname($this->system).DIRECTORY_SEPARATOR.'.';
        $path = $directory.DIRECTORY_SEPARATOR.$bin;
        $extra = dirname($this->configured).DIRECTORY_SEPARATOR.'.'.DIRECTORY_SEPARATOR.$bin;
        putenv('PATH="'.$directory.DIRECTORY_SEPARATOR.'"');
        $configured = ['"'.$extra.'"', $this->system];
        config(['madhive.codex_executables' => $configured]);

        $diagnostics = app(CodexDiagnostics::class);
        self::assertSame($path, $diagnostics->originalExecutable($this->system, $configured));
        self::assertSame($extra, $diagnostics->originalExecutable($this->configured, $configured));
        self::assertNull($diagnostics->originalExecutable($this->configured));
        $this->getJson('/api/codex/installations')->assertJsonPath('shared', [$this->system, $this->configured]);
        foreach ([$path => $this->system, $extra => $this->configured] as $original => $resolved) {
            $input = PHP_OS_FAMILY === 'Windows' ? mb_strtoupper(str_replace('\\', '/', $original)) : $original;
            $this->postJson('/api/codex/system', ['executable' => $input])->assertOk()
                ->assertJsonPath('sharedExecutable', $resolved)->assertJsonPath('executable', $resolved);
            $this->getJson('/api/codex')->assertJsonPath('executable', $resolved);
        }
        self::assertSame([], $this->signatures);
        self::assertSame([$this->system, $this->system, $this->configured, $this->configured], $this->inspected);
    }

    public function test_recusa_wrappers_rede_caminhos_relativos_e_arquivos_internos_sem_execucao(): void
    {
        $internal = $this->fixture('MadHive/codex/versions/1.0.0/bin');
        config(['madhive.codex_executables' => [$internal]]);
        $this->getJson('/api/codex/installations')->assertJsonPath('shared', [$this->system]);
        foreach ([null, '', [], 123] as $input) {
            $this->postJson('/api/codex/system', ['executable' => $input])->assertUnprocessable();
        }
        foreach ([$internal, PHP_BINARY, 'codex.exe', 'bin/codex', 'C:/bin/codex.cmd', 'C:/bin/codex.bat',
            'C:/bin/codex.exe --help', 'C:/temp/../codex.exe', 'C:/a:b/codex.exe', '//rede/share/codex.exe'] as $path) {
            $this->postJson('/api/codex/system', ['executable' => $path])->assertConflict();
        }
        self::assertSame([], $this->inspected);
        self::assertSame([], $this->signatures);
        $this->assertDatabaseCount('codex_preferences', 0);
    }

    public function test_caminho_livre_exige_assinatura_antes_da_selecao_e_em_cada_resolucao(): void
    {
        $custom = $this->fixture('outra');
        $this->postJson('/api/codex/system', ['executable' => $custom])->assertConflict();
        self::assertSame([], $this->inspected);
        $this->assertDatabaseCount('codex_preferences', 0);
        if (PHP_OS_FAMILY !== 'Windows') {
            self::assertSame([], $this->signatures);

            return;
        }
        $this->signed = true;
        $this->postJson('/api/codex/system', ['executable' => str_replace('\\', '/', $custom)])
            ->assertOk()->assertJsonPath('sharedExecutable', $custom);
        $this->signed = false;
        $this->getJson('/api/codex/installations')->assertJsonPath('shared', [$this->system, $this->configured, $custom]);
        $this->getJson('/api/codex')->assertOk()->assertJsonPath('source', 'missing')->assertJsonPath('executable', null);
        self::assertSame([$custom, $custom, $custom], $this->signatures);
        self::assertSame([$custom], $this->inspected);
    }
}
