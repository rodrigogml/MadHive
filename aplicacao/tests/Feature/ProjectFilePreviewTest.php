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
        $disk = Storage::fake('project-previews');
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
        self::assertStringContainsString('<h1 data-document-heading="visão-geral">Visão geral</h1>', $html);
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

    public function test_rejeita_formatos_nao_suportados_e_extensoes_incompativeis_com_o_conteudo(): void
    {
        $disk = $this->project();
        foreach ([
            'binario.txt' => "a\0b", 'invalido.md' => "\xff", 'falso.pdf' => 'texto',
            'arte.png' => '<svg />', 'arte.svg' => '<svg />', 'foto.jpg' => 'GIF89a'.pack('vv', 2, 2),
        ] as $name => $bytes) {
            $disk->put('produto/'.$name, $bytes);
            $this->postJson(self::URL, ['name' => $name])->assertUnsupportedMediaType();
        }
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
}
