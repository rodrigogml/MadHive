<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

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
        $this->getJson('/api/projects/madhive')->assertUnauthorized();
        $this->getJson('/api/projects/madhive/logo')->assertUnauthorized();
        $this->postJson('/api/projects')->assertUnauthorized();
        $this->putJson('/api/projects/madhive')->assertUnauthorized();
        $this->deleteJson('/api/projects/madhive')->assertUnauthorized();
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

        $this->getJson('/api/projects/'.$id.'/briefing')->assertStatus(500)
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
