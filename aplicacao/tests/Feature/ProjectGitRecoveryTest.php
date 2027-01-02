<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitRecoveryTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private function initial(): string
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->git('config', 'core.autocrlf', 'false');

        return $this->save('Inicial', ['cálculo.txt' => "base\n", '.gitignore' => "cache/\n"]);
    }

    private function save(string $title, array $files): string
    {
        foreach ($files as $path => $text) {
            $this->disk->put('projeto/'.$path, $text);
        }
        $this->git('add', '-A');
        $this->git('commit', '-m', $title);

        return $this->git('rev-parse', 'HEAD');
    }

    private function preview(array $data): array
    {
        return $this->gitPost('recovery-preview', $data)->assertOk()->json();
    }

    private function apply(array $data): array
    {
        $preview = $this->preview($data);

        return $this->gitPost('recovery-apply', $data + [
            'confirmed' => true, 'review' => $preview['review'], 'typed' => $preview['confirmation'],
        ])->assertOk()->json();
    }

    public function test_reset_distingue_branch_indice_e_disco_e_desfaz_cada_modo(): void
    {
        $base = $this->initial();
        $tip = $this->save('Versão atual', ['cálculo.txt' => "atual\n", 'novo.txt' => "extra\n"]);
        foreach (['soft', 'mixed', 'hard'] as $mode) {
            $this->apply(['kind' => 'reset', 'hash' => $base, 'mode' => $mode]);
            self::assertSame($base, $this->git('rev-parse', 'HEAD'));
            self::assertSame($mode === 'soft' ? 'atual' : 'base', $this->git('show', ':cálculo.txt'));
            self::assertSame($mode === 'hard' ? "base\n" : "atual\n", $this->disk->get('projeto/cálculo.txt'));
            $this->gitPost('recovery-info')->assertOk()->assertJsonPath('undo.mode', $mode);
            $this->apply(['kind' => 'undo']);
            self::assertSame($tip, $this->git('rev-parse', 'HEAD'));
            self::assertSame('', $this->git('status', '--porcelain'));
            $this->gitPost('recovery-info')->assertOk()->assertJsonPath('undo', null);
        }
    }

    public function test_exige_previa_confirmacao_e_confere_arquivos_antes_de_descartar_ou_desfazer(): void
    {
        $base = $this->initial();
        $tip = $this->save('Segunda', ['cálculo.txt' => '2']);
        $data = ['kind' => 'reset', 'hash' => $base, 'mode' => 'hard'];
        $this->gitPost('recovery-preview', ['kind' => null])->assertUnprocessable();
        $this->gitPost('recovery-preview', ['kind' => 'reset', 'mode' => 'soft', 'hash' => 'HEAD~1'])->assertUnprocessable();
        $this->gitPost('recovery-preview', ['kind' => 'undo'])->assertUnprocessable();
        $review = $this->preview($data)['review'];
        $this->gitPost('recovery-apply', $data + ['confirmed' => true, 'typed' => 'outra', 'review' => $review])->assertUnprocessable();
        $this->disk->put('projeto/cálculo.txt', 'edição');
        $this->gitPost('recovery-apply', $data + ['confirmed' => true, 'typed' => 'main', 'review' => $review])->assertUnprocessable();
        self::assertSame('edição', $this->disk->get('projeto/cálculo.txt'));
        self::assertSame($tip, $this->git('rev-parse', 'HEAD'));
        $this->disk->put('projeto/livre.txt', 'livre');
        $this->gitPost('recovery-preview', $data)->assertUnprocessable();
        $this->disk->delete('projeto/livre.txt');
        $this->disk->put('projeto/cálculo.txt', '2');
        $this->apply($data);
        $undoReview = $this->preview(['kind' => 'undo'])['review'];
        $this->disk->put('projeto/cálculo.txt', 'outra edição');
        $this->gitPost('recovery-info')->assertOk()->assertJsonPath('undo', null);
        $this->gitPost('recovery-apply', ['kind' => 'undo', 'review' => $undoReview, 'typed' => 'main', 'confirmed' => true])->assertUnprocessable();
        self::assertSame('outra edição', $this->disk->get('projeto/cálculo.txt'));
    }

    public function test_recupera_hash_orfao_comprovado_pelo_reflog_sem_trocar_a_branch(): void
    {
        $base = $this->initial();
        $lost = $this->save('Anterior', ['perdido.txt' => 'guardado']);
        $this->git('reset', '--hard', $base);
        $this->gitPost('recovery-info')->assertOk()->assertJsonPath('entries.1.hash', $lost);
        $this->gitPost('recovery-info', ['logRef' => 'main'])->assertOk()->assertJsonPath('entries.1.hash', $lost);
        $this->gitPost('recovery-info', ['logRef' => '--all'])->assertUnprocessable();
        $input = ['kind' => 'recover', 'name' => 'recuperada'];
        $this->gitPost('recovery-preview', $input + ['hash' => str_repeat('a', 40)])->assertUnprocessable();
        $this->apply($input + ['hash' => $lost]);
        self::assertSame($base, $this->git('rev-parse', 'HEAD'));
        self::assertSame('guardado', $this->git('show', 'recuperada:perdido.txt'));
        $this->gitPost('recovery-preview', $input + ['hash' => $lost])->assertUnprocessable();
    }

    public function test_reflog_oculta_endereco_com_segredos_e_reset_respeita_ignorados_e_arquivos_ocultos(): void
    {
        $base = $this->initial();
        $this->disk->put('projeto/cache/a.txt', 'histórico');
        $this->git('add', '-f', 'cache/a.txt');
        $this->git('commit', '-m', 'Adiciona arquivo');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('branch', 'origem');
        $this->git('reset', '--hard', $base);
        $this->git('update-ref', '-m', 'clone: from https://conta:token-de-teste@exemplo.invalid/r', 'refs/heads/exemplo', $base);
        $this->gitPost('recovery-info', ['logRef' => 'exemplo'])->assertOk()->assertJsonPath('entries.0.subject', 'clone: from [destino]');
        $data = ['kind' => 'reset', 'mode' => 'hard', 'hash' => $hash];
        $this->disk->put('projeto/cache/a.txt', 'ignorado');
        $this->gitPost('recovery-preview', $data)->assertUnprocessable();
        self::assertSame('ignorado', $this->disk->get('projeto/cache/a.txt'));
        $this->disk->delete('projeto/cache/a.txt');
        $this->git('update-index', '--assume-unchanged', 'cálculo.txt');
        $this->gitPost('recovery-preview', $data)->assertUnprocessable();
        self::assertSame($base, $this->git('rev-parse', 'HEAD'));
    }

    public function test_cherry_pick_preserva_autor_reaplica_stash_e_revert_cria_outra_revisao(): void
    {
        $this->initial();
        $this->git('checkout', '-b', 'origem');
        $hash = $this->save('Entrada', ['entrada.txt' => 'entrada']);
        $this->git('checkout', 'main');
        $this->disk->put('projeto/cálculo.txt', 'preparado');
        $this->git('add', 'cálculo.txt');
        $this->disk->put('projeto/cálculo.txt', 'disco');
        $data = ['kind' => 'cherry-pick', 'hash' => $hash];
        $this->gitPost('recovery-preview', $data)->assertUnprocessable();
        self::assertFalse($this->apply($data + ['stash' => true])['conflicts']);
        self::assertSame('Ana', $this->git('log', '-1', '--format=%an'));
        self::assertSame('preparado', $this->git('show', ':cálculo.txt'));
        self::assertSame('disco', $this->disk->get('projeto/cálculo.txt'));
        self::assertSame('', $this->git('stash', 'list'));
        $this->git('stash', 'push');
        $before = $this->git('rev-parse', 'HEAD');
        $this->apply(['kind' => 'revert', 'hash' => $before]);
        self::assertSame($before, $this->git('rev-parse', 'HEAD^'));
        $this->disk->assertMissing('projeto/entrada.txt');
    }

    public function test_conflito_em_cherry_pick_pode_ser_abortado_ou_concluido_e_recusa_sequencia_externa(): void
    {
        $this->initial();
        $this->git('checkout', '-b', 'origem');
        $hash = $this->save('Entrada', ['cálculo.txt' => 'entrada']);
        $this->git('checkout', 'main');
        $local = $this->save('Local', ['cálculo.txt' => 'local']);
        $data = ['kind' => 'cherry-pick', 'hash' => $hash];
        self::assertTrue($this->apply($data)['conflicts']);
        $this->disk->makeDirectory('projeto/.git/sequencer');
        $this->gitPost('operation-abort', ['confirmed' => true])->assertUnprocessable();
        $this->disk->deleteDirectory('projeto/.git/sequencer');
        $this->gitPost('operation-abort', ['confirmed' => true])->assertOk();
        self::assertSame($local, $this->git('rev-parse', 'HEAD'));
        self::assertSame('local', $this->disk->get('projeto/cálculo.txt'));
        self::assertTrue($this->apply($data)['conflicts']);
        $this->gitPost('operation-continue', ['confirmed' => true])->assertUnprocessable();
        $this->disk->put('projeto/cálculo.txt', 'final');
        $this->git('add', 'cálculo.txt');
        $this->gitPost('operation-continue', ['confirmed' => true])->assertOk();
        self::assertSame('final', $this->git('show', 'HEAD:cálculo.txt'));
        self::assertSame('Ana', $this->git('log', '-1', '--format=%an'));
    }

    public function test_rebase_reordena_edita_divide_junta_e_descarta_sem_roteiro_executavel(): void
    {
        $base = $this->initial();
        $first = $this->save('Primeiro', ['a.txt' => 'a']);
        $second = $this->save('Segundo', ['b.txt' => 'b', 'c.txt' => 'c']);
        $discard = $this->save('Descartar', ['d.txt' => 'd']);
        $last = $this->save('Juntar', ['e.txt' => 'e']);
        $this->gitPost('recovery-sequence', ['hash' => $base])->assertOk()->assertJsonPath('items.1.hash', $second);
        $data = ['kind' => 'rebase', 'hash' => $base];
        $steps = [
            ['hash' => $second, 'step' => 'split', 'message' => 'Separado', 'second' => 'Outra parte', 'paths' => ['b.txt']],
            ['hash' => $first, 'step' => 'edit', 'message' => 'Nova mensagem'],
            ['hash' => $discard, 'step' => 'drop'],
            ['hash' => $last, 'step' => 'squash'],
        ];
        $this->gitPost('recovery-preview', $data + ['steps' => [['hash' => $first, 'step' => 'exec']]])->assertUnprocessable();
        $this->gitPost('recovery-preview', $data + ['steps' => array_fill(0, 4, $steps[0])])->assertUnprocessable();
        $wrong = $steps;
        $wrong[0]['paths'] = ['../x'];
        $this->gitPost('recovery-preview', $data + ['steps' => $wrong])->assertUnprocessable();
        $this->apply($data + compact('steps'));
        self::assertSame("Separado\nOutra parte\nNova mensagem", $this->git('log', '--reverse', '--format=%s', $base.'..HEAD'));
        self::assertSame("Nova mensagem\n\nJuntar", $this->git('log', '-1', '--format=%B'));
        self::assertSame('b.txt', $this->git('diff', '--name-only', $base, 'HEAD~2'));
        self::assertSame('c.txt', $this->git('diff', '--name-only', 'HEAD~2', 'HEAD~1'));
        self::assertSame('', $this->git('status', '--porcelain'));
        $this->disk->assertMissing('projeto/d.txt');
        $this->apply(['kind' => 'undo']);
        self::assertSame($last, $this->git('rev-parse', 'HEAD'));
        $this->disk->assertExists('projeto/d.txt');
    }

    public function test_fixup_e_rebase_recusam_sequencia_que_gera_conflitos_sem_trocar_a_ponta(): void
    {
        $base = $this->initial();
        $first = $this->save('Calcular', ['cálculo.txt' => "valor\n"]);
        $this->disk->put('projeto/cálculo.txt', "valor corrigido\n");
        $this->git('add', '-A');
        $this->apply(['kind' => 'fixup', 'hash' => $first]);
        self::assertSame('fixup! Calcular', $this->git('log', '-1', '--format=%s'));
        $last = $this->git('rev-parse', 'HEAD');
        $input = ['kind' => 'rebase', 'hash' => $base];
        $steps = [['hash' => $first, 'step' => 'drop'], ['hash' => $last, 'step' => 'pick']];
        $preview = $this->preview($input + compact('steps'));
        $this->gitPost('recovery-apply', $input + compact('steps') + ['review' => $preview['review'], 'typed' => 'main', 'confirmed' => true])->assertUnprocessable();
        self::assertSame($last, $this->git('rev-parse', 'HEAD'));
        $steps[0]['step'] = 'pick';
        $steps[1]['step'] = 'fixup';
        $this->apply($input + compact('steps'));
        self::assertSame($base, $this->git('rev-parse', 'HEAD^'));
        self::assertSame('Calcular', $this->git('log', '-1', '--format=%s'));
        self::assertSame("valor corrigido\n", $this->disk->get('projeto/cálculo.txt'));
    }

    public function test_bisect_encontra_primeiro_commit_ruim_e_volta_a_branch_original(): void
    {
        $base = $this->initial();
        $first = $this->save('Regressão', ['cálculo.txt' => '1']);
        $last = $this->save('Seguinte', ['cálculo.txt' => '2']);
        $this->apply(['kind' => 'bisect', 'bisect' => 'start', 'hash' => $base]);
        self::assertSame($first, $this->git('rev-parse', 'HEAD'));
        $this->gitPost('recovery-info')->assertOk()->assertJsonPath('bisect.remaining', 1);
        $this->apply(['kind' => 'bisect', 'bisect' => 'bad']);
        $this->gitPost('recovery-info')->assertOk()->assertJsonPath('bisect.remaining', 0)->assertJsonPath('bisect.bad', $first);
        $this->apply(['kind' => 'bisect', 'bisect' => 'reset']);
        self::assertSame('main', $this->git('branch', '--show-current'));
        self::assertSame($last, $this->git('rev-parse', 'HEAD'));
    }

    public function test_gitflow_funcionalidade_versao_e_correcao_preservam_branch_e_atualizam_destinos(): void
    {
        $this->initial();
        $this->git('branch', 'develop');
        foreach (['feature' => 'preco', 'release' => 'v1', 'hotfix' => 'v1.1'] as $flow => $name) {
            $data = compact('flow', 'name') + ['main' => 'main', 'develop' => 'develop'];
            $this->apply(['kind' => 'flow-start'] + $data);
            self::assertSame($flow.'/'.$name, $this->git('branch', '--show-current'));
            $hash = $this->save('Aplicar '.$name, [$name.'.txt' => $name]);
            $this->apply(['kind' => 'flow-finish'] + $data);
            self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
            self::assertSame($name, $this->git('show', 'develop:'.$name.'.txt'));
            if ($flow !== 'feature') {
                self::assertSame($name, $this->git('show', 'main:'.$name.'.txt'));
                self::assertSame($this->git('rev-parse', 'main'), $this->git('rev-parse', 'refs/tags/'.$name));
            }
            $this->gitPost('recovery-preview', ['kind' => 'flow-finish'] + $data)->assertUnprocessable();
        }
    }

    public function test_gitflow_com_conflito_na_segunda_integracao_nao_publica_a_primeira_nem_a_tag(): void
    {
        $main = $this->initial();
        $this->git('checkout', '-b', 'develop');
        $develop = $this->save('Mudança em desenvolvimento', ['cálculo.txt' => 'desenvolvimento']);
        $this->git('checkout', '-b', 'hotfix/v1', 'main');
        $head = $this->save('Correção', ['cálculo.txt' => 'correção']);
        $input = ['kind' => 'flow-finish', 'flow' => 'hotfix', 'name' => 'v1', 'main' => 'main', 'develop' => 'develop'];
        $review = $this->preview($input)['review'];
        $this->gitPost('recovery-apply', $input + ['review' => $review, 'confirmed' => true])->assertUnprocessable();
        self::assertSame($main, $this->git('rev-parse', 'main'));
        self::assertSame($develop, $this->git('rev-parse', 'develop'));
        self::assertSame($head, $this->git('rev-parse', 'HEAD'));
        self::assertSame('', $this->git('tag', '--list'));
    }
}
