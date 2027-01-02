<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;

final class ProjectGitScaleTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private function setupOrigin(): string
    {
        $this->gitProject('origem');
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/origem/src/site/início.ts', "primeiro\n");
        $this->disk->put('projeto/origem/src/base.txt', 'base');
        $this->disk->put('projeto/origem/testes/teste.txt', 'teste');
        $this->disk->put('projeto/origem/arquivo.txt', 'raiz');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $first = $this->git('rev-parse', 'HEAD');
        $this->disk->put('projeto/origem/src/site/início.ts', "segundo\n");
        $this->git('commit', '-am', 'Atualização');
        $this->disk->put('projeto/origem/src/site/início.ts', "atual\n");
        $this->git('commit', '-am', 'Final');

        return $first;
    }

    private function copyRequest(string $kind, array $data): TestResponse
    {
        $version = $kind === 'clone' ? '' : $this->postJson(self::API.'status', ['root' => 'destino'])->assertOk()->json('version');

        return $this->postJson(self::API.'remote/'.$kind, $data + ['root' => 'destino', 'url' => 'origem',
            'version' => $version, 'name' => 'origin', 'confirmed' => true]);
    }

    public function test_clone_raso_amplia_so_por_pedido_e_completa_o_historico_sem_mudar_o_disco(): void
    {
        $this->setupOrigin();
        $this->disk->makeDirectory('projeto/destino');
        foreach ([-1, 0, '3', 100001] as $depth) {
            $this->copyRequest('clone', compact('depth'))->assertUnprocessable();
        }
        $this->copyRequest('clone', ['depth' => 1])->assertOk();
        $this->postJson(self::API.'status', ['root' => 'destino'])->assertOk()->assertJsonPath('shallow', true);
        self::assertSame('1', $this->git('-C', '../destino', 'rev-list', '--count', 'HEAD'));
        $this->copyRequest('expand', ['kind' => 'deepen', 'depth' => 1, 'confirmed' => false])->assertUnprocessable();
        $this->copyRequest('expand', ['kind' => 'deepen', 'depth' => 1])->assertOk();
        self::assertSame('2', $this->git('-C', '../destino', 'rev-list', '--count', 'HEAD'));
        $this->copyRequest('expand', ['kind' => 'full'])->assertOk();
        self::assertSame('3', $this->git('-C', '../destino', 'rev-list', '--count', 'HEAD'));
        $this->postJson(self::API.'status', ['root' => 'destino'])->assertOk()->assertJsonPath('shallow', false);
        self::assertSame("atual\n", $this->disk->get('projeto/destino/src/site/início.ts'));
        $this->copyRequest('expand', ['kind' => 'full'])->assertUnprocessable();
    }

    public function test_clone_parcial_materializa_a_ponta_e_nao_busca_objeto_historico_automaticamente(): void
    {
        $first = $this->setupOrigin();
        $this->git('config', 'uploadpack.allowFilter', 'true');
        $this->disk->makeDirectory('projeto/destino');
        $this->copyRequest('clone', ['partial' => true])->assertOk();
        $workspace = ['root' => 'destino', 'version' => ''];
        $this->gitPost('workspace-info', $workspace)->assertOk()->assertJsonPath('promisors', ['origin']);
        self::assertSame("atual\n", $this->disk->get('projeto/destino/src/site/início.ts'));
        $missing = fn () => $this->git('--no-lazy-fetch', '-C', '../destino', 'rev-list', '--objects', '--missing=print', 'HEAD');
        $before = $missing();
        self::assertStringContainsString('?', $before);
        $comparison = ['root' => 'destino', 'path' => 'src/site/início.ts', 'from' => $first, 'to' => 'disk'];
        $this->postJson(self::API.'compare', $comparison)->assertUnprocessable();
        self::assertSame($before, $missing());
        $this->copyRequest('expand', ['kind' => 'objects'])->assertOk();
        $this->gitPost('workspace-info', $workspace)->assertOk()->assertJsonPath('promisors', []);
        self::assertStringNotContainsString('?', $missing());
        $this->postJson(self::API.'compare', $comparison)->assertOk()->assertJsonPath('before.text', "primeiro\n");
        $this->copyRequest('expand', ['kind' => 'objects'])->assertUnprocessable();
    }

    private function info(): array
    {
        return $this->gitPost('workspace-info', ['version' => ''])->assertOk()->json();
    }

    public function test_reserva_para_agente_isola_indice_e_so_remove_a_copia_limpa_conferida(): void
    {
        $hash = $this->setupOrigin();
        $target = 'Tarefa A';
        $setup = compact('hash', 'target') + ['kind' => 'new', 'branch' => 'tarefas/a', 'agent' => true,
            'reason' => 'Impostos', 'confirmed' => true];
        $this->gitPost('worktree-create', $setup)->assertOk();
        $items = array_column($this->info()['items'], null, 'root');
        self::assertTrue($items['origem']['main']);
        self::assertTrue($items[$target]['locked']);
        self::assertSame('Agente · Impostos', $items[$target]['reason']);
        self::assertSame($hash, $items[$target]['hash']);
        $this->gitPost('worktree-preview', ['target' => $target, 'version' => ''])->assertUnprocessable();
        $lock = ['target' => $target, 'token' => $items[$target]['token'], 'confirmed' => true];
        $this->gitPost('worktree-unlock', $lock)->assertOk();
        $this->gitPost('worktree-lock', $lock)->assertUnprocessable();
        $this->disk->put('projeto/Tarefa A/alteração.txt', 'mudança');
        $this->git('-C', '../Tarefa A', 'add', 'alteração.txt');
        self::assertSame('', $this->git('status', '--porcelain'));
        $this->gitPost('worktree-preview', ['target' => $target, 'version' => ''])->assertUnprocessable();
        $this->git('-C', '../Tarefa A', 'commit', '-m', 'Tarefa A');
        $tip = $this->git('rev-parse', 'tarefas/a');
        $preview = $this->gitPost('worktree-preview', ['target' => $target, 'version' => ''])
            ->assertOk()->assertJsonPath('files', 5)->assertJsonPath('head', $tip);
        $remove = ['review' => $preview['review'], 'confirmed' => true, 'target' => $target];
        $this->gitPost('worktree-remove', $remove)->assertUnprocessable();
        $this->disk->put('projeto/Tarefa A/.gitignore', 'oculto');
        $this->disk->put('projeto/Tarefa A/oculto', 'preservar');
        $this->gitPost('worktree-remove', $remove + ['typed' => $target])->assertUnprocessable();
        $this->disk->delete(['projeto/Tarefa A/.gitignore', 'projeto/Tarefa A/oculto']);
        $this->disk->makeDirectory('projeto/Tarefa A/reservada');
        $this->gitPost('worktree-remove', $remove + ['typed' => $target])->assertUnprocessable();
        $this->disk->assertExists('projeto/Tarefa A/reservada');
        $this->disk->deleteDirectory('projeto/Tarefa A/reservada');
        $this->gitPost('worktree-remove', $remove + ['typed' => $target])->assertOk();
        self::assertFalse(is_dir(dirname($this->directory).'/Tarefa A'));
        self::assertSame($tip, $this->git('rev-parse', 'tarefas/a'));
    }

    public function test_copia_existente_bloqueio_destino_negado_e_revisao_destacada(): void
    {
        $hash = $this->setupOrigin();
        $this->git('branch', 'antiga', $hash);
        $data = compact('hash') + ['kind' => 'existing', 'branch' => 'antiga', 'confirmed' => true];
        foreach (['../fora', 'origem', 'origem/.git/a', 'pasta/inexistente'] as $target) {
            $this->gitPost('worktree-create', $data + compact('target'))->assertUnprocessable();
        }
        $this->gitPost('worktree-create', $data + ['target' => 'segunda'])->assertOk();
        $this->gitPost('worktree-create', $data + ['target' => 'terceira'])->assertUnprocessable();
        $items = array_column($this->info()['items'], null, 'root');
        $this->gitPost('worktree-lock', ['target' => 'segunda', 'token' => $items['segunda']['token'], 'confirmed' => true])->assertOk();
        $this->gitPost('worktree-create', ['target' => 'terceira', 'hash' => $hash, 'kind' => 'detached', 'confirmed' => true])->assertOk();
        $items = array_column($this->info()['items'], null, 'root');
        self::assertNull($items['terceira']['branch']);
        self::assertTrue($items['segunda']['locked']);
        $this->gitPost('worktree-preview', ['target' => 'origem', 'version' => ''])->assertUnprocessable();
    }

    public function test_checkout_esparso_confere_impacto_e_preserva_pastas_ancestrais_e_demais_copias(): void
    {
        $this->setupOrigin();
        $this->git('mv', 'src/site', 'src/edição');
        $this->git('commit', '-m', 'Nome acentuado');
        $this->git('worktree', 'add', '-b', 'paralela', '../outra');
        $input = ['directories' => ['src/edição']];
        foreach ([null, ['../fora'], ['.git'], ['src/*'], ['sem-pasta'], ['arquivo.txt']] as $directories) {
            $this->gitPost('sparse-preview', compact('directories') + ['version' => ''])->assertUnprocessable();
        }
        $preview = $this->gitPost('sparse-preview', $input + ['version' => ''])->assertOk()->assertJsonPath('hidden', 1)->assertJsonPath('shown', 0);
        $confirm = ['review' => $preview['review'], 'confirmed' => true];
        $this->gitPost('sparse-apply', ['directories' => ['testes']] + $confirm)->assertUnprocessable();
        $this->gitPost('sparse-apply', $input + $confirm)->assertOk();
        $this->disk->assertMissing('projeto/origem/testes/teste.txt');
        $this->disk->assertExists(['projeto/origem/src/base.txt', 'projeto/origem/arquivo.txt', 'projeto/outra/testes/teste.txt']);
        $info = $this->info();
        self::assertTrue($info['sparse']);
        self::assertSame(['src/edição'], $info['directories']);
        self::assertFalse($this->gitPost('workspace-info', ['root' => 'outra', 'version' => ''])->assertOk()->json('sparse'));
        $preview = $this->gitPost('sparse-preview', ['directories' => [], 'version' => ''])->assertOk()->assertJsonPath('shown', 1);
        $this->gitPost('sparse-apply', ['directories' => [], 'confirmed' => true, 'review' => $preview['review']])->assertOk();
        $this->disk->assertExists('projeto/origem/testes/teste.txt');
        $this->disk->put('projeto/origem/local.txt', 'ocupar');
        $this->gitPost('sparse-preview', $input + ['version' => ''])->assertUnprocessable();
    }

    public function test_recusa_configuracao_externa_da_copia_e_omite_argumentos_do_diagnostico(): void
    {
        $this->setupOrigin();
        $this->git('remote', 'add', 'origin', 'https://usuario:nao-expor@example.test/demo.git');
        $report = $this->info();
        self::assertNotEmpty($report['commands']);
        self::assertStringNotContainsString('nao-expor', json_encode($report));
        $this->git('config', 'extensions.worktreeConfig', 'true');
        $this->disk->put('projeto/origem/.git/config.worktree', "[include]\npath = ../outro\n");
        $this->gitPost('workspace-info', ['version' => ''])->assertUnprocessable();
        $this->disk->put('projeto/origem/.git/config.worktree', "[core]\nworktree = ../../fora\n");
        $this->gitPost('workspace-info', ['version' => ''])->assertUnprocessable();
    }
}
