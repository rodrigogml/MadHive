<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

final class ProjectGitPortfolioTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const CHILD = 'loja/lib/precos';

    private function start(): void
    {
        $this->gitProject('loja');
        Storage::set('local', $this->disk);
        $this->git('init', '-b', 'main');
        $this->git('config', 'core.autocrlf', 'false');
        $this->disk->put('projeto/loja/ação.txt', "base\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Início');
    }

    private function item(string $root): array
    {
        return $this->postJson(self::API.'local/portfolio-item', compact('root'))->assertOk()->json();
    }

    private function withChild(bool $cloned): string
    {
        $this->start();
        $this->git('init', '-b', 'main', '../origem');
        $this->disk->put('projeto/origem/preço.txt', "A\n");
        $this->git('-C', '../origem', 'add', '.');
        $this->git('-C', '../origem', 'commit', '-m', 'Preço inicial');
        $this->git('clone', '--bare', '../origem', '../precos.git');
        $this->git('init', '--bare', '-b', 'main', '../loja.git');
        $this->git('remote', 'add', 'origin', $this->disk->path('projeto/loja.git'));
        $hash = $this->git('-C', '../origem', 'rev-parse', 'HEAD');
        if ($cloned) {
            $this->git('-c', 'protocol.file.allow=always', 'submodule', 'add', $this->disk->path('projeto/precos.git'), 'lib/precos');
        } else {
            $this->disk->makeDirectory('projeto/loja/lib');
            $this->disk->put('projeto/loja/.gitmodules', "[submodule \"precos\"]\n\tpath = lib/precos\n\turl = ../precos.git\n");
            $this->git('add', '.gitmodules');
            $this->git('update-index', '--add', '--cacheinfo', '160000,'.$hash.',lib/precos');
        }
        $this->git('commit', '-m', 'Vincula o cálculo');

        return $hash;
    }

    private function remote(string $action, string $root, array $data): TestResponse
    {
        return $this->postJson(self::API.'remote/'.$action, compact('root') + $data);
    }

    private function preview(string $root): array
    {
        $item = $this->item($root);
        $data = ['head' => $item['head'], 'branch' => $item['branch'], 'name' => 'origin', 'version' => $item['version']];
        $preview = $this->remote('portfolio-preview', $root, $data)->assertOk()->json();

        return $data + ['review' => $preview['review'], 'expected' => $preview['expected'], 'confirmed' => true];
    }

    public function test_resumo_identifica_as_mudancas_da_raiz_sem_modificar_arquivos_nem_o_preparo(): void
    {
        $this->start();
        $this->git('init', '-b', 'dev', '../outra');
        $this->disk->put('projeto/loja/ação.txt', "parcial\n");
        $this->git('add', '.');
        $this->disk->put('projeto/loja/ação.txt', "local\n");
        $this->disk->put('projeto/outra/teste.txt', "novo\n");
        $index = $this->disk->get('projeto/loja/.git/index');
        $row = $this->item('loja');
        self::assertSame('main', $row['branch']);
        self::assertSame(['ação.txt'], $row['files']);
        self::assertSame(1, $row['changed']);
        self::assertSame(1, $row['staged']);
        self::assertSame(['teste.txt'], $this->item('outra')['files']);
        self::assertSame($index, $this->disk->get('projeto/loja/.git/index'));
        self::assertSame("local\n", $this->disk->get('projeto/loja/ação.txt'));
        $this->postJson(self::API.'local/portfolio-item', ['root' => '../fora'])->assertUnprocessable();
    }

    public function test_preferencias_privadas_separam_perfil_da_identidade_aplicada_e_exigem_versao(): void
    {
        $this->start();
        $settings = $this->gitPost('portfolio-settings', ['version' => ''])->assertOk()->json();
        $profile = ['label' => 'Equipe', 'name' => 'Ana Silva', 'email' => 'ana@example.test'];
        $values = ['profiles' => [$profile], 'favorites' => ['loja', ''], 'token' => $settings['token']];
        $this->gitPost('portfolio-save', ['favorites' => ['../fora']] + $values)->assertUnprocessable();
        $this->gitPost('portfolio-save', ['profiles' => [null]] + $values)->assertUnprocessable();
        $this->gitPost('portfolio-save', $values)->assertOk()->assertJsonPath('favorites.1', '');
        $this->gitPost('portfolio-save', $values)->assertUnprocessable();
        self::assertSame([], $this->item('loja')['identity']);
        $this->gitPost('identity', $profile)->assertOk();
        self::assertSame('ana@example.test', $this->item('loja')['identity']['email']);
        $this->gitPost('portfolio-settings', ['version' => ''])->assertOk()->assertJsonPath('profiles.0', $profile);
        $this->actingAs(User::create(['name' => 'Outro', 'email' => 'outro@example.test', 'password' => Str::random()]));
        $this->gitPost('portfolio-settings', ['version' => ''])->assertOk()->assertJsonCount(0, 'profiles')->assertJsonCount(0, 'favorites');
    }

    public function test_inicia_copia_de_um_gitlink_com_url_relativa_e_valida_destino_sem_sobrescrever(): void
    {
        $hash = $this->withChild(false);
        $row = $this->item('loja');
        self::assertSame('precos.git', $row['modules'][0]['url']);
        $input = ['path' => 'lib/precos', 'hash' => $hash, 'url' => 'precos.git', 'version' => $row['version'], 'confirmed' => true];
        $this->remote('module-init', 'loja', ['url' => 'loja.git'] + $input)->assertUnprocessable();
        $this->remote('module-init', 'loja', $input)->assertOk();
        self::assertSame($hash, $this->item(self::CHILD)['head']);
        self::assertNull($this->item(self::CHILD)['branch']);
        $this->disk->put('projeto/'.self::CHILD.'/preço.txt', 'não sobrescrever');
        $this->remote('module-init', 'loja', ['version' => $this->gitVersion()] + $input)->assertUnprocessable();
        self::assertSame('não sobrescrever', $this->disk->get('projeto/'.self::CHILD.'/preço.txt'));
    }

    public function test_gitlink_nativo_bloqueia_o_pai_ate_publicar_o_filho_e_depois_permite_retomar(): void
    {
        $old = $this->withChild(true);
        self::assertSame($old, $this->item(self::CHILD)['head']);
        $this->disk->put('projeto/'.self::CHILD.'/preço.txt', "B\n");
        $this->git('-C', 'lib/precos', 'commit', '-am', 'Calcula preço');
        $hash = $this->git('-C', 'lib/precos', 'rev-parse', 'HEAD');
        $data = ['path' => 'lib/precos', 'hash' => $hash, 'confirmed' => true];
        $this->gitPost('module-stage', ['hash' => $old] + $data)->assertUnprocessable();
        $this->gitPost('module-stage', $data)->assertOk();
        $link = $this->item('loja')['modules'][0];
        self::assertSame($old, $link['recorded']);
        self::assertSame($hash, $link['indexed']);
        $this->git('commit', '-m', 'Atualiza a dependência');
        $parent = $this->preview('loja');
        $child = $this->preview(self::CHILD);
        $this->remote('portfolio-publish', 'loja', $parent)->assertUnprocessable()->assertSee('publique o filho');
        self::assertSame('', $this->git('-C', '../loja.git', 'branch', '--list'));
        $this->remote('portfolio-publish', self::CHILD, $child)->assertOk();
        self::assertSame($hash, $this->git('-C', '../precos.git', 'rev-parse', 'main'));
        $this->remote('portfolio-publish', 'loja', $parent)->assertOk();
        self::assertSame($parent['head'], $this->git('-C', '../loja.git', 'rev-parse', 'main'));
        $this->remote('portfolio-preview', 'loja', $parent)->assertOk()->assertJsonPath('skipped', true);
        $this->git('-C', 'lib/precos', 'config', 'core.worktree', '../../../../origem');
        $this->postJson(self::API.'local/portfolio-item', ['root' => self::CHILD])->assertUnprocessable();
    }

    public function test_url_com_credenciais_nao_e_exposta_e_falha_no_filho_nao_publica_pai(): void
    {
        $this->withChild(false);
        $this->git('config', '-f', '.gitmodules', 'submodule.precos.url', 'https://alice:senha_teste@github.com/grupo/repo');
        $this->git('add', '.gitmodules');
        $this->git('commit', '-m', 'Declara endereço não autorizado');
        $this->postJson(self::API.'local/portfolio-item', ['root' => 'loja'])->assertOk()
            ->assertJsonCount(1, 'modules')->assertJsonPath('modules.0.url', null)->assertDontSee('senha_teste');
        $parent = $this->preview('loja');
        $this->remote('portfolio-publish', 'loja', $parent)->assertUnprocessable()->assertDontSee('senha_teste');
        self::assertSame('', $this->git('-C', '../loja.git', 'branch', '--list'));
    }

    public function test_o_lote_resolve_dependencias_relativas_ao_destino_de_envio_e_rejeita_previa_invalida(): void
    {
        $this->withChild(false);
        $this->git('init', '--bare', '-b', 'main', '../espelho/loja.git');
        $this->git('init', '--bare', '-b', 'main', '../espelho/precos.git');
        $this->git('remote', 'set-url', '--push', 'origin', $this->disk->path('projeto/espelho/loja.git'));
        $state = $this->item('loja');
        self::assertSame('precos.git', $state['modules'][0]['url']);
        $parent = $this->preview('loja');
        $this->remote('portfolio-preview', 'loja', $parent)->assertOk()
            ->assertJsonPath('dependencies.0.url', 'espelho/precos.git');
        $this->remote('portfolio-publish', 'loja', ['review' => 'obsoleto'] + $parent)
            ->assertUnprocessable()->assertSee('do envio mudou');
        $this->remote('portfolio-publish', 'loja', ['confirmed' => false] + $parent)->assertUnprocessable();
        self::assertSame('', $this->git('-C', '../espelho/loja.git', 'branch', '--list'));
    }

    public function test_recusa_reescrita_no_lote_mesmo_com_referencia_remota_conhecida(): void
    {
        $this->start();
        $this->git('commit', '--allow-empty', '-m', 'Ponta remota');
        $tip = $this->git('rev-parse', 'HEAD');
        $this->git('clone', '--bare', '.', '../loja.git');
        $this->git('remote', 'add', 'origin', $this->disk->path('projeto/loja.git'));
        $this->git('update-ref', 'refs/remotes/origin/main', $tip);
        $this->git('commit', '--amend', '--allow-empty', '-m', 'Ponta local divergente');
        $data = ['name' => 'origin', 'branch' => 'main', 'head' => $this->git('rev-parse', 'HEAD')];
        $this->remote('portfolio-preview', 'loja', $data)->assertUnprocessable()->assertSee('reescrita');
        $this->remote('portfolio-preview', 'loja', ['head' => $tip] + $data)->assertUnprocessable();
        self::assertSame($tip, $this->git('-C', '../loja.git', 'rev-parse', 'main'));
    }
}
