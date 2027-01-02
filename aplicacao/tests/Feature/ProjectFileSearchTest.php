<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Service\ProjectDirectory;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use UnexpectedValueException;

final class ProjectFileSearchTest extends WorkspaceTestCase
{
    private FilesystemAdapter $disk;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random(),
        ]));
        $this->disk = Storage::fake('project-file-search');
        $this->disk->makeDirectory('produto');
        $id = $this->postJson('/api/projects', [
            'name' => 'Produto', 'path' => $this->disk->path('produto'), 'logo' => null,
        ])->assertCreated()->json('id');
        $this->url = "/api/projects/$id/files";
    }

    public function test_busca_literal_na_pasta_retorna_metadados_sem_conteudo_ou_diretorio_do_servidor(): void
    {
        $this->disk->put('produto/docs/Índice[1].md', 'abc');
        $this->disk->put('produto/docs/Índice1.md', 'ab');
        $this->disk->put('produto/docs/sub/Índice[1].md', 'de');
        $this->disk->put('produto/Índice[1].md', 'f');
        touch($this->disk->path('produto/docs/Índice[1].md'), 1700000000);
        $search = http_build_query(['path' => 'docs', 'q' => 'índice[1]', 'scope' => 'folder']);
        $this->getJson($this->url.'?'.$search)->assertOk()->assertExactJson([
            'entries' => [[
                'type' => 'file', 'name' => 'Índice[1].md', 'path' => 'docs',
                'size' => 3, 'modifiedAt' => 1700000000,
            ]],
            'nextOffset' => null, 'totals' => ['directories' => 0, 'files' => 1],
        ]);
        $this->getJson($this->url.'?q=abc')->assertOk()->assertJsonCount(0, 'entries');
    }

    public function test_busca_em_todo_o_projeto_inclui_homonimos_e_ordena_por_nome_com_pastas_primeiro(): void
    {
        $this->disk->put('produto/docs/sub/guia.md', 'abc');
        $this->disk->put('produto/manual/guia.md', 'defgh');
        $this->disk->put('produto/Z-guia.txt', 'z');
        $this->disk->put('produto/guia/descartar.md', 'y');
        $this->disk->put('externo/guia.md', 'privado');
        $this->getJson($this->url.'?path=docs&scope=project&q=GUIA&sort=name&direction=desc')
            ->assertOk()->assertJsonPath('totals', ['directories' => 1, 'files' => 3])
            ->assertJsonPath('entries.0.name', 'guia')->assertJsonPath('entries.0.size', null)
            ->assertJsonPath('entries.0.path', '')->assertJsonPath('entries.1.name', 'Z-guia.txt')
            ->assertJsonPath('entries.2.path', 'docs/sub')->assertJsonPath('entries.3.path', 'manual');
        $this->getJson($this->url.'?path=docs&scope=project&q=')->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.name', 'sub')
            ->assertJsonPath('entries.0.path', 'docs');
    }

    public function test_ordenacao_por_tamanho_e_modificacao_desempata_por_nome(): void
    {
        $this->disk->makeDirectory('produto/subpasta');
        $this->disk->put('produto/a', '');
        $this->disk->put('produto/b', 'teste');
        $this->disk->put('produto/c', 'teste');
        touch($this->disk->path('produto/a'), 1700000000);
        touch($this->disk->path('produto/b'), 1600000000);
        touch($this->disk->path('produto/c'), 1800000000);

        $this->getJson($this->url.'?sort=size&direction=desc')->assertOk()
            ->assertJsonPath('entries.0.name', 'subpasta')->assertJsonPath('entries.1.name', 'b')
            ->assertJsonPath('entries.2.name', 'c')->assertJsonPath('entries.3.size', 0);
        $this->getJson($this->url.'?sort=modifiedAt&direction=asc')->assertOk()
            ->assertJsonPath('entries.0.name', 'subpasta')->assertJsonPath('entries.1.name', 'b')
            ->assertJsonPath('entries.2.name', 'a')->assertJsonPath('entries.3.name', 'c');
        $this->getJson($this->url.'?sort=modifiedAt&direction=desc')->assertOk()
            ->assertJsonPath('entries.0.name', 'subpasta')->assertJsonPath('entries.1.name', 'c')
            ->assertJsonPath('entries.2.name', 'a')->assertJsonPath('entries.3.name', 'b');
    }

    public function test_selecionar_todos_inclui_o_restante_da_consulta_filtrada_e_ordenada(): void
    {
        $this->disk->put('produto/outro.md', 'não corresponde');
        $this->disk->makeDirectory('produto/docs');
        for ($index = 0; $index < 2001; $index++) {
            touch($this->disk->path(sprintf('produto/docs/parte-%04d.md', $index)));
        }
        $query = $this->url.'?scope=project&q=parte&direction=desc';
        $this->getJson($query)->assertOk()->assertJsonPath('nextOffset', 2000)
            ->assertJsonCount(2000, 'entries')->assertJsonPath('totals.files', 2001)
            ->assertJsonPath('entries.0.name', 'parte-2000.md');
        $this->getJson($query.'&offset=2000')->assertOk()->assertJsonPath('nextOffset', null)
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.name', 'parte-0000.md');
        $this->getJson($query.'&all=1')->assertOk()->assertJsonPath('nextOffset', null)
            ->assertJsonCount(2001, 'entries')->assertJsonPath('entries.2000.name', 'parte-0000.md');
    }

    public function test_recusa_parametros_invalidos_e_caminho_fora_da_raiz_mesmo_na_busca_recursiva(): void
    {
        $this->getJson($this->url.'?q[]=x&scope=all&sort=d&direction=down&all=y')
            ->assertUnprocessable()->assertJsonValidationErrors(['q', 'scope', 'sort', 'direction', 'all']);
        $this->getJson($this->url.'?q='.str_repeat('x', 256))->assertUnprocessable()->assertJsonValidationErrors('q');
        $this->getJson($this->url.'?scope=project&q=teste&path=../externo')
            ->assertUnprocessable()->assertJsonValidationErrors('path');
        $this->getJson($this->url.'?scope=folder&q=teste&path=ausente')->assertForbidden();
    }

    public function test_busca_ignora_atalhos_e_percurso_estrito_recusa_a_arvore(): void
    {
        $this->disk->put('produto/docs/guia.md', 'primeiro');
        $this->disk->put('externo/guia.md', 'privado');
        $link = $this->disk->path('produto/docs/atalho');
        if (PHP_OS_FAMILY === 'Windows') {
            $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
            (new Process([
                $powershell, '-NoProfile', '-NonInteractive', '-Command',
                'New-Item -ItemType Junction -Path $env:MADHIVE_TEST_LINK -Target $env:MADHIVE_TEST_TARGET -ErrorAction Stop | Out-Null',
            ], env: ['MADHIVE_TEST_LINK' => $link, 'MADHIVE_TEST_TARGET' => $this->disk->path('externo')]))->mustRun();
        } elseif (! @symlink($this->disk->path('externo'), $link)) {
            self::markTestSkipped('O ambiente não permite criar links simbólicos.');
        }
        try {
            $this->getJson($this->url.'?scope=project&q=guia&all=1')->assertOk()
                ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.path', 'docs');
            $this->expectException(UnexpectedValueException::class);
            iterator_to_array(app(ProjectDirectory::class)->projectTree(realpath($this->disk->path('produto')), true));
        } finally {
            PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
        }
    }
}
