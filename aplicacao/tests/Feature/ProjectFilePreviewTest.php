<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProjectFilePreviewTest extends PilotTestCase
{
    private const URL = '/api/projects/leitura/files/preview';

    private function project(): FilesystemAdapter
    {
        $this->actingAs(User::create(['name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random()]));
        $disk = Storage::fake('project-previews-'.getmypid());
        $disk->makeDirectory('produto/docs');
        $project = new Project;
        $project->id = 'leitura';
        $project->name = 'Produto';
        $project->assignDirectory(realpath($disk->path('produto')));
        $project->save();

        return $disk;
    }

    public function test_requer_sessao_json_mesma_origem_e_um_arquivo_regular_dentro_do_projeto(): void
    {
        $this->postJson(self::URL)->assertUnauthorized();
        $disk = $this->project();
        $disk->put('externo/privado.txt', 'Sigiloso');
        $this->postJson('/api/projects/ausente/files/preview')->assertNotFound();
        $this->post(self::URL)->assertUnsupportedMediaType();
        $this->postJson(self::URL, [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        foreach ([null, '', [], '..', '../externo/privado.txt', 'docs\a.txt', "a\0.txt"] as $name) {
            $this->postJson(self::URL, ['name' => $name])->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        foreach (['../externo', '/externo', 'C:\externo', 'docs//itens'] as $path) {
            $this->postJson(self::URL, ['path' => $path, 'name' => 'privado.txt'])
                ->assertUnprocessable()->assertJsonValidationErrors('path')->assertDontSee('Sigiloso');
        }
        foreach ([['name' => 'docs'], ['name' => 'ausente.md'], ['path' => 'ausente', 'name' => 'a.txt']] as $item) {
            $this->postJson(self::URL, $item)->assertNotFound()
                ->assertExactJson(['message' => 'Arquivo indisponível. Atualize a lista e tente novamente.']);
        }
    }

    public function test_texto_preserva_espacos_acentos_quebras_de_linha_e_distingue_homonimos_da_busca(): void
    {
        $disk = $this->project();
        $text = "  Olá!\r\n<em>literal</em>\t \n".str_repeat('é', 32768);
        $disk->put('produto/ ação.TxT', '');
        $disk->put('produto/docs/ ação.TxT', $text);
        $this->postJson(self::URL, ['path' => 'docs', 'name' => ' ação.TxT'])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertExactJson(['kind' => 'text', 'text' => $text]);
        $this->postJson(self::URL, ['path' => null, 'name' => ' ação.TxT'])->assertOk()
            ->assertExactJson(['kind' => 'text', 'text' => '']);
        self::assertSame($text, $disk->get('produto/docs/ ação.TxT'));
    }

    public function test_markdown_entrega_fonte_intacta_e_leitura_sem_executar_html(): void
    {
        $disk = $this->project();
        $text = "\xEF\xBB\xBF# Visão geral\r\n\r\n[Nota](../nota.txt)\r\n\r\n<script>alert(1)</script>";
        $disk->put('produto/docs/guia.MARKDOWN', $text);
        $disk->put('produto/vazio.md', '');
        $response = $this->postJson(self::URL, ['path' => 'docs', 'name' => 'guia.MARKDOWN'])
            ->assertOk()->assertJsonPath('kind', 'markdown')->assertJsonPath('text', $text);
        $html = $response->json('html');
        self::assertStringContainsString('<h1 data-document-heading="visão-geral" data-source-line="1" data-source-end="1">Visão geral</h1>', $html);
        self::assertStringContainsString('data-document-link="../nota.txt"', $html);
        self::assertStringContainsString('&lt;script&gt;', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertSame($text, $disk->get('produto/docs/guia.MARKDOWN'));
        $this->postJson(self::URL, ['name' => 'vazio.md'])->assertOk()
            ->assertExactJson(['kind' => 'markdown', 'text' => '', 'html' => '']);
    }

    public function test_pdf_e_imagens_entregam_bytes_do_item_solicitado_com_tipo_verificado(): void
    {
        $disk = $this->project();
        $image = imagecreatetruecolor(2, 2);
        $samples = ['Leitura.PDF' => ['application/pdf', "%PDF-1.7\n%%EOF"]];
        foreach (['png', 'jpeg', 'webp', 'gif'] as $format) {
            ob_start();
            ('image'.$format)($image);
            $samples['arte.'.$format] = ['image/'.$format, ob_get_clean()];
        }
        $samples['arte.JPG'] = $samples['arte.jpeg'];
        foreach ($samples as $name => [$mime, $bytes]) {
            $disk->put('produto/docs/'.$name, $bytes);
            $response = $this->postJson(self::URL, ['path' => 'docs', 'name' => $name])->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Content-Type', $mime);
            self::assertSame($bytes, file_get_contents($response->baseResponse->getFile()->getPathname()));
        }
    }

    public function test_sufixos_mistos_servem_pdf_imagem_audio_video_e_fonte_pelo_conteudo_validado(): void
    {
        $disk = $this->project();
        foreach ([
            'guia.DaT' => ['application/pdf', "%PDF-1.7\n%%EOF"],
            'arte.model' => ['image/png', file_get_contents(base_path('docs/conhecimento/menu.png'))],
            'som.body' => ['audio/wav', 'RIFF'.pack('V', 36).'WAVEfmt '.str_repeat("\0", 28)],
            'video.cache' => ['video/mp4', pack('N', 20).'ftypisom'.pack('N', 0).'mp42'],
            'fonte.pth' => ['font/woff2', file_get_contents(base_path('../prototipos/assets/inter.woff2'))],
        ] as $name => [$mime, $bytes]) {
            $disk->put('produto/docs/'.$name, $bytes);
            $response = $this->postJson(self::URL, ['path' => 'docs', 'name' => $name, 'paged' => true])
                ->assertOk()->assertHeader('Content-Type', $mime)->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeaderMissing('X-Edit-Version');
            self::assertSame($bytes, file_get_contents($response->baseResponse->getFile()->getPathname()));
        }
        config(['madhive.preview.pdf' => 5]);
        $target = ['path' => 'docs', 'name' => 'guia.DaT'];
        $this->postJson(self::URL, $target)->assertStatus(413);
        $this->postJson(self::URL, $target + ['paged' => true])->assertOk()
            ->assertHeader('X-Preview-Fallback', '413')->assertHeader('X-Preview-Version')
            ->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', bin2hex("%PDF-1.7\n%%EOF"));
    }

    public function test_sufixos_mistos_preservam_texto_vazio_bom_e_paginacao_com_versao(): void
    {
        $disk = $this->project();
        $disk->put('produto/vazio.tmp', '');
        $this->postJson(self::URL, ['name' => 'vazio.tmp', 'paged' => true])->assertOk()
            ->assertExactJson(['kind' => 'text', 'text' => '', 'encoding' => 'utf-8']);
        $text = "\u{FEFF}Olá";
        $disk->put('produto/legado.nib', mb_convert_encoding($text, 'UTF-16LE', 'UTF-8'));
        $this->postJson(self::URL, ['name' => 'legado.nib', 'paged' => true])->assertOk()
            ->assertHeaderMissing('X-Edit-Version')->assertExactJson(['kind' => 'text', 'text' => $text, 'encoding' => 'utf-16le']);

        config(['madhive.preview.text' => 5]);
        $disk->put('produto/notas.dat', "Olá\n🐝");
        $request = ['name' => 'notas.dat', 'paged' => true];
        $first = $this->postJson(self::URL, $request)->assertOk()->assertHeaderMissing('X-Edit-Version')
            ->assertJsonPath('kind', 'text')->assertJsonPath('text', "Olá\n")->assertJsonPath('page.end', 5);
        $next = $request + ['offset' => 5, 'version' => $first->json('page.version')];
        $this->postJson(self::URL, $next)->assertOk()->assertJsonPath('text', '🐝');
        $disk->put('produto/notas.dat', "%PDF-1.7\n%%EOF");
        $this->postJson(self::URL, $next)->assertConflict();
    }

    public function test_sufixos_mistos_preservam_a_inspecao_dos_bytes_e_as_escolhas_manuais(): void
    {
        $disk = $this->project();
        $request = ['name' => 'item.dat', 'paged' => true];
        $bytes = str_repeat("\0\x01", 2048);
        $disk->put('produto/item.dat', $bytes.'fim');
        $first = $this->postJson(self::URL, $request)->assertOk()->assertHeader('X-Preview-Version')
            ->assertHeader('X-Preview-Fallback', '415')
            ->assertHeaderMissing('X-Edit-Version')->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', bin2hex($bytes));
        $next = $request + ['asHex' => true, 'offset' => 4096, 'version' => $first->headers->get('X-Preview-Version')];
        $this->postJson(self::URL, $next)->assertOk()->assertJsonPath('bytes', bin2hex('fim'));
        $this->postJson(self::URL, $request + ['asText' => true])->assertUnsupportedMediaType();
        $disk->put('produto/item.dat', "\x89PNG\r\n\x1a\n");
        $this->postJson(self::URL, $next)->assertConflict();
        $this->postJson(self::URL, $request)->assertOk()->assertJsonPath('kind', 'binary')
            ->assertJsonPath('bytes', '89504e470d0a1a0a');
        $disk->put('produto/item.dat', "caf\xe9");
        $this->postJson(self::URL, $request)->assertOk()->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', '636166e9');
        $this->postJson(self::URL, $request + ['asText' => true])->assertUnsupportedMediaType()->assertJsonPath('code', 'encoding');
        $this->postJson(self::URL, $request + ['asText' => true, 'encoding' => 'windows-1252'])
            ->assertOk()->assertJsonPath('text', 'café');
        $disk->put('produto/item.dat', 'true');
        $this->postJson(self::URL, $request)->assertOk()->assertJsonPath('kind', 'text')->assertJsonPath('text', 'true');
        $this->postJson(self::URL, $request + ['asHex' => true])->assertOk()->assertJsonPath('bytes', bin2hex('true'));
    }

    public function test_sufixos_mistos_respeitam_bloqueios_e_nomes_convencionais_antes_de_detectar_o_conteudo(): void
    {
        $disk = $this->project();
        foreach (['copia.PeM.dat', '.env.tmp', 'credentials.cache'] as $name) {
            $disk->put('produto/'.$name, "%PDF-1.7\n%%EOF");
            $this->postJson(self::URL, ['name' => $name, 'paged' => true])->assertUnsupportedMediaType()
                ->assertJsonMissingPath('bytes')->assertHeaderMissing('X-Edit-Version');
        }
        $disk->put('produto/.phpunit.result.cache', "\0\x01");
        $this->postJson(self::URL, ['name' => '.phpunit.result.cache', 'paged' => true])->assertUnsupportedMediaType();
    }

    public function test_deteccao_abrange_sufixos_binarios_do_inventario_e_arquivos_sem_extensao(): void
    {
        $disk = $this->project();
        foreach (['relatorio', '.avulso', 'copia.BaK'] as $name) {
            $disk->put('produto/'.$name, "%PDF-1.7\n%%EOF");
            $request = ['name' => $name, 'paged' => true];
            $this->postJson(self::URL, $request)->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->postJson(self::URL, $request + ['asHex' => true])->assertOk()->assertJsonPath('kind', 'binary');
        }
        foreach (['sem-sufixo', 'estado.sav'] as $name) {
            $disk->put('produto/'.$name, 'registro');
            $this->postJson(self::URL, ['name' => $name, 'paged' => true])->assertOk()
                ->assertExactJson(['kind' => 'text', 'text' => 'registro', 'encoding' => 'utf-8']);
        }
        foreach (['objeto', 'item.uniqueid46'] as $name) {
            $disk->put('produto/'.$name, "\0\xff");
            $request = ['name' => $name, 'paged' => true];
            $this->postJson(self::URL, $request)->assertOk()->assertHeaderMissing('X-Edit-Version')
                ->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', '00ff');
            $this->postJson(self::URL, $request + ['asText' => true])->assertUnsupportedMediaType();
        }
        foreach (['credentials', '.env', 'privada.pem.bak', 'item.uniqueid47', 'README'] as $name) {
            $disk->put('produto/'.$name, "\0\xff");
            $this->postJson(self::URL, ['name' => $name, 'paged' => true])->assertUnsupportedMediaType()
                ->assertJsonMissingPath('bytes');
        }
    }

    public function test_rejeita_formatos_nao_suportados_e_extensoes_incompativeis_com_o_conteudo(): void
    {
        $disk = $this->project();
        foreach ([
            'binario.txt' => "a\0b", 'copia.old' => "a\0b", 'invalido.md' => "\xff", 'falso.pdf' => 'texto',
            'arte.png' => '<svg />', 'arte.desconhecida' => '<svg />', 'foto.jpg' => 'GIF89a'.pack('vv', 2, 2),
        ] as $name => $bytes) {
            $disk->put('produto/'.$name, $bytes);
            $this->postJson(self::URL, ['name' => $name])->assertUnsupportedMediaType();
        }
    }

    public function test_inspecao_preserva_bytes_posicoes_e_a_versao_sem_executar_ou_seguir_o_conteudo(): void
    {
        $disk = $this->project();
        $first = str_repeat("\0\xff\x01A", 1024);
        $disk->put('produto/programa.class', $first.'fim');
        $params = ['name' => 'programa.class', 'paged' => true];
        $response = $this->postJson(self::URL, $params)->assertOk()->assertHeader('X-Preview-Version')
            ->assertExactJson(['kind' => 'binary', 'bytes' => bin2hex($first), 'offset' => 0, 'limit' => 4096, 'size' => 4099]);
        $version = $response->headers->get('X-Preview-Version');
        $this->postJson(self::URL, $params + ['offset' => 4096, 'version' => $version])->assertOk()
            ->assertHeader('X-Preview-Version', $version)->assertJsonPath('bytes', bin2hex('fim'));
        $this->postJson(self::URL, $params + ['offset' => 4099])->assertUnprocessable();
        $disk->put('produto/programa.class', $first.'abc');
        $this->postJson(self::URL, $params + ['offset' => 4096, 'version' => $version])->assertConflict();
        foreach (['cache.pyc', 'tipo.xsb', 'programa.exe', 'arquivo.svgz', 'vazio.bin'] as $name) {
            $disk->put('produto/'.$name, '');
            $this->postJson(self::URL, compact('name'))->assertOk()->assertJsonPath('bytes', '')->assertJsonPath('size', 0);
        }
    }

    public function test_hexadecimal_e_explicito_para_desconhecidos_e_respeita_as_mesmas_restricoes_de_acesso(): void
    {
        $disk = $this->project();
        foreach (['misto.xyz', 'sem-sufixo', 'dados.txt', 'foto.png', 'folha.xlsx', 'guia.pdf'] as $name) {
            $disk->put('produto/'.$name, "\xff\0<>");
            $this->postJson(self::URL, ['name' => $name, 'asHex' => true])->assertOk()
                ->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', 'ff003c3e');
        }
        foreach (['.ENV.example', 'tokens.css.bak', 'id_rsa', 'backup.PeM.txt', 'senha.p12', 'backup.enc'] as $name) {
            $disk->put('produto/'.$name, 'reservado');
            $this->postJson(self::URL, ['name' => $name, 'asHex' => true])->assertUnsupportedMediaType()
                ->assertJsonMissingPath('bytes');
        }
        foreach ([['asText' => true], ['sheet' => 1], ['asHex' => 'yes'], ['offset' => 1], ['name' => '../exterior']] as $invalid) {
            $this->postJson(self::URL, $invalid + ['name' => 'misto.xyz', 'asHex' => true])->assertUnprocessable();
        }
    }

    public function test_catalogo_sqlite_pagina_apenas_o_esquema_de_uma_copia_e_preserva_o_original(): void
    {
        $disk = $this->project();
        $file = $disk->path('produto/dados.db');
        $db = new \SQLite3($file);
        $db->exec("CREATE TABLE frutas (nome TEXT); INSERT INTO frutas VALUES ('dado privado')");
        $db->exec('CREATE INDEX por_nome ON frutas (nome); CREATE VIEW nomes AS SELECT * FROM frutas');
        $db->exec('CREATE TRIGGER copia AFTER INSERT ON frutas BEGIN DELETE FROM frutas; END');
        for ($i = 0; $i < 47; $i++) {
            $db->exec("CREATE TABLE t$i (campo TEXT)");
        }
        $db->close();
        $hash = hash_file('sha256', $file);
        $params = ['name' => 'dados.db', 'paged' => true];
        $response = $this->postJson(self::URL, $params)->assertOk()->assertJsonPath('kind', 'sqlite')
            ->assertJsonCount(50, 'entries')->assertJsonPath('total', 51)->assertJsonPath('entries.0.name', 'frutas')
            ->assertJsonPath('entries.1.type', 'index')->assertJsonPath('entries.2.type', 'view')
            ->assertJsonPath('entries.3.type', 'trigger')->assertJsonPath('entries.3.owner', 'frutas')
            ->assertDontSee('dado privado');
        $version = $response->headers->get('X-Preview-Version');
        $this->postJson(self::URL, $params + compact('version') + ['offset' => 50])->assertOk()
            ->assertJsonCount(1, 'entries')->assertJsonPath('entries.0.name', 't46');
        $this->postJson(self::URL, $params + ['offset' => 51])->assertUnprocessable();
        self::assertSame($hash, hash_file('sha256', $file));
        self::assertSame(['produto/dados.db'], $disk->files('produto'));
        $disk->copy('produto/dados.db', 'produto/esquema.cache');
        $this->postJson(self::URL, ['name' => 'esquema.cache', 'paged' => true])->assertOk()
            ->assertHeader('X-Preview-Version')->assertJsonPath('kind', 'sqlite')->assertJsonPath('entries.0.name', 'frutas')
            ->assertDontSee('dado privado');
        foreach (['-wal', '-journal'] as $suffix) {
            $disk->put('produto/dados.db'.$suffix, 'ativo');
            $this->postJson(self::URL, $params)->assertUnsupportedMediaType();
            $disk->delete('produto/dados.db'.$suffix);
        }
        foreach (['outra base', "SQLite format 3\0".str_repeat('x', 1024)] as $invalid) {
            $disk->put('produto/dados.db', $invalid);
            $this->postJson(self::URL, $params)->assertUnsupportedMediaType();
            $this->postJson(self::URL, $params + ['asHex' => true])->assertOk()->assertJsonPath('bytes', bin2hex($invalid));
        }
    }

    public function test_sufixos_encontrados_apenas_vazios_tambem_permitem_inspecionar_dados_sinteticos(): void
    {
        $disk = $this->project();
        foreach (['db-journal', 'journal', 'hit', 'uncertain', 'out'] as $suffix) {
            $name = 'teste.'.$suffix;
            $request = ['name' => $name, 'paged' => true];
            $disk->put('produto/'.$name, '');
            $this->postJson(self::URL, $request)->assertOk()
                ->assertJsonPath('kind', $suffix === 'db-journal' ? 'binary' : 'text');
            $disk->put('produto/'.$name, "\0\xffA");
            $this->postJson(self::URL, $request)->assertOk()
                ->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', '00ff41');
            $this->postJson(self::URL, $request + ['asHex' => true])->assertOk()
                ->assertJsonPath('kind', 'binary')->assertJsonPath('bytes', '00ff41');
        }
    }

    public function test_sufixo_worktree_usa_um_exemplo_sintetico_sem_ler_configuracoes_reais_do_git(): void
    {
        $disk = $this->project();
        $disk->put('produto/exemplo.worktree', 'teste');
        $this->postJson(self::URL, ['name' => 'exemplo.worktree', 'paged' => true])->assertOk()
            ->assertJsonPath('kind', 'text')->assertJsonPath('text', 'teste');
        $this->postJson(self::URL, ['name' => 'exemplo.worktree', 'asText' => true])->assertOk()
            ->assertJsonPath('text', 'teste');
        $this->postJson(self::URL, ['name' => 'exemplo.worktree', 'asHex' => true])->assertOk()
            ->assertJsonPath('bytes', bin2hex('teste'));
    }

    public function test_pacote_confere_a_versao_e_permite_inspecionar_os_bytes_se_a_leitura_falhar(): void
    {
        $disk = $this->project();
        $zip = new \ZipArchive;
        $zip->open($disk->path('produto/pacote.jar'), \ZipArchive::CREATE);
        $zip->addFromString('leia.txt', 'conteúdo');
        $zip->close();
        $params = ['name' => 'pacote.jar', 'paged' => true];
        $response = $this->postJson(self::URL, $params)->assertOk()->assertJsonPath('kind', 'archive')
            ->assertJsonPath('entries.0.name', 'leia.txt')->assertDontSee('conteúdo');
        $disk->copy('produto/pacote.jar', 'produto/pacote.tmp');
        $this->postJson(self::URL, ['name' => 'pacote.tmp', 'paged' => true])->assertOk()
            ->assertHeader('X-Preview-Version')->assertJsonPath('kind', 'archive')->assertJsonPath('entries.0.name', 'leia.txt')
            ->assertDontSee('conteúdo');
        $version = $response->headers->get('X-Preview-Version');
        $disk->put('produto/pacote.jar', 'falha');
        $this->postJson(self::URL, $params + compact('version'))->assertConflict();
        $this->postJson(self::URL, $params)->assertUnsupportedMediaType();
        $this->postJson(self::URL, $params + ['asHex' => true])->assertOk()->assertJsonPath('bytes', bin2hex('falha'));
    }

    public function test_limites_sao_independentes_por_tipo_e_medidos_em_bytes(): void
    {
        $disk = $this->project();
        config(['madhive.preview.text' => 2, 'madhive.preview.markdown' => 3,
            'madhive.preview.pdf' => 4, 'madhive.preview.image' => 5]);
        $disk->put('produto/limite.txt', 'é');
        $this->postJson(self::URL, ['name' => 'limite.txt'])->assertOk()->assertJsonPath('text', 'é');
        foreach (['a.txt' => 'éa', 'a.md' => 'éé', 'a.pdf' => '%PDF-', 'a.gif' => 'GIF89a'] as $name => $bytes) {
            $disk->put('produto/'.$name, $bytes);
            $this->postJson(self::URL, ['name' => $name])->assertStatus(413);
        }
    }

    public function test_arquivos_reconhecidos_por_nome_sufixo_e_padrao_preservam_a_fonte_literal(): void
    {
        $disk = $this->project();
        $source = "<svg onload=\"alert(1)\"></svg>\r\n\t  ";
        foreach ([
            '.gitignore', 'Dockerfile.dev', 'app.LOG.11', 'pagina.blade.PHP', 'arte.SVG', 'dados.json', 'tokens.css',
            'modelo.in', 'painel.COMPONENT', 'comando.1', 'rascunho.old', 'servico.example', 'guia.markdown-it',
        ] as $name) {
            $disk->put('produto/'.$name, $source);
            $this->postJson(self::URL, ['name' => $name, 'paged' => true])->assertOk()
                ->assertExactJson(['kind' => 'text', 'text' => $source, 'encoding' => 'utf-8']);
        }
        $disk->put('produto/guia.MDOWN', '# Seção');
        $this->postJson(self::URL, ['name' => 'guia.MDOWN'])->assertOk()
            ->assertJsonPath('kind', 'markdown')->assertJsonPath('text', '# Seção');
    }

    public function test_leitura_explicita_permite_desconhecido_sem_liberar_nomes_sensiveis_ou_binarios(): void
    {
        $disk = $this->project();
        $disk->put('produto/item.xyz', 'registro');
        $this->postJson(self::URL, ['name' => 'item.xyz'])->assertUnsupportedMediaType();
        $this->postJson(self::URL, ['name' => 'item.xyz', 'asText' => true])->assertOk()
            ->assertExactJson(['kind' => 'text', 'text' => 'registro']);
        foreach (['.ENV.example', 'CredENtials.JSON', 'backup.PeM.txt', '.git-credentials.txt', 'Dockerfile.exe',
            'tokens.json', 'tokens.css.txt', 'chave.key', 'logo.png', 'docs.pdf', 'pacote.zip'] as $name) {
            $disk->put('produto/'.$name, 'Reservado');
            $this->postJson(self::URL, ['name' => $name, 'asText' => true, 'paged' => true, 'encoding' => 'windows-1252'])
                ->assertUnsupportedMediaType()->assertJsonMissingPath('code')->assertDontSee('Reservado');
        }
        $this->postJson(self::URL, ['name' => '.ENV.example'])->assertUnsupportedMediaType();
        $this->postJson(self::URL, ['name' => 'backup.PeM.txt'])->assertUnsupportedMediaType();
    }

    public function test_codificacao_ambigua_solicita_escolha_e_mantem_os_bytes_no_disco(): void
    {
        $disk = $this->project();
        $disk->put('produto/custos.csv', "Pre\xE7o: \x80");
        $request = ['name' => 'custos.csv', 'paged' => true];
        $this->postJson(self::URL, $request)->assertUnsupportedMediaType()->assertJsonPath('code', 'encoding');
        $this->postJson(self::URL, $request + ['encoding' => 'windows-1252'])->assertOk()
            ->assertExactJson(['kind' => 'text', 'encoding' => 'windows-1252', 'text' => 'Preço: €']);
        self::assertSame("Pre\xE7o: \x80", $disk->get('produto/custos.csv'));
    }

    public function test_markdown_grande_entrega_somente_texto_e_detecta_rotacao_antes_do_proximo_trecho(): void
    {
        $disk = $this->project();
        config(['madhive.preview.markdown' => 5]);
        $disk->put('produto/guia.md', "# A\r\nB🐝");
        $request = ['name' => 'guia.md', 'paged' => true];
        $this->postJson(self::URL, ['name' => 'guia.md'])->assertStatus(413);
        $first = $this->postJson(self::URL, $request)->assertOk()->assertJsonMissingPath('html')
            ->assertJsonPath('kind', 'text')->assertJsonPath('text', "# A\r\n")
            ->assertJsonPath('page.start', 0)->assertJsonPath('page.end', 5)->assertJsonPath('page.size', 10);
        $version = $first->json('page.version');
        $next = $request + ['offset' => 5, 'version' => $version];
        $this->postJson(self::URL, $next)->assertOk()->assertJsonPath('text', 'B🐝');
        $this->postJson(self::URL, $request + ['before' => 10, 'version' => $version])->assertOk()
            ->assertJsonPath('text', 'B🐝')->assertJsonPath('page.start', 5);
        $disk->put('produto/guia.md', "# B\r\nC🐝");
        $this->postJson(self::URL, $next)->assertConflict()->assertJsonMissingPath('text');
        $disk->put('produto/guia.md', 'curto');
        $this->postJson(self::URL, $next)->assertConflict();
        $this->postJson(self::URL, $request)->assertOk()->assertJsonPath('kind', 'markdown')->assertJsonMissingPath('page');
    }

    public function test_valida_opcoes_e_recusa_posicoes_no_meio_do_caractere_ou_da_quebra(): void
    {
        $disk = $this->project();
        config(['madhive.preview.text' => 4]);
        $disk->put('produto/leitura.log', "é\r\nfim");
        foreach ([['asText' => 1], ['paged' => 'true'], ['encoding' => 'auto'], ['encoding' => null],
            ['version' => []], ['offset' => 0, 'before' => 5], ['offset' => -1], ['offset' => 1.25],
            ['offset' => 1], ['before' => 3], ['offset' => 7], ['before' => 0], ['before' => 8]] as $options) {
            $this->postJson(self::URL, $options + ['name' => 'leitura.log', 'paged' => true])->assertUnprocessable();
        }
    }
}
