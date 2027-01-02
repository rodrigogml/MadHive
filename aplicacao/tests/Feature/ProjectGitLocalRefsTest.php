<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitLocalRefsTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private function initial(): string
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->git('config', 'user.name', 'Teste');
        $this->git('config', 'user.email', 'git@example.test');
        $this->git('config', 'core.autocrlf', 'false');
        file_put_contents($this->directory.'/texto.txt', "base\n");
        $this->git('add', 'texto.txt');
        $this->git('commit', '-m', 'Base');

        return $this->git('rev-parse', 'HEAD');
    }

    public function test_cria_renomeia_troca_e_exclui_branch_sem_alterar_referencias_remotas(): void
    {
        $hash = $this->initial();
        $this->git('update-ref', 'refs/remotes/origin/main', $hash);
        $this->gitPost('branch-create', ['name' => 'feat/a', 'hash' => $hash])->assertOk();
        self::assertSame('main', $this->git('branch', '--show-current'));
        $this->gitPost('branch-rename', ['name' => 'feat/a', 'newName' => 'feat/b', 'hash' => $hash])->assertOk();
        $this->gitPost('checkout', ['branch' => 'feat/b', 'hash' => $hash])->assertOk();
        self::assertSame('feat/b', $this->git('branch', '--show-current'));
        $this->gitPost('branch-delete', ['name' => 'feat/b', 'hash' => $hash])->assertUnprocessable();
        $this->gitPost('checkout', ['branch' => 'main', 'hash' => $hash])->assertOk();
        $this->gitPost('branch-delete', ['name' => 'feat/b', 'hash' => $hash])->assertOk();
        self::assertSame('main', $this->git('for-each-ref', '--format=%(refname:short)', 'refs/heads'));
        self::assertSame($hash, $this->git('rev-parse', 'refs/remotes/origin/main'));
    }

    public function test_tags_leves_e_anotadas_checkout_destacado_e_nova_branch_com_protecao_de_trabalho(): void
    {
        $hash = $this->initial();
        $tag = ['name' => 'v1', 'hash' => $hash];
        $this->git('config', 'tag.gpgSign', 'true');
        $this->gitPost('tag-create', $tag + ['kind' => 'light'])->assertOk();
        self::assertSame('commit', $this->git('cat-file', '-t', 'refs/tags/v1'));
        $annotated = ['name' => 'v1.1', 'kind' => 'annotated', 'hash' => $hash];
        $this->gitPost('tag-create', $annotated)->assertUnprocessable();
        $this->gitPost('tag-create', $annotated + ['message' => 'Versão inicial'])->assertOk();
        self::assertSame('tag', $this->git('cat-file', '-t', 'refs/tags/v1.1'));
        $this->gitPost('tag-verify', $annotated)->assertOk()->assertJsonPath('verified', false);
        $previous = $this->gitVersion();
        $this->git('tag', '--no-sign', '-fa', 'v1.1', '-m', 'Anotação corrigida', $hash);
        $this->gitPost('tag-delete', $annotated + ['version' => $previous])->assertConflict();
        $this->gitPost('tag-delete', $tag)->assertOk();
        self::assertSame('v1.1', $this->git('tag', '--list'));

        file_put_contents($this->directory.'/texto.txt', "segunda\n");
        $this->git('commit', '-am', 'Segunda');
        $main = $this->git('rev-parse', 'HEAD');
        file_put_contents($this->directory.'/texto.txt', "trabalho\n");
        $this->gitPost('checkout', ['hash' => $hash])->assertUnprocessable();
        self::assertSame("trabalho\n", file_get_contents($this->directory.'/texto.txt'));
        $this->gitPost('branch-checkout', ['name' => 'trabalho', 'hash' => $main])->assertOk();
        self::assertSame("trabalho\n", file_get_contents($this->directory.'/texto.txt'));
        $this->git('commit', '-am', 'Trabalho');
        $work = $this->git('rev-parse', 'HEAD');
        $this->gitPost('checkout', ['hash' => $hash])->assertOk();
        self::assertSame('', $this->git('branch', '--show-current'));
        self::assertSame("base\n", file_get_contents($this->directory.'/texto.txt'));
        $this->gitPost('branch-checkout', ['name' => 'corrigir-v1', 'hash' => $this->git('rev-parse', 'v1.1^{commit}')])->assertOk();
        self::assertSame('corrigir-v1', $this->git('branch', '--show-current'));
        $this->gitPost('branch-delete', ['name' => 'trabalho', 'hash' => $work])->assertUnprocessable();
        $this->gitPost('checkout', ['branch' => 'main', 'hash' => $work])->assertUnprocessable();
        self::assertSame($main, $this->git('rev-parse', 'main'));
    }

    public function test_rejeita_nomes_invalidos_e_versoes_nao_alcancaveis(): void
    {
        $hash = $this->initial();
        $this->gitPost('branch-create', ['name' => '-d', 'hash' => $hash])->assertUnprocessable();
        $this->gitPost('branch-create', ['name' => 'a..b', 'hash' => $hash])->assertUnprocessable();
        $this->gitPost('tag-create', ['name' => null, 'hash' => $hash, 'kind' => 'light'])->assertUnprocessable();
        $this->gitPost('checkout', ['hash' => str_repeat('f', 40)])->assertUnprocessable();
        $this->gitPost('checkout', ['hash' => 'HEAD~1'])->assertUnprocessable();
        $this->gitPost('stash-drop', ['hash' => $hash, 'index' => -1])->assertUnprocessable();
        self::assertSame('main', $this->git('branch', '--show-current'));
    }

    public function test_checkout_preserva_arquivos_ignorados_que_o_destino_rastreia(): void
    {
        $base = $this->initial();
        file_put_contents($this->directory.'/local.txt', 'versionado');
        $this->git('add', 'local.txt');
        $this->git('commit', '-m', 'Rastreia local');
        $this->git('checkout', '-b', 'pessoal', $base);
        file_put_contents($this->directory.'/.git/info/exclude', "local.txt\n");
        file_put_contents($this->directory.'/local.txt', 'preservar');
        $this->gitPost('checkout', ['branch' => 'main', 'hash' => $this->git('rev-parse', 'main')])->assertUnprocessable();
        self::assertSame('pessoal', $this->git('branch', '--show-current'));
        self::assertSame('preservar', file_get_contents($this->directory.'/local.txt'));
    }

    public function test_stash_mostra_camadas_e_reaplica_preparo_disco_e_nao_rastreados(): void
    {
        $this->initial();
        $this->git('config', '--unset', 'user.email');
        $this->gitPost('stash-push')->assertUnprocessable();
        file_put_contents($this->directory.'/texto.txt', "preparado\n");
        $this->git('add', 'texto.txt');
        file_put_contents($this->directory.'/texto.txt', "disco\n");
        file_put_contents($this->directory.'/novo.txt', 'novo');
        $this->gitPost('stash-push', ['untracked' => true, 'message' => 'Antes de trocar'])->assertOk();
        self::assertSame('', $this->git('status', '--porcelain'));
        $list = $this->gitPost('stash-list')->assertOk()->json('entries');
        self::assertStringContainsString('Antes de trocar', $list[0]['subject']);
        $stash = ['hash' => $list[0]['hash'], 'index' => 0];
        $this->gitPost('stash-files', $stash)->assertOk()
            ->assertJsonPath('staged.files.0.path', 'texto.txt')
            ->assertJsonPath('disk.files.0.path', 'texto.txt')
            ->assertJsonPath('untracked.files.0.path', 'novo.txt');
        $prefix = 'stash:'.$stash['hash'].':';
        $this->postJson(self::API.'compare', ['path' => 'texto.txt', 'from' => $prefix.'index', 'to' => $prefix.'disk'])
            ->assertOk()->assertJsonPath('before.text', "preparado\n")->assertJsonPath('after.text', "disco\n");
        $this->postJson(self::API.'compare', ['path' => 'novo.txt', 'from' => 'empty', 'to' => $prefix.'new'])
            ->assertOk()->assertJsonPath('after.text', 'novo');
        file_put_contents($this->directory.'/novo.txt', 'existente');
        $this->gitPost('stash-pop', $stash)->assertUnprocessable();
        self::assertSame('existente', file_get_contents($this->directory.'/novo.txt'));
        self::assertSame("base\n", file_get_contents($this->directory.'/texto.txt'));
        $this->disk->delete('projeto/novo.txt');
        $this->gitPost('stash-apply', $stash + ['restoreIndex' => true])->assertOk();
        self::assertSame('preparado', $this->git('show', ':texto.txt'));
        self::assertSame("disco\n", file_get_contents($this->directory.'/texto.txt'));
        self::assertSame('novo', file_get_contents($this->directory.'/novo.txt'));
        $this->gitPost('stash-apply', $stash)->assertUnprocessable();
        $this->gitPost('stash-push', ['untracked' => true, 'message' => 'Mais recente'])->assertOk();
        $this->gitPost('stash-drop', $stash)->assertUnprocessable();
        $this->gitPost('stash-drop', ['hash' => $stash['hash'], 'index' => 1])->assertOk();
        $this->postJson(self::API.'compare', ['path' => 'texto.txt', 'from' => 'empty', 'to' => $prefix.'disk'])->assertUnprocessable();
        $next = $this->gitPost('stash-list')->assertOk()->json('entries.0.hash');
        $this->gitPost('stash-pop', ['hash' => $next, 'index' => 0])->assertOk();
        self::assertSame('', $this->git('stash', 'list'));
        self::assertSame("disco\n", file_get_contents($this->directory.'/texto.txt'));
    }

    public function test_aplicacao_com_conflito_preserva_a_entrada_e_os_arquivos_nao_incluidos(): void
    {
        $this->initial();
        file_put_contents($this->directory.'/texto.txt', "no stash\n");
        file_put_contents($this->directory.'/fora.txt', 'fora');
        $this->gitPost('stash-push')->assertOk();
        self::assertSame('fora', file_get_contents($this->directory.'/fora.txt'));
        file_put_contents($this->directory.'/texto.txt', "alteração concorrente\n");
        $this->git('commit', '-am', 'Alteração concorrente');
        $hash = $this->git('rev-parse', 'refs/stash');
        $this->gitPost('stash-pop', ['index' => 0, 'hash' => $hash])->assertOk()->assertJsonFragment([
            'message' => 'Aplicação com conflitos. O stash foi mantido. Confira Alterações.',
        ]);
        self::assertSame($hash, $this->git('rev-parse', 'refs/stash'));
        self::assertNotSame('', $this->git('ls-files', '-u'));
    }
}
