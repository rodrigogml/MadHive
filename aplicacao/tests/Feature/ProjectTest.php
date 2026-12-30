<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;

final class ProjectTest extends PilotTestCase
{
    private function signIn(): void
    {
        $this->actingAs(User::create([
            'name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random(),
        ]));
    }

    public function test_projetos_e_piloto_exigem_autenticacao(): void
    {
        $this->get('/piloto')->assertRedirect('/login');
        $this->getJson('/api/projects')->assertUnauthorized();
        $this->getJson('/api/projects/madhive/briefing')->assertUnauthorized();
        $this->getJson('/api/projects/madhive/briefing/knowledge')->assertUnauthorized();
        $this->getJson('/api/projects/madhive')->assertUnauthorized();
        $this->getJson('/api/projects/madhive/logo')->assertUnauthorized();
        $this->getJson('/api/projects/madhive/files')->assertUnauthorized();
        $this->postJson('/api/projects/madhive/files', [])->assertUnauthorized();
        $this->postJson('/api/projects')->assertUnauthorized();
        $this->putJson('/api/projects/madhive')->assertUnauthorized();
        $this->deleteJson('/api/projects/madhive')->assertUnauthorized();
    }

    public function test_o_conteudo_para_compartilhar_exige_sessao_e_entrega_so_o_arquivo_escolhido(): void
    {
        $this->signIn();
        $disk = Storage::fake('file-sharing');
        $disk->put('produto/docs/a.txt', 'primeiro');
        $disk->put('produto/docs/b.txt', 'segundo');
        $disk->makeDirectory('produto/docs/subpasta');
        $id = $this->postJson('/api/projects', ['name' => 'Produto', 'path' => $disk->path('produto'), 'logo' => null])
            ->assertCreated()->json('id');
        $url = "/api/projects/$id/files/share-content";
        $this->postJson($url, ['path' => 'docs', 'name' => 'subpasta'])->assertNotFound();
        $this->postJson($url, ['path' => '../outro', 'name' => 'a.txt'])->assertUnprocessable();
        $download = $this->postJson($url, ['path' => 'docs', 'name' => 'a.txt'])
            ->assertOk()->assertDownload('a.txt')->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('Content-Type', 'text/plain; charset=utf-8');
        self::assertSame('primeiro', file_get_contents($download->baseResponse->getFile()->getPathname()));
        $this->getJson("/api/projects/$id/files/download?path=docs&name=a.txt")->assertMethodNotAllowed();
        auth()->logout();
        $this->postJson($url, ['path' => 'docs', 'name' => 'a.txt'])->assertUnauthorized();
    }

    public function test_operacoes_de_arquivos_resolvem_conflitos_e_preservam_o_escopo_do_projeto(): void
    {
        $this->signIn();
        $disk = Storage::fake('file-operations');
        $disk->put('produto/docs/leia.md', 'original');
        $disk->put('produto/destino/leia.md', 'destino');
        $disk->put('produto/docs/pasta/nota.txt', 'nota');
        $disk->put('externo/fora.txt', 'fora');
        $id = $this->postJson('/api/projects', ['name' => 'Produto', 'path' => $disk->path('produto'), 'logo' => null])
            ->assertCreated()->json('id');
        $url = "/api/projects/$id/files";
        $batch = ['path' => 'docs', 'destination' => 'destino', 'items' => ['leia.md', 'pasta']];

        $this->postJson($url, ['operation' => 'copy'] + $batch)->assertConflict()
            ->assertExactJson(['conflicts' => ['leia.md'], 'results' => []]);
        $disk->assertMissing('produto/destino/pasta/nota.txt');
        $this->postJson($url, ['operation' => 'copy', 'conflict' => 'skip'] + $batch)->assertOk()
            ->assertJsonPath('results.0.status', 'skipped')->assertJsonPath('results.1.status', 'done');
        self::assertSame('destino', $disk->get('produto/destino/leia.md'));
        self::assertSame('nota', $disk->get('produto/destino/pasta/nota.txt'));

        $this->postJson($url, ['operation' => 'copy', 'conflict' => 'rename', 'items' => ['leia.md']] + $batch)
            ->assertOk()->assertJsonPath('results.0.status', 'done');
        self::assertSame('original', $disk->get('produto/destino/leia (1).md'));
        self::assertSame('original', $disk->get('produto/docs/leia.md'));

        $this->postJson($url, ['operation' => 'move', 'destination' => 'docs/pasta', 'items' => ['pasta']] + $batch)
            ->assertUnprocessable();
        $this->postJson($url, ['operation' => 'copy', 'destination' => '../externo'] + $batch)->assertUnprocessable();
        $this->postJson($url, ['operation' => 'delete', 'items' => ['../../externo/fora.txt']] + $batch)->assertUnprocessable();
        $disk->put('produto/docs/interior/docs/seguro.txt', 'dentro da origem');
        $this->postJson($url, [
            'operation' => 'copy', 'path' => 'docs/interior', 'items' => ['docs'], 'conflict' => 'replace',
        ])->assertOk()->assertJsonPath('results.0.status', 'failed');
        self::assertSame('dentro da origem', $disk->get('produto/docs/interior/docs/seguro.txt'));
        $this->postJson($url, ['operation' => 'move', 'conflict' => 'replace'] + $batch)->assertOk()
            ->assertJsonPath('results.0.status', 'done')->assertJsonPath('results.1.status', 'done');
        $disk->assertMissing(['produto/docs/leia.md', 'produto/docs/pasta/nota.txt']);
        self::assertSame('original', $disk->get('produto/destino/leia.md'));
        self::assertSame('nota', $disk->get('produto/destino/pasta/nota.txt'));

        $this->postJson($url, ['operation' => 'delete', 'path' => 'destino', 'items' => ['leia.md', 'pasta']])
            ->assertOk()->assertJsonPath('results.0.status', 'done')->assertJsonPath('results.1.status', 'done');
        $disk->assertMissing(['produto/destino/leia.md', 'produto/destino/pasta/nota.txt']);
        self::assertSame('fora', $disk->get('externo/fora.txt'));
    }

    public function test_arquivos_listam_um_nivel_por_vez_sem_entregar_conteudo_ou_endereco_do_servidor(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-files');
        $disk->put('produto/docs/ notas/guia.md', 'Conteúdo reservado');
        $disk->put('produto/A.txt', 'Outro conteúdo');
        $disk->makeDirectory('produto/empty');
        $disk->put('externo/privado.txt', 'Outro projeto');
        $id = $this->postJson('/api/projects', ['name' => 'Produto', 'path' => $disk->path('produto'), 'logo' => null])
            ->assertCreated()->json('id');
        $url = "/api/projects/$id/files";

        $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertExactJson([
            'entries' => [
                ['name' => 'docs', 'type' => 'directory'],
                ['name' => 'empty', 'type' => 'directory'],
                ['name' => 'A.txt', 'type' => 'file'],
            ],
            'nextOffset' => null,
            'totals' => ['directories' => 2, 'files' => 1],
        ]);
        $this->getJson($url.'?path=docs%2F%20notas')->assertOk()->assertExactJson([
            'entries' => [['name' => 'guia.md', 'type' => 'file']],
            'nextOffset' => null,
            'totals' => ['directories' => 0, 'files' => 1],
        ]);
        $this->getJson($url.'?path=docs')->assertOk()->assertJsonPath('entries.0.name', ' notas');
        $this->getJson($url.'?path=empty')->assertOk()->assertExactJson([
            'entries' => [], 'nextOffset' => null, 'totals' => ['directories' => 0, 'files' => 0],
        ]);
        $this->getJson($url.'?path=A.txt')->assertForbidden();
        $this->getJson($url.'?path=ausente')->assertForbidden();
        $this->getJson('/api/projects/inexistente/files')->assertNotFound();
        foreach (['../externo', 'docs/../empty', '/externo', 'C:\\Windows', 'docs//notas'] as $path) {
            $this->getJson($url.'?'.http_build_query(['path' => $path]))->assertUnprocessable();
        }
        $this->getJson($url.'?offset=-1')->assertUnprocessable();

        for ($index = 1; $index <= 2000; $index++) {
            $disk->put(sprintf('produto/item-%04d.txt', $index), '');
        }
        $this->getJson($url)->assertOk()->assertJsonCount(2000, 'entries')->assertJsonPath('nextOffset', 2000)
            ->assertJsonPath('totals.files', 2001);
        $this->getJson($url.'?offset=2000')->assertOk()->assertJsonCount(3, 'entries')
            ->assertJsonPath('entries.2.name', 'item-2000.txt')->assertJsonPath('nextOffset', null)
            ->assertJsonPath('totals.files', 2001);
    }

    public function test_arquivos_omitem_links_ou_juncoes_e_recusam_listar_seus_destinos(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-file-links');
        $disk->makeDirectory('produto/pasta');
        $disk->put('externo/privado.txt', 'Outro projeto');
        $link = $disk->path('produto/pasta/atalho');
        if (PHP_OS_FAMILY === 'Windows') {
            $powershell = (getenv('SystemRoot', true) ?: 'C:\Windows').'\System32\WindowsPowerShell\v1.0\powershell.exe';
            $process = new Process([
                $powershell, '-NoProfile', '-NonInteractive', '-Command',
                'New-Item -ItemType Junction -Path $env:MADHIVE_TEST_LINK -Target $env:MADHIVE_TEST_TARGET -ErrorAction Stop | Out-Null',
            ], env: ['MADHIVE_TEST_LINK' => $link, 'MADHIVE_TEST_TARGET' => $disk->path('externo')], timeout: 10);
            $process->mustRun();
        } elseif (! @symlink($disk->path('externo'), $link)) {
            self::markTestSkipped('O ambiente não permite criar links simbólicos.');
        }
        try {
            $id = $this->postJson('/api/projects', ['name' => 'Produto', 'path' => $disk->path('produto'), 'logo' => null])
                ->assertCreated()->json('id');
            $url = "/api/projects/$id/files";
            $this->getJson($url.'?path=pasta')->assertOk()->assertExactJson([
                'entries' => [], 'nextOffset' => null, 'totals' => ['directories' => 0, 'files' => 0],
            ]);
            $this->getJson($url.'?path=pasta/atalho')->assertForbidden();
            $this->postJson($url.'/preview', ['path' => 'pasta/atalho', 'name' => 'privado.txt'])
                ->assertNotFound()->assertDontSee('Outro projeto');
            $this->postJson($url, ['operation' => 'delete', 'path' => 'pasta', 'items' => ['atalho']])
                ->assertUnprocessable();
            $this->postJson($url, ['operation' => 'delete', 'items' => ['pasta']])
                ->assertOk()->assertJsonPath('results.0.status', 'failed');
            self::assertSame('Outro projeto', $disk->get('externo/privado.txt'));
        } finally {
            PHP_OS_FAMILY === 'Windows' ? rmdir($link) : unlink($link);
        }
    }

    public function test_catalogo_expoe_apenas_identidade_e_logo_dos_projetos_reais(): void
    {
        $this->signIn();
        $this->getJson('/api/projects')->assertOk()->assertExactJson([
            ['id' => 'madhive', 'name' => 'MadHive', 'logo' => '/pwa/icon-192.png'],
        ])->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_catalogo_vazio_nao_carrega_a_calculadora(): void
    {
        $this->signIn();
        $this->deleteJson('/api/projects/madhive')->assertNoContent();

        $this->getJson('/api/projects')->assertOk()->assertExactJson([]);
        $this->getJson('/api/projects/madhive/briefing')->assertNotFound();
    }

    public function test_projeto_sem_logo_ou_documento_continua_disponivel_para_selecao(): void
    {
        $this->signIn();
        $path = realpath(Storage::fake('project-catalog')->path(''));
        $project = $this->postJson('/api/projects', ['name' => 'Novo projeto', 'path' => $path, 'logo' => null])
            ->assertCreated()->json();
        self::assertTrue(Str::isUuid($project['id']));
        $this->getJson('/api/projects')->assertOk()->assertJsonCount(2)
            ->assertJsonFragment(['id' => $project['id'], 'name' => 'Novo projeto', 'logo' => null])
            ->assertJsonMissingPath('1.path');
        $this->getJson('/api/projects/'.$project['id'].'/briefing')->assertNotFound()
            ->assertExactJson(['message' => 'Briefing não encontrado.']);
    }

    public function test_leitura_entrega_somente_o_briefing_do_projeto_selecionado(): void
    {
        $this->signIn();
        $source = file_get_contents(base_path('../mh-docs/discovery/madhive.json'));
        $this->getJson('/api/projects/madhive/briefing')->assertOk()
            ->assertExactJson(json_decode($source, true, flags: JSON_THROW_ON_ERROR))
            ->assertHeader('Cache-Control', 'no-store, private');

        foreach (['MadHive', 'madhive.briefing', 'madhive.json', 'calculadora'] as $id) {
            $this->getJson("/api/projects/{$id}/briefing")->assertNotFound();
        }
    }

    public function test_ficha_de_origem_usa_a_extensao_apenas_na_pasta_real_do_madhive(): void
    {
        $this->signIn();
        $url = '/api/projects/madhive';
        $original = $this->getJson($url)->assertOk()->json();
        $base = $this->getJson('/api/knowledge')->assertOk()->json();
        $personalized = $this->getJson($url.'/briefing/knowledge')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('warnings', [])->json();
        foreach ($personalized['modules'] as $module) {
            foreach ($module['cards'] as $card) {
                self::assertArrayNotHasKey('reviewRevision', $card);
            }
        }
        $modules = array_column($personalized['modules'], null, 'id');
        $bindings = array_column($personalized['repertoires'][0]['bindings'], null, 'module');
        self::assertSame('definitions/extensions/madhive/discovery-briefing.json', $modules['madhive.coordination']['sourceFile']);
        self::assertSame('Autonomia do Favo', $modules['madhive.coordination']['cards'][0]['title']);
        self::assertSame('/topics/coordinationAuthority', $bindings['madhive.coordination']['targets']['operation.authority']['path']);
        self::assertSame('/contexts/{context}/humanText/decisions/rtl', $bindings['human-text']['targets']['language.rtl']['path']);
        $this->getJson('/api/knowledge')->assertExactJson($base);
        $this->getJson('/api/projects/MadHive/briefing/knowledge')->assertNotFound();
        $this->postJson($url.'/briefing/knowledge', [])->assertMethodNotAllowed();

        $other = Storage::fake('project-catalog')->path('');
        $this->putJson($url, ['path' => $other] + $original)->assertOk();
        // A ficha de origem preserva os dados da empresa sem habilitar a curadoria no Briefing.
        foreach ($base['modules'] as $i => $module) {
            foreach ($module['cards'] as $j => $card) {
                self::assertArrayHasKey('reviewRevision', $card);
                unset($base['modules'][$i]['cards'][$j]['reviewRevision']);
            }
        }
        $this->getJson($url.'/briefing/knowledge?extension=madhive.briefing')->assertOk()->assertExactJson($base);
        $new = $this->postJson('/api/projects', ['name' => 'Outro nome', 'logo' => null] + $original)->assertCreated()->json('id');
        $this->getJson("/api/projects/$new/briefing/knowledge")->assertOk()->assertExactJson($personalized);
    }

    public function test_distingue_arquivo_ausente_e_caminho_inacessivel_sem_expor_o_endereco(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-catalog');
        $disk->makeDirectory('produto');
        $id = $this->postJson('/api/projects', ['name' => 'Projeto', 'path' => $disk->path('produto'), 'logo' => null])
            ->assertCreated()->json('id');
        $url = "/api/projects/$id/briefing";
        $this->getJson($url)->assertNotFound();
        $disk->makeDirectory('produto/mh-docs/discovery/briefing.json');
        $this->getJson($url)->assertForbidden()->assertExactJson(['message' => 'Não foi possível acessar o arquivo do Briefing.']);
        $disk->deleteDirectory('produto');
        $this->getJson($url)->assertForbidden()->assertExactJson(['message' => 'Não foi possível acessar o arquivo do Briefing.']);
    }

    public static function invalidDocuments(): iterable
    {
        yield 'JSON malformado' => ['../docs/discovery/README.md'];
        yield 'JSON fora do schema' => ['public/manifest.webmanifest'];
    }

    #[DataProvider('invalidDocuments')]
    public function test_documento_invalido_nao_expoe_detalhes_internos(string $file): void
    {
        $this->signIn();
        config(['app.debug' => true]);
        $disk = Storage::fake('project-catalog');
        $disk->put('mh-docs/discovery/briefing.json', file_get_contents(base_path($file)));
        $id = $this->postJson('/api/projects', ['name' => 'Inválido', 'path' => $disk->path(''), 'logo' => null])
            ->assertCreated()->json('id');

        $this->getJson('/api/projects/'.$id.'/briefing')->assertUnprocessable()
            ->assertExactJson(['message' => 'Não foi possível ler o Briefing. Verifique o formato do documento.']);
    }

    public function test_cadastro_persiste_nome_e_pasta_com_identidade_estavel_e_preserva_arquivos_ao_remover(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-catalog');
        $file = 'Cliente A/mh-docs/discovery/briefing.json';
        $document = file_get_contents(base_path('../mh-docs/discovery/exemplo-calculadora.json'));
        $disk->put($file, $document);
        $disk->makeDirectory('Cliente B');
        $path = realpath($disk->path('Cliente A'));
        $request = ['name' => ' Cálculo  ', 'path' => $path.DIRECTORY_SEPARATOR, 'logo' => null];
        $id = $this->postJson('/api/projects', $request)->assertCreated()->json('id');
        $url = '/api/projects/'.$id;
        $this->getJson($url)->assertOk()->assertExactJson([
            'id' => $id, 'name' => 'Cálculo', 'path' => $path, 'logo' => null,
        ]);
        $this->getJson($url.'/briefing')->assertOk()->assertExactJson(json_decode($document, true, flags: JSON_THROW_ON_ERROR));
        $this->postJson('/api/projects', ['name' => 'Duplicado', 'path' => $path] + $request)
            ->assertUnprocessable()->assertJsonValidationErrors('path');
        $changes = ['name' => 'Atualizado', 'path' => realpath($disk->path('Cliente B')), 'logo' => null];
        $this->putJson($url, $changes)->assertOk()->assertExactJson(['id' => $id] + $changes);
        $this->getJson($url)->assertOk()->assertExactJson(['id' => $id] + $changes);
        $this->getJson($url.'/briefing')->assertNotFound();
        $this->deleteJson($url)->assertNoContent();
        $this->deleteJson($url)->assertNotFound();
        $this->getJson($url)->assertNotFound();
        $this->putJson($url, $changes)->assertNotFound();
        self::assertSame($document, $disk->get($file));
        self::assertDirectoryExists($changes['path']);
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_madhive_permite_renomear_remover_e_recadastrar_a_pasta_sem_perder_o_briefing(): void
    {
        $this->signIn();
        $url = '/api/projects/madhive';
        $initial = $this->getJson($url)->assertOk()->assertJsonPath('path', realpath(dirname(base_path())))->json();
        $this->putJson($url, ['name' => 'MadHive Rede'] + $initial)->assertOk()
            ->assertJsonPath('id', 'madhive')->assertJsonPath('logo', '/pwa/icon-192.png');
        $this->getJson($url.'/briefing')->assertOk()->assertJsonPath('project', 'MadHive');
        $this->deleteJson($url)->assertNoContent();
        $new = $this->postJson('/api/projects', ['logo' => null] + $initial)->assertCreated()->json('id');
        $this->getJson('/api/projects/'.$new.'/briefing')->assertOk()->assertJsonPath('project', 'MadHive');
    }

    public function test_gravacao_exige_json_e_origem_da_aplicacao(): void
    {
        $this->signIn();
        $this->post('/api/projects', [])->assertUnsupportedMediaType();
        $this->putJson('/api/projects/madhive', [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->deleteJson('/api/projects/madhive', [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->assertDatabaseCount('projects', 1);
    }

    public function test_dados_incompletos_e_pastas_invalidas_nao_alteram_o_cadastro(): void
    {
        $this->signIn();
        $url = '/api/projects/madhive';
        $initial = $this->getJson($url)->assertOk()->json();
        $this->postJson('/api/projects', [])->assertUnprocessable()->assertJsonValidationErrors(['name', 'path', 'logo']);
        foreach ([null, '   ', str_repeat('a', 161), "Cliente\nA"] as $name) {
            $this->putJson($url, ['name' => $name] + $initial)->assertUnprocessable()->assertJsonValidationErrors('name');
        }
        foreach ([null, '..', storage_path('pasta-inexistente-'.Str::uuid()), base_path('composer.json')] as $path) {
            $this->putJson($url, ['name' => 'Inválido', 'path' => $path] + $initial)
                ->assertUnprocessable()->assertJsonValidationErrors('path');
        }
        $this->getJson($url)->assertOk()->assertExactJson($initial);
    }

    private static function pixels(string $format, int $width = 4): string
    {
        $image = imagecreatetruecolor($width, 3);
        ob_start();
        match ($format) {
            'png' => imagepng($image),
            'jpeg' => imagejpeg($image),
            'webp' => imagewebp($image),
        };

        return ob_get_clean();
    }

    #[TestWith(['png'])]
    #[TestWith(['jpeg'])]
    #[TestWith(['webp'])]
    public function test_logo_serve_imagens_validadas_preserva_url_e_permite_remover(string $format): void
    {
        $this->signIn();
        $pixels = self::pixels($format);
        $input = [
            'name' => 'Projeto com logo', 'path' => Storage::fake('project-catalog')->path(''),
            'logo' => 'data:image/'.$format.';base64,'.base64_encode($pixels),
        ];
        $saved = $this->postJson('/api/projects', $input)->assertCreated()->json();
        $url = '/api/projects/'.$saved['id'];
        self::assertStringStartsWith($url.'/logo?v=', $saved['logo']);
        $this->getJson('/api/projects')->assertOk()->assertDontSee('base64')->assertJsonFragment(['logo' => $saved['logo']]);
        $logo = $this->get($saved['logo'])->assertOk()->assertHeader('Content-Type', 'image/'.$format)
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('Cache-Control', 'no-store, private');
        self::assertSame($pixels, $logo->getContent());
        $this->putJson($url, ['name' => 'Renomeado'] + $saved)->assertOk()->assertJsonPath('logo', $saved['logo']);
        self::assertSame($pixels, $this->get($saved['logo'])->assertOk()->getContent());
        $replacement = self::pixels('png', 8);
        $newLogo = 'data:image/png;base64,'.base64_encode($replacement);
        $newUrl = $this->putJson($url, ['logo' => $newLogo] + $saved)->assertOk()->json('logo');
        self::assertNotSame($saved['logo'], $newUrl);
        self::assertSame($replacement, $this->get($newUrl)->assertOk()->getContent());
        $this->putJson($url, ['logo' => null] + $saved)->assertOk()->assertJsonPath('logo', null);
        $this->getJson($saved['logo'])->assertNotFound();
        $this->assertDatabaseHas('projects', ['id' => $saved['id'], 'logo_data' => null, 'logo' => null]);
    }

    public function test_recusa_urls_alheias_formatos_falsos_ou_imagens_grandes_sem_substituir_logo_atual(): void
    {
        $this->signIn();
        $url = '/api/projects/madhive';
        $initial = $this->getJson($url)->assertOk()->json();
        $pixels = self::pixels('png');
        foreach ([
            'https://externo.invalid/logo.png',
            'data:image/svg+xml;base64,'.base64_encode('<svg/>'),
            'data:image/png;base64,%',
            'data:image/jpeg;base64,'.base64_encode($pixels),
            'data:image/png;base64,'.base64_encode(substr($pixels, 0, 28)),
            'data:image/png;base64,'.base64_encode(self::pixels('png', 4097)),
            'data:image/png;base64,'.base64_encode(str_repeat('X', 1_048_577)),
            'data:image/png;base64,'.base64_encode(str_repeat('X', 1_048_580)),
        ] as $logo) {
            $this->putJson($url, ['logo' => $logo] + $initial)->assertUnprocessable()->assertJsonValidationErrors('logo');
        }
        $this->getJson($url)->assertOk()->assertExactJson($initial);
    }

    #[TestWith(['simulated'])]
    #[TestWith(['codex'])]
    public function test_usuario_autenticado_acessa_projetos_e_pilotos_com_qualquer_transporte(string $transport): void
    {
        config(['madhive.transport' => $transport]);
        $this->signIn();
        $this->withoutVite()->withServerVariables(['REMOTE_ADDR' => '2001:db8::20']);
        $server = 'https://madhive.example.test';

        foreach (['/', '/piloto', '/discovery'] as $path) {
            $this->get($server.$path)->assertOk()->assertViewIs('workspace');
        }
        $this->getJson($server.'/api/projects')->assertOk();
        $this->getJson($server.'/api/projects/madhive/briefing')->assertOk();
        $this->getJson($server.'/api/workspace')->assertOk()->assertJsonPath('transport', $transport);
        $this->getJson($server.'/api/discovery/workspace')->assertOk()->assertJsonPath('transport', 'codex');
    }
}
