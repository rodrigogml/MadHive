<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;
use ZipArchive;

final class ProjectFileTransferTest extends WorkspaceTestCase
{
    private const FILES = '/api/projects/transferencia/files';

    private const FORM = ['Content-Type' => 'multipart/form-data', 'Accept' => 'application/json'];

    private function project(): FilesystemAdapter
    {
        $this->actingAs(User::create(['name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random()]));
        $disk = Storage::fake('project-transfers');
        $disk->makeDirectory('produto/docs');
        $project = new Project;
        $project->id = 'transferencia';
        $project->name = 'Produto';
        $project->assignDirectory(realpath($disk->path('produto')));
        $project->save();

        return $disk;
    }

    public function test_exige_sessao_projeto_existente_mesma_origem_e_formato_correto(): void
    {
        foreach (['folder', 'rename', 'upload', 'download'] as $endpoint) {
            $this->postJson(self::FILES.'/'.$endpoint)->assertUnauthorized();
        }
        $disk = $this->project();
        $this->postJson('/api/projects/ausente/files/folder', ['name' => 'nova'])->assertNotFound();
        $this->post(self::FILES.'/folder', ['name' => 'nova'], self::FORM)->assertUnsupportedMediaType();
        $this->postJson(self::FILES.'/upload')->assertUnsupportedMediaType();
        $this->post(self::FILES.'/upload', ['file' => UploadedFile::fake()->create('teste.txt')],
            self::FORM + ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->post(self::FILES.'/upload', [], self::FORM)->assertUnprocessable()->assertJsonValidationErrors('file');
        $file = new UploadedFile('', 'grande.bin', error: UPLOAD_ERR_INI_SIZE, test: true);
        $this->post(self::FILES.'/upload', ['file' => $file], self::FORM)->assertStatus(413);
        $disk->assertMissing(['produto/nova', 'produto/teste.txt', 'produto/grande.bin']);
    }

    public function test_cria_pasta_e_renomeia_arquivos_e_pastas_sem_mover_nem_substituir(): void
    {
        $disk = $this->project();
        $this->postJson(self::FILES.'/folder', ['name' => ' Notas', 'path' => 'docs'])
            ->assertCreated()->assertExactJson(['name' => ' Notas']);
        self::assertDirectoryExists($disk->path('produto/docs/ Notas'));
        $disk->put('produto/docs/ Notas/revisão.txt', 'conteúdo');
        $disk->put('produto/docs/ Notas/existe', 'preservado');
        $this->postJson(self::FILES.'/folder', ['name' => 'docs'])->assertConflict();
        $this->postJson(self::FILES.'/rename', ['path' => 'docs', 'name' => ' Notas', 'newName' => 'Finais'])
            ->assertOk()->assertExactJson(['name' => 'Finais']);
        $source = ['name' => 'revisão.txt', 'path' => 'docs/Finais'];
        $this->postJson(self::FILES.'/rename', $source + ['newName' => 'existe'])->assertConflict();
        $this->postJson(self::FILES.'/rename', $source + ['newName' => 'revisão.txt'])->assertOk();
        $this->postJson(self::FILES.'/rename', $source + ['newName' => 'REVISÃO.txt'])
            ->assertOk()->assertExactJson(['name' => 'REVISÃO.txt']);
        self::assertSame('conteúdo', $disk->get('produto/docs/Finais/REVISÃO.txt'));
        self::assertSame('preservado', $disk->get('produto/docs/Finais/existe'));
        $disk->assertMissing('produto/docs/ Notas');
    }

    public function test_envio_preserva_bytes_arquivos_vazios_e_conteudo_preexistente(): void
    {
        $disk = $this->project();
        $bytes = "a\0b\xff";
        $this->post(self::FILES.'/upload', ['path' => 'docs', 'file' => UploadedFile::fake()->createWithContent('ação.dat', $bytes)], self::FORM)
            ->assertCreated()->assertExactJson(['name' => 'ação.dat']);
        $this->post(self::FILES.'/upload', ['path' => 'docs', 'file' => UploadedFile::fake()->create('ação.dat')], self::FORM)
            ->assertConflict()->assertJsonPath('message', 'Já existe um item com esse nome na pasta.');
        $this->post(self::FILES.'/upload', ['path' => '', 'file' => UploadedFile::fake()->create('vazio.txt')], self::FORM)
            ->assertCreated();
        self::assertSame($bytes, $disk->get('produto/docs/ação.dat'));
        self::assertSame('', $disk->get('produto/vazio.txt'));
        $this->post(self::FILES.'/upload', ['file' => UploadedFile::fake()->create('incompleto', 1)], self::FORM)
            ->assertUnprocessable();
        $disk->assertMissing('produto/incompleto');
    }

    public function test_validacao_recusa_nomes_invalidos_e_redirecionamento_da_gravacao(): void
    {
        $disk = $this->project();
        $disk->put('externo/fora.txt', 'fora');
        foreach ([null, '', ' ', [], '.', '..', '../externo', 'x/y', 'x\\y', "x\0y", str_repeat('x', 256)] as $name) {
            $this->postJson(self::FILES.'/folder', ['name' => $name])->assertUnprocessable();
            $this->postJson(self::FILES.'/rename', ['name' => 'docs', 'newName' => $name])->assertUnprocessable();
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $this->postJson(self::FILES.'/folder', ['name' => 'con.txt'])->assertUnprocessable();
        }
        $this->postJson(self::FILES.'/folder', ['name' => 'nova', 'path' => '../externo'])->assertUnprocessable();
        $this->postJson(self::FILES.'/folder', ['name' => 'nova', 'path' => 'ausente'])->assertForbidden();
        $this->postJson(self::FILES.'/rename', ['name' => '../externo/fora.txt', 'newName' => 'novo'])->assertUnprocessable();
        $this->post(self::FILES.'/upload', ['file' => UploadedFile::fake()->create('../fora.txt')], self::FORM)->assertUnprocessable();
        $this->post(self::FILES.'/upload', ['path' => '../externo', 'file' => UploadedFile::fake()->create('novo.txt')], self::FORM)
            ->assertUnprocessable();
        $disk->assertMissing(['externo/nova', 'externo/novo.txt', 'produto/fora.txt']);
        self::assertSame('fora', $disk->get('externo/fora.txt'));
    }

    public function test_bloqueio_do_projeto_tambem_impede_gravacoes_individuais(): void
    {
        $disk = $this->project();
        $lock = Cache::lock('project-files:transferencia', 120);
        self::assertTrue($lock->get());
        try {
            $this->postJson(self::FILES.'/folder', ['name' => 'nova'])->assertConflict();
            $this->postJson(self::FILES.'/rename', ['name' => 'docs', 'newName' => 'nova'])->assertConflict();
            $this->post(self::FILES.'/upload', ['file' => UploadedFile::fake()->create('novo.txt')], self::FORM)->assertConflict();
        } finally {
            $lock->release();
        }
        $disk->assertMissing(['produto/nova', 'produto/novo.txt']);
        self::assertDirectoryExists($disk->path('produto/docs'));
    }

    public function test_area_publica_do_madhive_aceita_arquivos_estaticos_e_recusa_scripts(): void
    {
        $disk = $this->project();
        $this->app->usePublicPath($disk->path('produto/docs'));
        $this->post(self::FILES.'/upload', ['path' => 'docs', 'file' => UploadedFile::fake()->create('dados.txt')], self::FORM)
            ->assertCreated();
        $this->post(self::FILES.'/upload', ['path' => 'docs', 'file' => UploadedFile::fake()->create('dados.php')], self::FORM)
            ->assertUnprocessable();
        $this->postJson(self::FILES.'/rename', ['path' => 'docs', 'name' => 'dados.txt', 'newName' => '.htaccess'])
            ->assertUnprocessable();
        $disk->assertMissing(['produto/docs/dados.php', 'produto/docs/.htaccess']);
        $disk->assertExists('produto/docs/dados.txt');
    }

    public function test_arquivo_avulso_e_entregue_com_o_nome_original_e_selecao_invalida_nao_produz_download(): void
    {
        $disk = $this->project();
        $disk->put('produto/docs/nota.txt', 'Nota');
        $url = self::FILES.'/download';
        $file = $this->postJson($url, ['path' => 'docs', 'items' => ['nota.txt']])->assertOk()
            ->assertDownload('nota.txt')->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Content-Type-Options', 'nosniff');
        self::assertSame('Nota', file_get_contents($file->baseResponse->getFile()->getPathname()));
        foreach ([
            [], ['items' => []], ['entries' => []], ['items' => [null]], ['entries' => [['name' => 'docs']]],
            ['items' => ['docs', 'docs']], ['items' => ['docs', 'ausente']], ['items' => ['../externo']],
            ['path' => 'outro', 'entries' => [['path' => '', 'name' => 'docs']]],
            ['path' => '..', 'items' => ['fora']], ['items' => ['docs'], 'entries' => [['path' => '', 'name' => 'docs']]],
        ] as $invalid) {
            $this->postJson($url, $invalid)->assertUnprocessable();
        }
        self::assertSame('Nota', $disk->get('produto/docs/nota.txt'));
    }

    public function test_zip_da_pasta_conserva_subpastas_vazias_e_nao_inclui_itens_vizinhos(): void
    {
        $disk = $this->project();
        $disk->put('produto/docs/nota.txt', 'Nota');
        $disk->put('produto/docs/pasta/ação.txt', 'Ação');
        $disk->makeDirectory('produto/docs/pasta/vazia');
        $disk->put('produto/docs/outro.txt', 'Outro');
        $url = self::FILES.'/download';
        $tree = ['pasta/' => '', 'pasta/vazia/' => '', 'pasta/ação.txt' => 'Ação'];
        $this->assertZip($this->postJson($url, ['path' => 'docs', 'items' => ['pasta']]), 'pasta.zip', $tree);
        $this->assertZip($this->postJson($url, ['path' => 'docs', 'items' => ['nota.txt', 'pasta']]), 'arquivos.zip',
            ['nota.txt' => 'Nota'] + $tree);
    }

    public function test_zip_da_busca_mantem_caminhos_homonimos_e_inclui_cada_descendente_uma_vez(): void
    {
        $disk = $this->project();
        $disk->put('produto/docs/a/nota.txt', 'A');
        $disk->put('produto/docs/b/nota.txt', 'B');
        $disk->put('produto/docs/b/extra.txt', 'Extra');
        $this->assertZip($this->postJson(self::FILES.'/download', ['entries' => [
            ['path' => 'docs/a', 'name' => 'nota.txt'],
            ['path' => 'docs/b', 'name' => 'nota.txt'],
            ['path' => 'docs', 'name' => 'a'],
        ]]), 'arquivos.zip', ['docs/a/' => '', 'docs/a/nota.txt' => 'A', 'docs/b/nota.txt' => 'B']);
    }

    public function test_recusa_escrita_em_atalhos_e_zip_de_arvore_com_links(): void
    {
        $disk = $this->project();
        $disk->put('externo/privado.txt', 'Privado');
        $link = $disk->path('produto/docs/atalho');
        if (PHP_OS_FAMILY === 'Windows') {
            $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
            (new Process([
                $powershell, '-NoProfile', '-NonInteractive', '-Command',
                'New-Item -ItemType Junction -Path $env:MADHIVE_TEST_LINK -Target $env:MADHIVE_TEST_TARGET -ErrorAction Stop | Out-Null',
            ], env: ['MADHIVE_TEST_LINK' => $link, 'MADHIVE_TEST_TARGET' => $disk->path('externo')], timeout: 10))->mustRun();
        } elseif (! @symlink($disk->path('externo'), $link)) {
            self::markTestSkipped('O ambiente não permite criar links simbólicos.');
        }

        try {
            $this->postJson(self::FILES.'/folder', ['path' => 'docs/atalho', 'name' => 'nova'])->assertForbidden();
            $this->postJson(self::FILES.'/create', ['path' => 'docs/atalho', 'name' => 'novo.md', 'text' => 'texto'])
                ->assertForbidden()->assertHeaderMissing('X-Edit-Version');
            $this->postJson(self::FILES.'/save', [
                'path' => 'docs/atalho', 'name' => 'privado.txt', 'text' => 'alterado', 'version' => 'original',
            ])->assertNotFound();
            $this->postJson(self::FILES.'/rename', ['path' => 'docs', 'name' => 'atalho', 'newName' => 'novo'])->assertUnprocessable();
            $this->post(self::FILES.'/upload', ['path' => 'docs/atalho', 'file' => UploadedFile::fake()->create('novo.txt')], self::FORM)
                ->assertForbidden();
            $this->postJson(self::FILES.'/download', ['items' => ['docs']])->assertForbidden();
            $disk->assertMissing(['externo/nova', 'externo/novo.txt', 'externo/novo.md']);
            self::assertSame('Privado', $disk->get('externo/privado.txt'));
        } finally {
            PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
        }
    }

    private function assertZip(TestResponse $download, string $name, array $expected): void
    {
        $download->assertOk()->assertDownload($name)->assertHeader('Content-Type', 'application/zip');
        $path = $download->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive;
        self::assertTrue($zip->open($path));
        try {
            self::assertSame(count($expected), $zip->numFiles);
            foreach ($expected as $entry => $bytes) {
                self::assertSame($bytes, $zip->getFromName($entry), $entry);
            }
        } finally {
            $zip->close();
            ob_start();
            $download->baseResponse->sendContent();
            ob_end_clean();
        }
        self::assertFileDoesNotExist($path);
    }
}
