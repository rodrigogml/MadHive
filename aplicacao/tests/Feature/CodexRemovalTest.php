<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Installer\WindowsCodexPackage;
use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexInstaller;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;

final class CodexRemovalTest extends AuthenticatedPilotTestCase
{
    private const REMOVE = '/api/codex/managed/remove';

    private const COPY = ['id' => '1.0.0', 'version' => '1.1.0'];

    private string $directory;

    private string $shared;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('codex-removal');
        $this->directory = $disk->path('MadHive/codex/versions/'.self::COPY['id']);
        foreach (['bin', 'codex-path', 'codex-resources'] as $folder) {
            mkdir($this->directory.'/'.$folder, 0700, true);
        }
        foreach (['bin/codex.exe', 'bin/codex-code-mode-host.exe', 'codex-path/rg.exe',
            'codex-resources/codex-command-runner.exe', 'codex-resources/codex-windows-sandbox-setup.exe',
            '.madhive-version'] as $file) {
            file_put_contents($this->directory.'/'.$file, self::COPY['version']);
        }
        file_put_contents($this->directory.'/codex-package.json', json_encode([
            'version' => self::COPY['version'], 'variant' => 'codex',
            'target' => 'x86_64-pc-windows-msvc', 'entrypoint' => 'bin/codex.exe',
        ], JSON_THROW_ON_ERROR));
        $this->shared = $disk->path('codex.exe');
        file_put_contents($this->shared, '2.0.0');
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn($this->shared);
        $probe->method('sharedExecutables')->willReturn([$this->shared]);
        $probe->method('sharedExecutable')->willReturn($this->shared);
        $probe->method('inspect')->willReturnCallback(static fn (string $path) => [
            'version' => file_get_contents($path), 'authenticated' => true, 'models' => [],
        ]);
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->app->instance(CodexInstaller::class, new CodexInstaller(
            $this->createStub(WindowsCodexPackage::class), $disk->path(''),
        ));
    }

    public function test_exclusao_devolve_o_catalogo_sem_alterar_o_executavel_compartilhado(): void
    {
        $selected = $this->postJson('/api/codex/system', ['executable' => $this->shared])->assertOk()->json();
        $this->getJson('/api/codex/installations')->assertJsonPath('managed', [self::COPY]);
        $this->postJson(self::REMOVE, self::COPY + ['executable' => $this->shared])->assertOk()
            ->assertExactJson(['system' => true, 'shared' => [$this->shared], 'managed' => []]);

        self::assertDirectoryDoesNotExist($this->directory);
        self::assertSame('2.0.0', file_get_contents($this->shared));
        $this->getJson('/api/codex')->assertOk()->assertExactJson($selected);
        $this->postJson(self::REMOVE, self::COPY)->assertConflict();
    }

    public function test_a_copia_ativa_permanece_protegida_depois_de_atualizada(): void
    {
        $this->postJson('/api/codex/managed', self::COPY)->assertOk();
        $response = $this->postJson(self::REMOVE, self::COPY)->assertConflict();
        self::assertStringContainsString('em uso', $response->json('message'));
        self::assertFileExists($this->directory.'/bin/codex.exe');
        $this->getJson('/api/codex')->assertJsonPath('managedVersion', self::COPY['id']);
    }

    #[TestWith(['queued'])]
    #[TestWith(['running'])]
    #[TestWith(['needs_creator'])]
    public function test_trocar_o_padrao_nao_libera_copia_exigida_por_uma_conversa(string $state): void
    {
        $this->postJson('/api/codex/managed', self::COPY)->assertOk();
        $receipt = $this->submit((string) Str::uuid());
        DB::table('turns')->where('receipt_id', $receipt)->update(['state' => $state]);
        $this->postJson('/api/codex/system')->assertOk();
        $this->submit((string) Str::uuid());

        $response = $this->postJson(self::REMOVE, self::COPY)->assertConflict();
        self::assertStringContainsString('conversa', $response->json('message'));
        self::assertFileExists($this->directory.'/bin/codex.exe');
    }

    public function test_pergunta_respondida_nao_bloqueia_exclusao_da_copia_apos_concluir_o_turno(): void
    {
        $this->postJson('/api/codex/managed', self::COPY)->assertOk();
        $conversation = (string) Str::uuid();
        $receipt = $this->submit($conversation);
        $question = (string) Str::uuid();
        DB::table('turns')->where('receipt_id', $receipt)->update(['state' => 'needs_creator', 'response_id' => $question]);
        $this->postJson('/api/codex/system')->assertOk();
        $reply = $this->submit($conversation, $question);
        $this->postJson(self::REMOVE, self::COPY)->assertConflict();

        DB::table('turns')->where('receipt_id', $reply)->update(['state' => 'completed']);
        $this->postJson(self::REMOVE, self::COPY)->assertOk()->assertJsonPath('managed', []);
        $this->assertDatabaseCount('turns', 2);
        self::assertDirectoryDoesNotExist($this->directory);
    }

    public function test_exclusao_exige_identificador_e_versao_ainda_validos_e_operacao_exclusiva(): void
    {
        $this->postJson(self::REMOVE)->assertUnprocessable();
        $this->postJson(self::REMOVE, ['id' => '../1.0.0'] + self::COPY)->assertUnprocessable();
        $this->postJson(self::REMOVE, ['version' => null] + self::COPY)->assertUnprocessable();
        $this->postJson(self::REMOVE, ['version' => '1.0.0'] + self::COPY)->assertConflict();
        $lock = Cache::lock('codex.preferences', 60);
        self::assertTrue($lock->get());
        try {
            $this->postJson(self::REMOVE, self::COPY)->assertConflict();
        } finally {
            $lock->release();
        }
        $this->getJson('/api/codex/installations')->assertJsonPath('managed', [self::COPY]);
        self::assertFileExists($this->directory.'/bin/codex.exe');
    }

    private function submit(string $conversation, ?string $reply = null): string
    {
        return $this->postJson('/api/discovery/conversations/'.$conversation.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Revisar idiomas.', 'replyTo' => $reply,
            'revision' => $this->getJson('/api/discovery/workspace')->assertOk()->json('revision'),
        ])->assertAccepted()->json('receiptId');
    }
}
