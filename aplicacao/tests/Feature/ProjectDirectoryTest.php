<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;

final class ProjectDirectoryTest extends WorkspaceTestCase
{
    private const BROWSE = '/api/project-folders/browse';

    private const CHECK = '/api/project-folders/check';

    private function signIn(): void
    {
        $this->actingAs(User::create([
            'name' => 'Teste', 'email' => 'teste@example.test', 'password' => Str::random(),
        ]));
    }

    #[TestWith([self::BROWSE])]
    #[TestWith([self::CHECK])]
    public function test_consultas_exigem_sessao_json_e_origem_da_aplicacao(string $url): void
    {
        $this->postJson($url, [])->assertUnauthorized();
        $this->signIn();
        $this->post($url, [])->assertUnsupportedMediaType();
        $this->postJson($url, [], ['Origin' => 'https://outro.invalid'])->assertForbidden();
    }

    public function test_usuario_remoto_pode_escolher_uma_raiz_do_servidor_e_subir_ate_ela(): void
    {
        $this->signIn();
        $this->withServerVariables(['REMOTE_ADDR' => '2001:db8::20']);
        $server = 'https://madhive.example.test';
        $location = realpath(base_path());
        $root = PHP_OS_FAMILY === 'Windows' ? substr($location, 0, 3) : '/';
        $this->postJson($server.self::BROWSE, [], ['Origin' => $server])->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('name', 'Raízes')->assertJsonPath('path', null)
            ->assertJsonPath('parent', null)->assertJsonPath('nextOffset', null)
            ->assertJsonFragment(['name' => $root, 'path' => $root]);

        $this->postJson($server.self::BROWSE, ['path' => $root], ['Origin' => $server])->assertOk()
            ->assertJsonPath('name', $root)->assertJsonPath('path', $root)->assertJsonPath('parent', null);
    }

    public function test_navega_por_pastas_legiveis_em_ordem_sem_listar_arquivos(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-directories');
        $name = 'Cálculos & dados (A) $teste';
        $disk->makeDirectory($name.'/zeta');
        $disk->makeDirectory($name.'/Beta');
        $disk->makeDirectory($name.'/alfa');
        $disk->put($name.'/segredo.txt', 'conteúdo');
        $path = realpath($disk->path($name));
        $before = scandir($path);
        $child = $path.DIRECTORY_SEPARATOR.'alfa';
        $this->postJson(self::BROWSE, ['path' => $path])->assertOk()->assertExactJson([
            'name' => $name, 'path' => $path, 'parent' => dirname($path), 'nextOffset' => null,
            'entries' => [
                ['name' => 'alfa', 'path' => $child],
                ['name' => 'Beta', 'path' => $path.DIRECTORY_SEPARATOR.'Beta'],
                ['name' => 'zeta', 'path' => $path.DIRECTORY_SEPARATOR.'zeta'],
            ],
        ]);
        $this->postJson(self::BROWSE, ['path' => $child])->assertOk()->assertExactJson([
            'name' => 'alfa', 'path' => $child, 'parent' => $path, 'nextOffset' => null, 'entries' => [],
        ]);
        $this->postJson(self::CHECK, ['path' => $child.'/../'])->assertOk()->assertExactJson(['path' => $path]);
        self::assertSame($before, scandir($path));
    }

    public function test_paginacao_considera_apenas_pastas_e_encontra_a_ultima_pagina(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-directory-pages');
        $disk->put('arquivo.txt', '');
        $expected = array_map(static fn (int $index) => sprintf('pasta-%02d', $index), range(1, 83));
        foreach (array_reverse($expected) as $folder) {
            $disk->makeDirectory($folder);
        }
        $path = $disk->path('');
        $first = $this->postJson(self::BROWSE, ['path' => $path])->assertOk()
            ->assertJsonCount(80, 'entries')->assertJsonPath('nextOffset', 80)->json();
        $second = $this->postJson(self::BROWSE, ['path' => $path, 'offset' => $first['nextOffset']])
            ->assertOk()->assertJsonPath('nextOffset', null)->json();
        self::assertSame($expected, array_column([...$first['entries'], ...$second['entries']], 'name'));
    }

    #[TestWith([null])]
    #[TestWith([''])]
    #[TestWith([['path' => 'a']])]
    #[TestWith(['relativa/subpasta'])]
    #[TestWith(['file:///tmp'])]
    #[TestWith(['//rede/compartilhamento'])]
    #[TestWith(['\\\\rede\compartilhamento'])]
    #[TestWith(['C:relativa'])]
    #[TestWith(["C:/pasta\0nome"])]
    public function test_verificacao_rejeita_caminhos_invalidos(mixed $path): void
    {
        $this->signIn();
        $this->postJson(self::CHECK, ['path' => $path])->assertUnprocessable()->assertJsonValidationErrors('path');
    }

    #[TestWith([['offset' => -1]])]
    #[TestWith([['offset' => 81]])]
    #[TestWith([['offset' => false]])]
    #[TestWith([['offset' => '1']])]
    public function test_paginacao_invalida(array $payload): void
    {
        $this->signIn();
        $this->postJson(self::BROWSE, $payload)->assertUnprocessable()->assertJsonValidationErrors('offset');
    }

    public function test_consultas_rejeitam_arquivo_e_pasta_inexistente_sem_criar_ou_expor_conteudo(): void
    {
        $this->signIn();
        $disk = Storage::fake('project-directory-invalid');
        $disk->put('somente-arquivo.txt', 'conteúdo restrito');
        foreach (['somente-arquivo.txt', 'inexistente'] as $name) {
            foreach ([self::BROWSE, self::CHECK] as $action) {
                $this->postJson($action, ['path' => $disk->path($name)])
                    ->assertUnprocessable()->assertJsonValidationErrors('path')->assertDontSee('conteúdo restrito');
            }
        }
        $disk->assertMissing('inexistente');
    }
}
