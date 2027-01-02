<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitIntegrationTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const FILE = 'cálculo.txt';

    private function divergence(?string $ours = "atual\n", string $theirs = "entrada\n", ?string $base = "base\n"): string
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->git('config', 'core.autocrlf', 'false');
        $this->disk->put('projeto/.gitignore', "cache/\n");
        $file = 'projeto/'.self::FILE;
        if ($base !== null) {
            $this->disk->put($file, $base);
        }
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $this->git('checkout', '-b', 'entrada');
        $this->disk->put($file, $theirs);
        $this->git('add', '.');
        $this->git('commit', '-m', 'Entrada');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', 'main');
        if ($ours !== null) {
            $this->disk->put($file, $ours);
        } else {
            $this->disk->delete($file);
        }
        $this->git('add', '-A');
        $this->git('commit', '-m', 'Local');

        return $hash;
    }

    private function begin(string $hash, string $strategy): array
    {
        $request = compact('hash', 'strategy');
        $preview = $this->gitPost('integration-preview', $request)->assertOk()
            ->assertJsonPath('canIntegrate', true)->json();

        return $this->gitPost('integrate', $request + ['confirmed' => true, 'review' => $preview['review']])->assertOk()->json();
    }

    public function test_avanco_confere_revisoes_arquivos_pendentes_e_ignorados(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/.gitignore', "cache/\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $this->git('checkout', '-b', 'nova');
        $this->disk->put('projeto/cache/item', 'do git');
        $this->git('add', '--force', 'cache/item');
        $this->git('commit', '-m', 'Entrada');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', 'main');
        $this->disk->put('projeto/cache/item', 'ignorado');
        $input = ['hash' => $hash, 'strategy' => 'ff'];
        $this->gitPost('integration-preview', $input)->assertOk()->assertJsonPath('canIntegrate', false)
            ->assertJsonPath('files.0.path', 'cache/item')->assertJsonPath('fastForward', true);
        $this->disk->delete('projeto/cache/item');
        $this->disk->put('projeto/a.txt', 'novo');
        $this->gitPost('integration-preview', $input)->assertOk()->assertJsonPath('canIntegrate', false);
        $this->disk->delete('projeto/a.txt');
        $this->gitPost('integrate', $input + ['confirmed' => true, 'review' => 'obsoleta'])->assertUnprocessable();
        self::assertFalse($this->begin($hash, 'ff')['conflicts']);
        self::assertSame('do git', $this->disk->get('projeto/cache/item'));
        self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
        $this->gitPost('integration-preview', $input)->assertOk()->assertJsonPath('canIntegrate', false);
    }

    public function test_merge_apresenta_tres_lados_recusa_resultado_desatualizado_e_continua(): void
    {
        $hash = $this->divergence();
        $this->gitPost('integration-preview', ['hash' => $hash, 'strategy' => 'ff'])->assertOk()
            ->assertJsonPath('fastForward', false)->assertJsonPath('canIntegrate', false)
            ->assertJsonPath('risks.0', self::FILE)->assertJsonPath('ahead', 1)->assertJsonPath('behind', 1);
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        $this->gitPost('operation-continue', ['confirmed' => true])->assertUnprocessable();
        $this->gitPost('operation-skip', ['confirmed' => true])->assertUnprocessable();
        $input = ['path' => self::FILE];
        $review = $this->gitPost('conflict-detail', $input)->assertOk()->assertJsonPath('ours.text', "atual\n")
            ->assertJsonPath('base.text', "base\n")->assertJsonPath('theirs.text', "entrada\n")
            ->assertJsonPath('operation', 'Merge')->assertJsonPath('canUseDisk', false)->assertJsonPath('editable', true)->json('review');
        $input += ['choice' => 'text', 'confirmed' => true, 'review' => $review];
        $this->gitPost('conflict-resolve', $input + ['text' => "<<<<<<< HEAD\natual\n=======\nentrada\n>>>>>>> outra\n"])->assertUnprocessable();
        $this->disk->put('projeto/'.self::FILE, "externo\n");
        $this->gitPost('conflict-resolve', $input + ['text' => "final\n"])->assertUnprocessable();
        $input['review'] = $this->gitPost('conflict-detail', $input)->assertOk()->assertJsonPath('canUseDisk', true)->json('review');
        $this->gitPost('conflict-resolve', $input + ['text' => "final\n", 'mode' => '100755'])->assertOk()->assertJsonPath('conflicts', false);
        self::assertStringStartsWith('100755', $this->git('ls-files', '--stage', '--', self::FILE));
        $this->gitPost('operation-continue', ['confirmed' => true])->assertOk()->assertJsonPath('operation', null);
        self::assertSame('final', $this->git('show', 'HEAD:'.self::FILE));
        self::assertSame($hash, $this->git('rev-parse', 'HEAD^2'));
    }

    public function test_rebase_inverte_lados_resolve_pela_entrada_e_preserva_autoria(): void
    {
        $hash = $this->divergence();
        self::assertTrue($this->begin($hash, 'rebase')['conflicts']);
        $review = $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()
            ->assertJsonPath('operation', 'Rebase')->assertJsonPath('ours.text', "entrada\n")
            ->assertJsonPath('theirs.text', "atual\n")->json('review');
        $this->gitPost('conflict-resolve', ['path' => self::FILE, 'choice' => 'theirs', 'confirmed' => true, 'review' => $review])->assertOk();
        $this->gitPost('operation-continue', ['confirmed' => true])->assertOk()->assertJsonPath('operation', null);
        self::assertSame('main', $this->git('branch', '--show-current'));
        self::assertSame($hash, $this->git('rev-parse', 'HEAD^1'));
        self::assertSame('Ana', $this->git('log', '-1', '--format=%an'));
        self::assertSame("atual\n", $this->disk->get('projeto/'.self::FILE));
    }

    public function test_aborta_merge_e_rebase_e_pode_pular_apenas_no_rebase(): void
    {
        $hash = $this->divergence();
        $local = $this->git('rev-parse', 'HEAD');
        foreach (['merge', 'rebase'] as $strategy) {
            self::assertTrue($this->begin($hash, $strategy)['conflicts']);
            $this->gitPost('operation-abort', ['confirmed' => true])->assertOk()->assertJsonPath('operation', null);
            self::assertSame($local, $this->git('rev-parse', 'HEAD'));
            self::assertSame("atual\n", $this->disk->get('projeto/'.self::FILE));
        }
        self::assertTrue($this->begin($hash, 'rebase')['conflicts']);
        $this->gitPost('operation-skip', ['confirmed' => true])->assertOk()->assertJsonPath('operation', null);
        self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
    }

    public function test_conflito_binario_aceita_um_lado_sem_expor_bytes_nem_permitir_texto(): void
    {
        $hash = $this->divergence("a\0a", "b\0b", "c\0c");
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        $review = $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()
            ->assertJsonPath('editable', false)->assertJsonPath('kind', 'Binário ou não textual')->json('review');
        $data = ['review' => $review, 'path' => self::FILE, 'confirmed' => true];
        $this->gitPost('conflict-resolve', $data + ['choice' => 'text', 'text' => 'novo'])->assertUnprocessable();
        $this->gitPost('conflict-resolve', $data + ['choice' => 'theirs'])->assertOk();
        self::assertSame("b\0b", $this->disk->get('projeto/'.self::FILE));
    }

    public function test_exclusao_permite_remover_o_nome_ausente_de_um_lado(): void
    {
        $hash = $this->divergence(null);
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        $review = $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()
            ->assertJsonPath('ours.text', null)->assertJsonPath('kind', 'Exclusão ou renomeação')->json('review');
        $data = ['review' => $review, 'path' => self::FILE, 'confirmed' => true];
        $this->gitPost('conflict-resolve', $data + ['choice' => 'ours'])->assertUnprocessable();
        $this->gitPost('conflict-detail', ['path' => '../cálculo.txt'])->assertUnprocessable();
        $this->gitPost('conflict-detail', ['path' => "a\0b"])->assertUnprocessable();
        $this->gitPost('conflict-resolve', ['confirmed' => false, 'choice' => 'delete'] + $data)->assertUnprocessable();
        $this->gitPost('conflict-resolve', $data + ['choice' => 'delete'])->assertOk();
        $this->disk->assertMissing('projeto/'.self::FILE);
    }

    public function test_rebase_modificado_externamente_exige_retomada_na_origem(): void
    {
        $hash = $this->divergence(base: null);
        self::assertTrue($this->begin($hash, 'rebase')['conflicts']);
        $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()->assertJsonPath('kind', 'Adicionado nos dois lados');
        $this->disk->put('projeto/.git/rebase-merge/git-rebase-todo', "# alteração externa\n");
        $this->gitPost('operation-skip', ['confirmed' => true])->assertUnprocessable();
        $this->gitPost('operation-abort', ['confirmed' => true])->assertUnprocessable();
    }

    public function test_renomeacoes_para_destinos_diferentes_podem_manter_apenas_o_nome_escolhido(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/base.txt', 'texto');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $this->git('checkout', '-b', 'entrada');
        $this->git('mv', 'base.txt', 'novo.txt');
        $this->git('commit', '-m', 'Novo');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', 'main');
        $this->git('mv', 'base.txt', 'atual.txt');
        $this->git('commit', '-m', 'Local');
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        foreach (['base.txt' => 'delete', 'novo.txt' => 'theirs', 'atual.txt' => 'delete'] as $path => $choice) {
            $review = $this->gitPost('conflict-detail', compact('path'))->assertOk()->json('review');
            $this->gitPost('conflict-resolve', compact('path', 'choice', 'review') + ['confirmed' => true])->assertOk();
        }
        self::assertSame('novo.txt', $this->git('ls-files'));
        self::assertSame('texto', $this->disk->get('projeto/novo.txt'));
    }

    public function test_resolve_um_arquivo_editado_no_disco_sem_regrava_lo(): void
    {
        $hash = $this->divergence();
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        $this->disk->put('projeto/'.self::FILE, '');
        $review = $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()
            ->assertJsonPath('canUseDisk', true)->json('review');
        $this->gitPost('conflict-resolve', ['path' => self::FILE, 'choice' => 'disk', 'confirmed' => true, 'review' => $review])
            ->assertOk()->assertJsonPath('conflicts', false);
        self::assertSame('0', $this->git('cat-file', '-s', ':'.self::FILE));
    }

    public function test_conflito_de_submodulo_troca_so_o_ponteiro_sem_abrir_o_repositorio_filho(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->git('commit', '--allow-empty', '-m', 'Base');
        $base = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', '-b', 'entrada');
        $this->git('commit', '--allow-empty', '-m', 'Revisão');
        $theirs = $this->git('rev-parse', 'HEAD');
        $this->git('update-index', '--add', '--cacheinfo', '160000,'.$theirs.',modulo');
        $this->git('commit', '-m', 'Entrada');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', 'main');
        $this->disk->makeDirectory('projeto/modulo');
        $this->git('update-index', '--add', '--cacheinfo', '160000,'.$base.',modulo');
        $this->git('commit', '-m', 'Local');
        self::assertTrue($this->begin($hash, 'merge')['conflicts']);
        $review = $this->gitPost('conflict-detail', ['path' => 'modulo'])->assertOk()
            ->assertJsonPath('kind', 'Submódulo')->assertJsonPath('theirs.hash', $theirs)->json('review');
        $this->gitPost('conflict-resolve', ['path' => 'modulo', 'choice' => 'theirs', 'confirmed' => true, 'review' => $review])->assertOk();
        self::assertStringStartsWith('160000 '.$theirs.' 0', $this->git('ls-files', '--stage', '--', 'modulo'));
    }
}
