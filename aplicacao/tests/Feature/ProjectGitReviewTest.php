<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitReviewTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private function start(): string
    {
        $this->gitProject('origem');
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/origem/ação.txt', "original\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Início');

        return $this->git('rev-parse', 'HEAD');
    }

    public function test_compara_intervalo_pela_base_comum_validando_as_duas_revisoes(): void
    {
        $base = $this->start();
        $this->git('checkout', '-b', 'topico');
        $this->disk->put('projeto/origem/ação.txt', "tópico\n");
        $this->git('commit', '-am', 'Altera');
        $to = $this->git('rev-parse', 'HEAD');
        $this->git('checkout', 'main');
        $this->disk->put('projeto/origem/outro.txt', "outra frente\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Em paralelo');
        $from = $this->git('rev-parse', 'HEAD');
        $range = compact('from', 'to') + ['version' => ''];
        $this->gitPost('review-range', $range)->assertOk()->assertJsonCount(2, 'files');
        $this->gitPost('review-range', ['ancestor' => true] + $range)->assertOk()
            ->assertJsonPath('base', $base)->assertJsonCount(1, 'files')->assertJsonPath('files.0.path', 'ação.txt');
        foreach (['HEAD', null, '--all', 'disk', str_repeat('0', 40)] as $bad) {
            $this->gitPost('review-range', ['from' => $bad, 'ancestor' => true] + $range)->assertUnprocessable();
        }
        $this->git('checkout', '--orphan', 'isolada');
        $this->git('commit', '-m', 'Sem ancestral');
        $this->gitPost('review-range', ['from' => $this->git('rev-parse', 'HEAD'), 'ancestor' => true] + $range)
            ->assertUnprocessable()->assertJsonFragment(['message' => 'Não há uma base comum única. Selecione a base diretamente.']);
    }

    public function test_atalho_prefere_a_raiz_mais_proxima_e_nao_procura_fora_do_projeto(): void
    {
        $this->start();
        $this->disk->makeDirectory('projeto/origem/lib/modulo/src');
        $this->git('init', '-b', 'topico', 'lib/modulo');
        $this->postJson(self::API.'status', ['folder' => 'origem/lib/modulo/src'])->assertOk()
            ->assertJsonPath('root', 'origem/lib/modulo')->assertJsonPath('branch', 'topico');
        $this->postJson(self::API.'status', ['folder' => 'origem/lib'])->assertOk()->assertJsonPath('root', 'origem');
        $this->postJson(self::API.'status', ['folder' => '../fora'])->assertUnprocessable();
        $this->postJson(self::API.'status', ['folder' => ''])->assertUnprocessable();
    }

    public function test_duas_pastas_usam_os_discos_reais_sem_cruzar_a_raiz_ou_gravar_no_indice(): void
    {
        $hash = $this->start();
        $this->git('worktree', 'add', '--detach', '../alternativa', $hash);
        $this->git('worktree', 'add', '--detach', '../../fora', $hash);
        $id = $this->gitPost('review-worktrees')->assertOk()->assertJsonCount(1, 'items')
            ->assertJsonPath('items.0.label', 'Disco · alternativa')->json('items.0.id');
        $this->disk->put('projeto/alternativa/ação.txt', "revisão\n");
        $this->disk->put('projeto/origem/ação.txt', "parcial\n");
        $this->git('add', '.');
        $this->disk->put('projeto/origem/ação.txt', "disco\n");
        $index = $this->disk->get('projeto/origem/.git/index');
        $input = ['version' => '', 'from' => $id, 'to' => 'disk'];
        $this->gitPost('review-range', $input)->assertOk()->assertJsonCount(1, 'files')->assertJsonPath('files.0.path', 'ação.txt');
        $this->gitPost('review-range', ['to' => $hash] + $input)->assertOk()->assertJsonCount(1, 'files');
        $this->gitPost('review-pair', $input + ['path' => 'ação.txt'])->assertOk()
            ->assertJsonPath('before.text', "revisão\n")->assertJsonPath('after.text', "disco\n");
        $this->disk->put('projeto/alternativa/ação.txt', "disco\n");
        $this->gitPost('review-range', $input)->assertOk()->assertJsonCount(0, 'files');
        $this->git('-C', '../alternativa', 'update-index', '--chmod=+x', 'ação.txt');
        $this->gitPost('review-range', $input)->assertOk()->assertJsonPath('files.0.mode', 'chmod');
        $this->disk->delete('projeto/alternativa/ação.txt');
        $this->gitPost('review-range', $input)->assertOk()->assertJsonPath('files.0.status', 'A');
        $this->gitPost('review-range', ['version' => '', 'from' => 'disk', 'to' => $id])->assertOk()->assertJsonPath('files.0.status', 'D');
        $this->gitPost('review-pair', $input + ['path' => '../fora/ação.txt'])->assertUnprocessable();
        $this->gitPost('review-range', ['from' => 'worktree:'.hash('sha256', '../fora')] + $input)->assertUnprocessable();
        self::assertSame($index, $this->disk->get('projeto/origem/.git/index'));
        $this->git('worktree', 'remove', '--force', '../alternativa');
        $this->gitPost('review-pair', $input + ['path' => 'ação.txt'])->assertUnprocessable();
    }

    public function test_compara_imagem_pelo_conteudo_e_recusa_arquivo_invalido_ou_programa_do_cliente(): void
    {
        $hash = $this->start();
        $pixel = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII=';
        $this->disk->put('projeto/origem/pixel.png', base64_decode($pixel));
        $input = ['root' => 'origem', 'path' => 'pixel.png', 'from' => $hash, 'to' => 'disk'];
        $this->postJson(self::API.'compare', $input)->assertOk()->assertJsonPath('after.text', null)
            ->assertJsonPath('after.image', 'data:image/png;base64,'.$pixel);
        $this->disk->put('projeto/origem/pixel.png', "\0imagem inválida");
        $this->postJson(self::API.'compare', $input)->assertOk()->assertJsonMissingPath('after.image');
        config(['madhive.git.diff' => null]);
        $this->gitPost('review-external', ['program' => 'diff', 'path' => 'ação.txt'] + $input)->assertUnprocessable();
        config(['madhive.git.diff' => $this->directory.DIRECTORY_SEPARATOR.'ação.txt']);
        $this->gitPost('review-external', ['path' => 'ação.txt'] + $input)->assertUnprocessable();
    }

    public function test_comparador_autorizado_recebe_somente_copias_das_versoes_de_texto(): void
    {
        $tool = PHP_OS_FAMILY === 'Windows' ? getenv('ProgramFiles').'\Git\usr\bin\diff.exe' : '/usr/bin/diff';
        if (! is_executable($tool)) {
            self::markTestSkipped('Comparador unificado ausente no ambiente.');
        }
        config(['madhive.git.diff' => $tool]);
        $hash = $this->start();
        $input = ['path' => 'ação.txt', 'from' => $hash, 'to' => 'disk', 'version' => ''];
        $this->gitPost('review-external', $input)->assertOk()->assertJsonPath('output', '');
        $this->disk->put('projeto/origem/ação.txt', "alterado\n");
        $output = $this->gitPost('review-external', $input)->assertOk()->json('output');
        self::assertStringContainsString('-original', $output);
        self::assertStringContainsString('+alterado', $output);
        self::assertStringNotContainsString($this->directory, $output);
        $this->gitPost('review-external', ['from' => 'empty'] + $input)->assertUnprocessable();
    }
}
