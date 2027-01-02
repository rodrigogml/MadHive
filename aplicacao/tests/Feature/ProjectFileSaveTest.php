<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProjectFileSaveTest extends WorkspaceTestCase
{
    private const FILES = '/api/projects/editor/files/';

    private const SAVE = self::FILES.'save';

    private const CREATE = self::FILES.'create';

    private const PREVIEW = self::FILES.'preview';

    private FilesystemAdapter $disk;

    private function project(): Project
    {
        $this->actingAs(User::create(['name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random()]));
        $this->disk = Storage::fake('editor-'.getmypid());
        $this->disk->makeDirectory('produto/docs');
        $record = new Project;
        $record->id = 'editor';
        $record->name = 'Projeto';
        $record->assignDirectory(realpath($this->disk->path('produto')));
        $record->save();

        return $record;
    }

    private function version(array $target): string
    {
        $response = $this->postJson(self::PREVIEW, $target)->assertOk()->assertHeader('X-Edit-Version');
        $version = $response->headers->get('X-Edit-Version');
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $version);

        return $version;
    }

    public function test_cria_texto_codigo_e_markdown_integrais_e_devolve_a_mesma_versao_da_abertura(): void
    {
        $this->project();
        foreach ([
            ['vazio.txt', '', false],
            [' código.TS', "  const nota = '🐝';  \r\n\r\n", false],
            ['README', 'null', false],
            ['rascunho', " \n ", true],
            ['copia.bak', 'texto salvo', true],
            ['minha.extensao', 'true', true],
            ['guia.MD', "\u{FEFF}# Olá\r\n\r\n[Leia](../leia.txt)", false],
        ] as [$name, $text, $asText]) {
            $target = ['path' => 'docs', 'name' => $name, 'asText' => $asText];
            $created = $this->postJson(self::CREATE, $target + compact('text'))->assertCreated()
                ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Edit-Version')
                ->assertJsonPath('text', $text)->assertJsonPath('encoding', 'utf-8');
            if ($name === 'guia.MD') {
                $created->assertJsonPath('kind', 'markdown');
                self::assertStringContainsString('data-document-link="../leia.txt"', $created->json('html'));
            } else {
                $created->assertJsonPath('kind', 'text');
            }
            self::assertSame($text, $this->disk->get('produto/docs/'.$name));
            $this->postJson(self::PREVIEW, $target + ['paged' => true])->assertOk()
                ->assertHeader('X-Edit-Version', $created->headers->get('X-Edit-Version'))->assertExactJson($created->json());
        }
        $version = $created->headers->get('X-Edit-Version');
        $this->postJson(self::SAVE, $target + ['version' => $version, 'text' => '# Atualizado'])->assertOk();
        self::assertSame("\u{FEFF}# Atualizado", $this->disk->get('produto/docs/guia.MD'));
    }

    public function test_criacao_recusa_credenciais_binarios_nomes_invalidos_e_trechos_sem_criar_arquivos(): void
    {
        $this->postJson(self::CREATE)->assertUnauthorized();
        $this->project();
        $this->post(self::CREATE)->assertUnsupportedMediaType();
        $this->postJson(self::CREATE, [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->postJson('/api/projects/ausente/files/create')->assertNotFound();
        $this->postJson(self::CREATE, ['name' => 'nota.txt'])->assertUnprocessable();
        $input = ['name' => 'nota.txt', 'text' => 'novo'];
        foreach ([['path' => '../fora'], ['name' => '../nota.txt'], ['name' => 'x\nota.txt'], ['name' => str_repeat('a', 256)],
            ['name' => '.'], ['name' => '..'], ['name' => '   '], ['asText' => 'true'], ['asText' => ''], ['page' => []],
            ['offset' => 0], ['before' => 1], ['paged' => false], ['version' => 'anterior'], ['version' => null],
            ['asHex' => false], ['encoding' => 'utf-8'], ['text' => null], ['text' => true], ['text' => 0]] as $invalid) {
            $this->postJson(self::CREATE, $invalid + $input)->assertUnprocessable()->assertHeaderMissing('X-Edit-Version');
        }
        if (PHP_OS_FAMILY === 'Windows') {
            foreach (['NUL.txt', 'COM1.log', 'item.txt.', 'item.txt:fluxo'] as $name) {
                $this->postJson(self::CREATE, compact('name') + $input)->assertUnprocessable();
            }
        }
        $this->postJson(self::CREATE, $input + ['path' => 'ausente'])->assertForbidden();
        foreach (['.env.example', 'tokens.txt', 'copia.pem.txt', 'sistema.dll', 'apresentacao.pdf', 'foto.png', 'base.db'] as $name) {
            $this->postJson(self::CREATE, compact('name') + ['asText' => true] + $input)
                ->assertUnsupportedMediaType()->assertHeaderMissing('X-Edit-Version');
        }
        foreach (['desconhecido', 'desconhecido.abcxyz', 'copia.bak'] as $name) {
            $this->postJson(self::CREATE, compact('name') + $input)->assertUnsupportedMediaType();
        }
        foreach (["x\0y", "x\x01", '%PDF-1.7', "\u{FEFF}%PDF-1.7"] as $text) {
            $this->postJson(self::CREATE, compact('text') + $input)->assertUnsupportedMediaType();
        }
        $this->app->usePublicPath($this->disk->path('produto/docs'));
        $this->postJson(self::CREATE, ['path' => 'docs', 'name' => 'script.php'] + $input)->assertUnprocessable();
        self::assertSame([], $this->disk->allFiles());
        $this->disk->assertMissing('produto/ausente');
    }

    public function test_criacao_aplica_limites_em_bytes_antes_de_reservar_o_destino(): void
    {
        $this->project();
        config(['madhive.preview.text' => 6, 'madhive.preview.markdown' => 4]);
        foreach (['leia.txt' => 'ação', 'guia.md' => "\u{FEFF}1"] as $name => $text) {
            $this->postJson(self::CREATE, ['name' => $name, 'text' => $text.'!'])->assertStatus(413)
                ->assertHeaderMissing('X-Edit-Version');
            $this->disk->assertMissing('produto/'.$name);
            $this->postJson(self::CREATE, compact('name', 'text'))->assertCreated();
            self::assertSame($text, $this->disk->get('produto/'.$name));
        }
    }

    public function test_colisao_com_editavel_retorna_apenas_versao_e_indicador_de_bom_e_exige_salvar_para_substituir(): void
    {
        $this->project();
        $message = 'Já existe um item com esse nome na pasta.';
        foreach ([['guia.md', true, false], ['sem_extensao', false, true]] as [$name, $bom, $asText]) {
            $target = compact('name', 'asText');
            $mark = $bom ? "\u{FEFF}" : '';
            $old = $mark.'texto original';
            $this->disk->put('produto/'.$name, $old);
            $input = $target + ['text' => 'outra versão'];
            $version = $this->version($target);
            $this->postJson(self::CREATE, $input)->assertConflict()->assertExactJson(compact('message', 'bom'))
                ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('X-Edit-Version', $version);
            self::assertSame($old, $this->disk->get('produto/'.$name));
            $this->disk->put('produto/'.$name, $old.' alterado');
            $this->postJson(self::SAVE, $input + compact('version'))->assertConflict();
            self::assertSame($old.' alterado', $this->disk->get('produto/'.$name));
            $collision = $this->postJson(self::CREATE, $input)->assertConflict()->assertHeader('X-Edit-Version');
            $this->postJson(self::SAVE, $input + ['version' => $collision->headers->get('X-Edit-Version')])->assertOk();
            self::assertSame($mark.'outra versão', $this->disk->get('produto/'.$name));
        }
    }

    public function test_criacao_nao_oferece_substituir_pastas_bloqueios_e_arquivos_protegidos_ou_incompativeis(): void
    {
        $this->project();
        config(['madhive.preview.text' => 10]);
        $input = ['text' => 'novo'];
        $conflict = ['message' => 'Já existe um item com esse nome na pasta.'];
        $folder = $this->disk->path('produto/docs');
        self::assertTrue(chmod($folder, 0555));
        try {
            $this->postJson(self::CREATE, ['path' => 'docs', 'name' => 'novo.txt'] + $input)->assertForbidden()
                ->assertHeaderMissing('X-Edit-Version');
            $this->disk->assertMissing('produto/docs/novo.txt');
        } finally {
            chmod($folder, 0755);
        }
        $this->disk->makeDirectory('produto/pasta.txt');
        $this->postJson(self::CREATE, ['name' => 'pasta.txt'] + $input)->assertConflict()
            ->assertHeaderMissing('X-Edit-Version')->assertExactJson($conflict);
        foreach (['legado.txt' => "caf\xe9", 'binario.txt' => "x\0y", 'grande.txt' => '12345678901', 'utf16.txt' => "\xff\xfeA\0"] as $name => $bytes) {
            $this->disk->put('produto/'.$name, $bytes);
            $this->postJson(self::CREATE, compact('name') + $input)->assertConflict()
                ->assertHeaderMissing('X-Edit-Version')->assertExactJson($conflict);
            self::assertSame($bytes, $this->disk->get('produto/'.$name));
        }

        $file = $this->disk->path('produto/nota.txt');
        $this->disk->put('produto/nota.txt', 'anterior');
        $input['name'] = 'nota.txt';
        $lock = Cache::lock('project-files:editor', 120);
        self::assertTrue($lock->get());
        try {
            $this->postJson(self::CREATE, $input)->assertConflict()->assertHeaderMissing('X-Edit-Version')
                ->assertExactJson(['message' => 'Há outra operação de arquivos em andamento.']);
        } finally {
            $lock->release();
        }
        $handle = fopen($file, 'r+b');
        self::assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        try {
            $this->postJson(self::CREATE, $input)->assertConflict()->assertHeaderMissing('X-Edit-Version')->assertExactJson($conflict);
        } finally {
            fclose($handle);
        }
        self::assertTrue(chmod($file, 0444));
        try {
            $this->postJson(self::CREATE, $input)->assertConflict()->assertHeaderMissing('X-Edit-Version')->assertExactJson($conflict);
        } finally {
            chmod($file, 0644);
        }
        self::assertTrue(link($file, $this->disk->path('fora.txt')));
        $this->postJson(self::CREATE, $input)->assertConflict()->assertHeaderMissing('X-Edit-Version')->assertExactJson($conflict);
        self::assertSame('anterior', file_get_contents($file));
        self::assertSame('anterior', $this->disk->get('fora.txt'));
    }

    public function test_texto_detectado_em_sufixo_misto_pode_ser_salvo_com_a_versao_da_abertura(): void
    {
        $this->project();
        $this->disk->put('produto/notas.body', "anterior\n");
        $target = ['name' => 'notas.body'];
        $version = $this->version($target + ['paged' => true]);
        $text = "edição\r\n";
        $saved = $this->postJson(self::SAVE, $target + ['asText' => true] + compact('text', 'version'))
            ->assertOk()->assertHeader('X-Edit-Version')->assertJsonPath('kind', 'text')->assertJsonPath('text', $text);
        self::assertSame($text, $this->disk->get('produto/notas.body'));
        $this->postJson(self::PREVIEW, $target + ['paged' => true])->assertOk()
            ->assertHeader('X-Edit-Version', $saved->headers->get('X-Edit-Version'))->assertExactJson($saved->json());
    }

    public function test_salva_texto_utf8_exatamente_como_recebido_inclusive_vazio_e_literais_json(): void
    {
        $this->project();
        $this->disk->put('produto/docs/ ação.txt', '');
        $target = ['path' => 'docs', 'name' => ' ação.txt'];
        $version = $this->version($target);
        foreach (["   Árvore\r\n\tA \r🐝\n  ", 'null', 'true', '0', " \r\n  ", ''] as $text) {
            $response = $this->postJson(self::SAVE, $target + compact('version', 'text'))->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertExactJson(['kind' => 'text', 'text' => $text, 'encoding' => 'utf-8']);
            self::assertSame($text, $this->disk->get('produto/docs/ ação.txt'));
            $next = $response->headers->get('X-Edit-Version');
            self::assertNotSame($version, $next);
            $version = $next;
        }
        self::assertSame($version, $this->version($target + ['paged' => true]));
        self::assertSame(['produto/docs/ ação.txt'], $this->disk->files('produto/docs'));
    }

    public function test_conserva_bom_e_renderiza_markdown_com_referencias_locais_apos_salvar(): void
    {
        $this->project();
        $this->disk->put('produto/docs/Guia.md', "\u{FEFF}# Antes");
        $target = ['path' => 'docs', 'name' => 'Guia.md'];
        $version = $this->version($target + ['paged' => true]);
        $text = "# Visão\r\n\r\n[Leia](../leia.txt)\r\n<script>inativo</script>";
        $saved = $this->postJson(self::SAVE, $target + compact('version', 'text'))->assertOk()
            ->assertJsonPath('kind', 'markdown')->assertJsonPath('text', "\u{FEFF}".$text);
        self::assertStringContainsString('data-document-link="../leia.txt"', $saved->json('html'));
        self::assertStringNotContainsString('<script>', $saved->json('html'));
        self::assertSame("\u{FEFF}".$text, $this->disk->get('produto/docs/Guia.md'));
        $next = $saved->headers->get('X-Edit-Version');
        $this->postJson(self::PREVIEW, $target + ['paged' => true])->assertOk()
            ->assertHeader('X-Edit-Version', $next)->assertExactJson($saved->json());
        $double = $this->postJson(self::SAVE, $target + ['text' => "\u{FEFF}# Outro", 'version' => $next])->assertOk();
        self::assertSame("\u{FEFF}\u{FEFF}# Outro", $this->disk->get('produto/docs/Guia.md'));
        $this->postJson(self::SAVE, $target + ['text' => "\u{FEFF}# Novo", 'version' => $double->headers->get('X-Edit-Version')])->assertOk();
        self::assertSame("\u{FEFF}\u{FEFF}# Novo", $this->disk->get('produto/docs/Guia.md'));
    }

    public function test_exige_sessao_mesma_origem_json_caminhos_validos_e_texto_integral(): void
    {
        $this->postJson(self::SAVE)->assertUnauthorized();
        $this->project();
        $this->post(self::SAVE)->assertUnsupportedMediaType();
        $this->postJson(self::SAVE, [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->postJson('/api/projects/ausente/files/save')->assertNotFound();
        $this->disk->put('produto/teste.txt', 'preservar');
        $target = ['name' => 'teste.txt', 'version' => 'obsoleta', 'text' => 'novo'];
        foreach ([['path' => '../fora'], ['name' => '../teste.txt'], ['asText' => 'true'], ['asText' => ''], ['offset' => 0],
            ['page' => []], ['before' => 1], ['encoding' => 'utf-8'], ['paged' => true], ['asHex' => false],
            ['version' => null], ['text' => null], ['text' => true], ['text' => []], ['text' => 0]] as $invalid) {
            $this->postJson(self::SAVE, $invalid + $target)->assertUnprocessable();
        }
        $this->postJson(self::SAVE, ['name' => 'teste.txt', 'version' => 'v'])->assertUnprocessable();
        $this->postJson(self::SAVE, ['name' => 'teste.txt', 'text' => ''])->assertUnprocessable();
        self::assertSame('preservar', $this->disk->get('produto/teste.txt'));
    }

    public function test_revisao_verifica_todos_os_bytes_o_caminho_e_a_raiz_do_projeto(): void
    {
        $project = $this->project();
        $original = str_repeat('a', 65536);
        $this->disk->put('produto/guia.txt', $original);
        $this->disk->put('produto/docs/guia.txt', $original);
        $this->disk->put('outra/guia.txt', $original);
        $target = ['name' => 'guia.txt'];
        $version = $this->version($target);
        $input = $target + ['text' => 'minha edição', 'version' => $version];
        $this->postJson(self::SAVE, $input + ['path' => 'docs'])->assertConflict();
        self::assertSame($original, $this->disk->get('produto/docs/guia.txt'));

        // Substituição do mesmo tamanho fora do início, meio e fim usados na leitura por trechos.
        $changed = substr_replace($original, 'b', 8170, 1);
        $file = $this->disk->path('produto/guia.txt');
        $time = filemtime($file);
        $this->disk->put('produto/guia.txt', $changed);
        touch($file, $time);
        $this->postJson(self::SAVE, $input)->assertConflict()->assertJsonPath('message',
            'O arquivo mudou desde a abertura. Confira a versão atual antes de salvar novamente.');
        self::assertNotSame($version, $this->version($target));
        self::assertSame($changed, $this->disk->get('produto/guia.txt'));
        $project->assignDirectory(realpath($this->disk->path('outra')));
        $project->save();
        $this->postJson(self::SAVE, $input)->assertConflict();
        self::assertSame($original, $this->disk->get('outra/guia.txt'));
    }

    public function test_gravacao_obsoleta_e_bloqueios_concorrentes_nao_substituem_o_documento(): void
    {
        $this->project();
        $this->disk->put('produto/app.js', 'antes');
        $target = ['name' => 'app.js'];
        $input = $target + ['version' => $this->version($target), 'text' => 'depois'];
        $lock = Cache::lock('project-files:editor', 120);
        self::assertTrue($lock->get());
        try {
            $this->postJson(self::SAVE, $input)->assertConflict();
        } finally {
            $lock->release();
        }
        $file = fopen($this->disk->path('produto/app.js'), 'r+b');
        self::assertTrue(flock($file, LOCK_EX | LOCK_NB));
        try {
            $this->postJson(self::SAVE, $input)->assertConflict();
        } finally {
            fclose($file);
        }
        self::assertSame('antes', $this->disk->get('produto/app.js'));
        $this->postJson(self::SAVE, $input)->assertOk();
        $this->postJson(self::SAVE, ['text' => 'sobrepor'] + $input)->assertConflict();
        self::assertSame('depois', $this->disk->get('produto/app.js'));
        self::assertSame(['produto/app.js'], $this->disk->files('produto'));
    }

    public function test_recusa_gravar_trechos_e_ultrapassar_limites_em_bytes_inclusive_bom(): void
    {
        $this->project();
        config(['madhive.preview.text' => 6, 'madhive.preview.markdown' => 4]);
        $this->disk->put('produto/leia.txt', 'um');
        $this->disk->put('produto/guias.md', "\u{FEFF}1");
        $this->disk->put('produto/grande.md', 'aabbcc');
        $this->disk->put('produto/grande.txt', 'aabbccd');
        foreach (['grande.txt', 'grande.md'] as $name) {
            $page = $this->postJson(self::PREVIEW, compact('name') + ['paged' => true])->assertOk()
                ->assertHeaderMissing('X-Edit-Version')->assertJsonPath('kind', 'text');
            $this->postJson(self::SAVE, compact('name') + ['text' => 'x', 'version' => $page->json('page.version')])
                ->assertStatus(413);
        }
        $target = ['name' => 'leia.txt'];
        $input = $target + ['version' => $this->version($target)];
        $this->postJson(self::SAVE, $input + ['text' => 'ação!'])->assertStatus(413);
        $this->postJson(self::SAVE, $input + ['text' => 'ação'])->assertOk();
        self::assertSame('ação', $this->disk->get('produto/leia.txt'));
        $target = ['name' => 'guias.md'];
        $input = $target + ['version' => $this->version($target)];
        $this->postJson(self::SAVE, $input + ['text' => '12'])->assertStatus(413);
        self::assertSame("\u{FEFF}1", $this->disk->get('produto/guias.md'));
        $this->postJson(self::SAVE, $input + ['text' => '2'])->assertOk();
        self::assertSame("\u{FEFF}2", $this->disk->get('produto/guias.md'));
    }

    public function test_recusa_codificacoes_convertidas_conteudo_binario_nomes_protegidos_e_extensoes_binarias(): void
    {
        $this->project();
        $this->disk->put('produto/legado.txt', "caf\xe9");
        $this->postJson(self::PREVIEW, ['name' => 'legado.txt', 'paged' => true, 'encoding' => 'windows-1252'])
            ->assertOk()->assertHeaderMissing('X-Edit-Version')->assertJsonPath('text', 'café');
        $this->disk->put('produto/marca.txt', "\xff\xfeA\0");
        $this->postJson(self::PREVIEW, ['name' => 'marca.txt'])->assertOk()->assertHeaderMissing('X-Edit-Version');
        foreach (['legado.txt', 'marca.txt'] as $name) {
            $this->postJson(self::SAVE, compact('name') + ['text' => 'x', 'version' => 'v'])->assertUnsupportedMediaType();
        }

        foreach (['.env.local' => 'segredo', 'copia.pem.txt' => 'proteção', 'ficha.pdf' => 'texto',
            'dados.txt' => "A\0B", 'falso.txt' => '%PDF-1.7', 'bom.txt' => "\u{FEFF}%PDF-1.7"] as $name => $bytes) {
            $this->disk->put('produto/'.$name, $bytes);
            $this->postJson(self::PREVIEW, compact('name') + ['asText' => true])->assertHeaderMissing('X-Edit-Version');
            $this->postJson(self::SAVE, compact('name') + ['text' => 'x', 'version' => 'v', 'asText' => true])
                ->assertUnsupportedMediaType();
            self::assertSame($bytes, $this->disk->get('produto/'.$name));
        }
        $this->disk->put('produto/item.xyz', 'livre');
        $target = ['name' => 'item.xyz', 'asText' => true];
        $version = $this->version($target);
        $this->postJson(self::SAVE, ['name' => 'item.xyz', 'version' => $version, 'text' => 'a'])->assertUnsupportedMediaType();
        foreach (["x\0y", "x\x01", '%PDF-1.7', "\u{FEFF}%PDF-1.7"] as $text) {
            $this->postJson(self::SAVE, $target + compact('text', 'version'))->assertUnsupportedMediaType();
        }
        self::assertSame('livre', $this->disk->get('produto/item.xyz'));
        $this->postJson(self::SAVE, $target + ['text' => 'outro', 'version' => $version])->assertOk();
        self::assertSame('outro', $this->disk->get('produto/item.xyz'));
    }

    public function test_recusa_arquivo_removido_diretorio_link_e_substituicao_de_hard_link(): void
    {
        $this->project();
        $this->disk->put('produto/nota.txt', 'antes');
        $this->disk->put('fora.txt', 'antes');
        $target = ['name' => 'nota.txt'];
        $input = $target + ['version' => $this->version($target), 'text' => 'novo'];
        $this->disk->delete('produto/nota.txt');
        $this->postJson(self::SAVE, $input)->assertNotFound();
        $this->disk->assertMissing('produto/nota.txt');
        $this->postJson(self::SAVE, ['name' => 'docs'] + $input)->assertNotFound();
        $file = $this->disk->path('produto/nota.txt');
        $outside = $this->disk->path('fora.txt');
        if (@symlink($outside, $file)) {
            try {
                $this->postJson(self::SAVE, $input)->assertNotFound();
            } finally {
                unlink($file);
            }
        }
        self::assertTrue(link($outside, $file));
        $this->postJson(self::PREVIEW, $target)->assertOk()->assertHeaderMissing('X-Edit-Version');
        $this->postJson(self::SAVE, $input)->assertForbidden();
        self::assertSame('antes', file_get_contents($outside));
        self::assertSame('antes', file_get_contents($file));
    }

    public function test_recusa_protecao_de_escrita_e_scripts_na_pasta_publica_do_servidor(): void
    {
        $this->project();
        $this->disk->put('produto/docs/teste.php', 'original');
        $target = ['path' => 'docs', 'name' => 'teste.php'];
        $input = $target + ['version' => $this->version($target), 'text' => 'novo'];
        $file = $this->disk->path('produto/docs/teste.php');
        self::assertTrue(chmod($file, 0444));
        try {
            $this->postJson(self::PREVIEW, $target)->assertOk()->assertHeaderMissing('X-Edit-Version');
            $this->postJson(self::SAVE, $input)->assertForbidden();
        } finally {
            chmod($file, 0644);
        }
        $this->app->usePublicPath($this->disk->path('produto/docs'));
        $this->postJson(self::PREVIEW, $target)->assertOk()->assertHeaderMissing('X-Edit-Version');
        $this->postJson(self::SAVE, $input)->assertForbidden();
        self::assertSame('original', file_get_contents($file));
    }
}
