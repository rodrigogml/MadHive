<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitCommitTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const OWNER = ['name' => 'Luís', 'email' => 'luis@example.test'];

    private function start(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/frete.ts', "const limite = 150\n");
        $this->git('add', 'frete.ts');
    }

    public function test_commit_contem_so_o_preparo_preserva_disco_e_respeita_autoria(): void
    {
        $this->start();
        $this->gitPost('identity', self::OWNER)->assertOk();
        self::assertSame('Luís', $this->git('config', '--local', 'user.name'));
        self::assertSame('luis@example.test', $this->git('config', '--local', 'user.email'));
        $this->disk->put('projeto/frete.ts', "const limite = 180\n");
        $this->disk->put('projeto/fora.ts', "novo\n");
        $review = $this->gitPost('commit-preview')->assertOk()->assertJsonPath('name', 'Luís')
            ->assertJsonPath('email', 'luis@example.test')->assertJsonPath('base', '')
            ->assertJsonPath('files.0.path', 'frete.ts')->assertJsonPath('files.0.status', 'A')
            ->assertJsonCount(1, 'files')->assertJsonCount(0, 'warnings')->json('review');
        $data = self::OWNER + ['message' => "feat(envio): entrega ágil\n\nCalcula o frete.",
            'review' => $review, 'author' => 'Bia <bia@example.test>',
            'coauthors' => ['Ana <ana@example.test>'], 'signOff' => true];
        $hash = $this->gitPost('commit', $data)->assertOk()->json('hash');
        self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
        self::assertSame('const limite = 150', $this->git('show', 'HEAD:frete.ts'));
        self::assertSame("const limite = 180\n", $this->disk->get('projeto/frete.ts'));
        self::assertSame("M frete.ts\n?? fora.ts", $this->git('status', '--short'));
        self::assertSame('Bia bia@example.test Luís luis@example.test', $this->git('log', '-1', '--format=%an %ae %cn %ce'));
        $body = $this->git('log', '-1', '--format=%B');
        self::assertStringContainsString($data['message'], $body);
        self::assertStringContainsString('Co-authored-by: Ana <ana@example.test>', $body);
        self::assertStringContainsString('Signed-off-by: Luís <luis@example.test>', $body);
        $this->gitPost('commit-preview')->assertOk()->assertJsonCount(0, 'files')
            ->assertJsonPath('recent.0', $body)->assertJsonPath('lastAuthor', 'Bia <bia@example.test>');
        $this->gitPost('commit', $data)->assertUnprocessable();
        self::assertSame(1, (int) $this->git('rev-list', '--count', 'HEAD'));
    }

    public function test_commit_parcial_apos_nova_edicao_e_falha_de_validacao_preserva_o_resto_no_disco(): void
    {
        $this->start();
        $this->git('commit', '-m', 'Base');
        $base = "const limite = 150\n";
        $index = "const limite = 175\n";
        $disk = $index."const taxa = 10\n";
        $this->disk->put('projeto/frete.ts', $disk);
        $this->gitPost('index-text', ['source' => 'disk', 'path' => 'frete.ts',
            'base' => $base, 'current' => $disk, 'text' => $index])->assertOk();
        $disk = $index."const taxa = 12\n";
        $this->disk->put('projeto/frete.ts', $disk);
        $review = $this->gitPost('commit-preview')->assertOk()->assertJsonCount(1, 'files')->json('review');
        $this->gitPost('commit', self::OWNER + ['message' => '', 'review' => $review])->assertUnprocessable();
        self::assertSame(trim($base), $this->git('show', 'HEAD:frete.ts'));
        self::assertSame(trim($index), $this->git('show', ':frete.ts'));
        self::assertSame($disk, $this->disk->get('projeto/frete.ts'));
        $this->gitPost('commit', self::OWNER + ['message' => 'Ajusta só o limite', 'review' => $review])->assertOk();
        self::assertSame(trim($index), $this->git('show', 'HEAD:frete.ts'));
        self::assertSame($disk, $this->disk->get('projeto/frete.ts'));
        self::assertSame('frete.ts', $this->git('diff', '--name-only'));
    }

    public function test_correcao_de_commit_publicado_avisa_e_mantem_a_referencia_remota(): void
    {
        $this->start();
        $this->gitPost('commit-preview', ['amend' => true])->assertUnprocessable();
        $this->git('commit', '-m', 'Inicial');
        $head = $this->git('rev-parse', 'HEAD');
        $this->git('update-ref', 'refs/remotes/origin/main', $head);
        $review = $this->gitPost('commit-preview', ['amend' => true])->assertOk()
            ->assertJsonPath('published', true)->assertJsonPath('base', '')->assertJsonCount(1, 'files')->json('review');
        $data = self::OWNER + ['message' => 'Corrige mensagem', 'amend' => true, 'review' => $review];
        $this->gitPost('commit', $data)->assertUnprocessable();
        self::assertSame($head, $this->git('rev-parse', 'HEAD'));
        $this->gitPost('commit', $data + ['acknowledge' => true])->assertOk();
        self::assertNotSame($head, $this->git('rev-parse', 'HEAD'));
        self::assertSame($head, $this->git('rev-parse', 'refs/remotes/origin/main'));
        self::assertSame('Ana Luís Corrige mensagem', $this->git('log', '-1', '--format=%an %cn %s'));
        self::assertSame('1', $this->git('rev-list', '--count', 'HEAD'));
    }

    public function test_impede_previa_obsoleta_valida_campos_e_nao_expoe_o_conteudo_dos_alertas(): void
    {
        $this->start();
        $review = $this->gitPost('commit-preview')->assertOk()->json('review');
        $this->disk->put('projeto/frete.ts', "TODO: revisar   \ntoken = 'simulado-somente-para-testes'\n");
        $this->git('add', 'frete.ts');
        $this->gitPost('commit', self::OWNER + ['message' => 'Teste', 'review' => $review, 'acknowledge' => true])
            ->assertUnprocessable()->assertJsonPath('message', 'A preparação ou o histórico mudou. Revise o commit novamente.');
        $review = $this->gitPost('commit-preview')->assertOk()->assertJsonCount(3, 'warnings')
            ->assertDontSee('simulado-somente-para-testes')->json('review');
        $data = self::OWNER + ['message' => 'Teste', 'review' => $review];
        $this->gitPost('commit', $data)->assertUnprocessable();
        $data['acknowledge'] = true;
        foreach ([['message' => null], ['message' => "A\0B"], ['name' => "Ana\nBia"], ['email' => 'sem-arroba'],
            ['author' => 'Alguém'], ['coauthors' => ["Nome <a@b>\nTrailer"]], ['sign' => true]] as $invalid) {
            $this->gitPost('commit', $invalid + $data)->assertUnprocessable();
        }
        self::assertSame('frete.ts', $this->git('diff', '--cached', '--name-only'));
        $this->gitPost('commit', $data)->assertOk();
    }

    public function test_hooks_exigem_autorizacao_dupla_e_falha_preserva_o_preparo(): void
    {
        $this->start();
        $this->disk->put('projeto/.git/hooks/pre-commit', "#!/bin/sh\necho 'Verificação bloqueou o commit' >&2\nexit 1\n");
        chmod($this->directory.'/.git/hooks/pre-commit', 0700);
        config(['madhive.git.hooks' => false]);
        $review = $this->gitPost('commit-preview')->assertOk()->assertJsonPath('hooks.0', 'pre-commit')->json('review');
        $data = self::OWNER + ['message' => 'Teste', 'review' => $review];
        $this->gitPost('commit', $data)->assertUnprocessable();
        $this->gitPost('commit', $data + ['hooks' => true])->assertUnprocessable();
        config(['madhive.git.hooks' => true]);
        $data['review'] = $this->gitPost('commit-preview')->assertOk()->assertJsonPath('hooksAllowed', true)->json('review');
        $this->gitPost('commit', $data + ['hooks' => true])->assertUnprocessable()->assertSeeText('bloqueou');
        self::assertSame('frete.ts', $this->git('diff', '--cached', '--name-only'));
    }
}
