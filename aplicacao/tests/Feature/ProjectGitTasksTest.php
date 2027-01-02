<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProjectGitTasksTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const FILE = 'src/cálculo final.txt';

    private const PATH = 'projeto/loja/'.self::FILE;

    private const BASE = "um\ndois\ntrês\nquatro\ncinco\nseis\nsete\noito\nnove\ndez\n";

    private function start(): void
    {
        $this->gitProject('loja');
        Storage::set('local', $this->disk);
        $this->git('init', '-b', 'main');
        $this->git('config', 'core.autocrlf', 'false');
        $this->disk->put(self::PATH, self::BASE);
        $this->disk->put('projeto/loja/outro.txt', "outro\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
    }

    private function taskQuery(string $action, array $input = []): array
    {
        return $this->postJson(self::API.'local/'.$action, ['root' => 'loja'] + $input)->assertOk()->json();
    }

    private function newTask(string $name): string
    {
        return $this->gitPost('task-create', ['name' => $name, 'revision' => $this->taskQuery('task-list')['revision']])->assertOk()->json('id');
    }

    public function test_separa_dois_trechos_do_mesmo_arquivo_e_faz_commits_independentes(): void
    {
        $this->start();
        $a = $this->newTask('Frete');
        $b = $this->newTask('Cupom');
        $disk = str_replace(['um', 'dez'], ['início', 'fim'], self::BASE);
        $this->disk->put(self::PATH, $disk);
        $board = $this->taskQuery('task-list');
        self::assertCount(2, $board['hunks']);
        self::assertSame('', $board['hunks'][0]['task']);
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $a, 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $b, 'ids' => [$board['hunks'][1]['id']]])->assertUnprocessable();
        $this->gitPost('task-assign', ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $b, 'ids' => [$board['hunks'][1]['id']]])->assertOk();
        $board = $this->taskQuery('task-list');
        self::assertSame([$a, $b], array_column($board['hunks'], 'task'));
        self::assertSame('', $this->git('diff', '--cached'));
        foreach ([$a, $b] as $id) {
            $task = ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $id];
            $preview = $this->taskQuery('task-preview', $task);
            self::assertSame([self::FILE], array_column($preview['files'], 'path'));
            self::assertSame(1, $preview['files'][0]['added']);
            self::assertSame('', $this->git('diff', '--cached'));
            $this->gitPost('task-prepare', $task + ['review' => $preview['review'], 'confirmed' => true])->assertOk();
            self::assertSame($disk, $this->disk->get(self::PATH));
            self::assertSame(trim($id === $a ? str_replace('um', 'início', self::BASE) : $disk), $this->git('show', ':'.self::FILE));
            $this->git('commit', '-m', $preview['task']);
            $next = $this->taskQuery('task-list');
            self::assertNull($next['restore']);
            if ($id === $a) {
                self::assertSame([$b], array_column($next['hunks'], 'task'));
            }
        }
        self::assertSame('', $this->git('status', '--short'));
    }

    public function test_reconstroi_indice_original_inclusive_arquivos_preparados_sem_mexer_no_disco(): void
    {
        $this->start();
        $id = $this->newTask('Correção');
        $this->disk->put('projeto/loja/outro.txt', "antes\n");
        $this->git('add', 'outro.txt');
        $this->disk->put('projeto/loja/novo.txt', 'sem quebra');
        $board = $this->taskQuery('task-list');
        $entry = array_column($board['hunks'], 'id', 'path')['novo.txt'];
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [$entry]])->assertOk();
        $task = ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $id];
        $before = $this->disk->get('projeto/loja/.git/index');
        $preview = $this->taskQuery('task-preview', $task);
        self::assertSame(['outro.txt'], $preview['previous']);
        $request = $task + ['review' => $preview['review'], 'confirmed' => true];
        $this->gitPost('task-prepare', ['confirmed' => false] + $request)->assertUnprocessable();
        $this->gitPost('task-prepare', $request)->assertOk();
        self::assertSame('novo.txt', $this->git('diff', '--cached', '--name-only'));
        self::assertSame('sem quebra', $this->git('show', ':novo.txt'));
        $point = $this->taskQuery('task-list')['restore'];
        self::assertSame(['outro.txt'], $point['previous']);
        $this->disk->put('projeto/loja/novo.txt', 'nova edição');
        $this->gitPost('task-restore', ['review' => $point['token']] + $request)->assertOk();
        self::assertSame($before, $this->disk->get('projeto/loja/.git/index'));
        self::assertSame('nova edição', $this->disk->get('projeto/loja/novo.txt'));
        $this->gitPost('task-restore', ['review' => $point['token']] + $request)->assertUnprocessable();
        $this->gitPost('task-prepare', $request)->assertUnprocessable();
    }

    public function test_mudanca_concorrente_bloqueia_montagem_e_desfazer_em_indice_alterado(): void
    {
        $this->start();
        $id = $this->newTask('Excluir item');
        $this->disk->delete(self::PATH);
        $board = $this->taskQuery('task-list');
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        $task = ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $id];
        $preview = $this->taskQuery('task-preview', $task);
        $this->disk->put('projeto/loja/outro.txt', 'altera');
        $this->gitPost('task-prepare', ['confirmed' => true, 'review' => $preview['review']] + $task)->assertUnprocessable();
        $preview = $this->taskQuery('task-preview', $task);
        $this->gitPost('task-prepare', ['confirmed' => true, 'review' => $preview['review']] + $task)->assertOk();
        self::assertSame(self::FILE, $this->git('-c', 'core.quotepath=false', 'diff', '--cached', '--name-only'));
        $point = $this->taskQuery('task-list')['restore'];
        $this->git('add', 'outro.txt');
        self::assertNull($this->taskQuery('task-list')['restore']);
        $this->gitPost('task-restore', ['confirmed' => true, 'review' => $point['token']] + $task)->assertUnprocessable();
        self::assertSame('altera', $this->git('show', ':outro.txt'));
    }

    public function test_tarefas_privadas_separam_conta_branch_e_arquivos_incompativeis(): void
    {
        $this->start();
        $id = $this->newTask('Fiscal');
        $board = $this->taskQuery('task-list');
        $this->gitPost('task-create', ['name' => null, 'revision' => $board['revision']])->assertUnprocessable();
        $this->gitPost('task-create', ['name' => 'Sem tarefa', 'revision' => $board['revision']])->assertUnprocessable();
        $this->gitPost('task-create', ['name' => 'Fiscal', 'revision' => $board['revision']])->assertUnprocessable();
        $this->git('checkout', '-b', 'topico');
        self::assertSame([], $this->taskQuery('task-list')['tasks']);
        $this->git('checkout', 'main');
        $this->disk->put('projeto/loja/novo.txt', "texto\n");
        $this->disk->put('projeto/loja/dados.bin', "a\0b");
        $this->disk->put('projeto/loja/grande.log', str_repeat('a', 2097153));
        $board = $this->taskQuery('task-list');
        self::assertEqualsCanonicalizing(['dados.bin', 'grande.log'], $board['blocked']);
        self::assertSame(['novo.txt'], array_column($board['hunks'], 'path'));
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [str_repeat('f', 64)]])->assertUnprocessable();
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        $this->gitPost('task-assign', ['revision' => $this->taskQuery('task-list')['revision'], 'task' => '', 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        self::assertSame('', $this->taskQuery('task-list')['hunks'][0]['task']);
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        $this->gitPost('task-delete', ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $id, 'confirmed' => true])->assertOk();
        self::assertSame('', $this->taskQuery('task-list')['hunks'][0]['task']);
        $this->newTask('Privado');
        $this->actingAs(User::create(['name' => 'Outro', 'email' => 'outro@example.test', 'password' => Str::random()]));
        self::assertSame([], $this->taskQuery('task-list')['tasks']);
    }

    public function test_nao_substitui_preparo_exclusivo_nem_ignora_lfs_ou_bloqueio_de_outro_programa(): void
    {
        $this->start();
        $id = $this->newTask('Correção');
        $this->disk->put(self::PATH, "edição\n");
        $board = $this->taskQuery('task-list');
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => [$board['hunks'][0]['id']]])->assertOk();
        $task = ['revision' => $this->taskQuery('task-list')['revision'], 'task' => $id];
        $this->disk->put('projeto/loja/outro.txt', "só no índice\n");
        $this->git('add', 'outro.txt');
        $this->disk->put('projeto/loja/outro.txt', "nova edição\n");
        $this->gitPost('task-preview', $task)->assertUnprocessable();
        self::assertSame('só no índice', $this->git('show', ':outro.txt'));
        $this->git('restore', '--staged', '--', 'outro.txt');
        $this->disk->put('projeto/loja/.gitattributes', "*.txt filter=lfs\n");
        $this->gitPost('task-preview', $task)->assertUnprocessable();
        $this->disk->delete('projeto/loja/.gitattributes');
        $preview = $this->taskQuery('task-preview', $task);
        $this->disk->put('projeto/loja/.git/index.lock', 'outro programa');
        $this->gitPost('task-prepare', $task + ['confirmed' => true, 'review' => $preview['review']])->assertUnprocessable();
        self::assertSame('outro programa', $this->disk->get('projeto/loja/.git/index.lock'));
        self::assertSame('', $this->git('diff', '--cached'));
    }

    public function test_impede_montagem_incompleta_quando_a_consulta_omite_trechos_da_tarefa(): void
    {
        $this->start();
        $id = $this->newTask('Dois arquivos');
        $this->disk->put('projeto/loja/aa.txt', 'primeiro');
        $this->disk->put('projeto/loja/zz.txt', 'último');
        $board = $this->taskQuery('task-list');
        $this->gitPost('task-assign', ['revision' => $board['revision'], 'task' => $id, 'ids' => array_column($board['hunks'], 'id')])->assertOk();
        for ($i = 0; $i < 49; $i++) {
            $this->disk->put("projeto/loja/teste-$i.txt", 'outra alteração');
        }
        $board = $this->taskQuery('task-list');
        self::assertTrue($board['truncated']);
        self::assertSame([$id], array_values(array_filter(array_column($board['hunks'], 'task'))));
        $this->gitPost('task-preview', ['revision' => $board['revision'], 'task' => $id])->assertUnprocessable();
        self::assertSame('', $this->git('diff', '--cached'));
    }

    private function linkChild(string $child, string $parent): void
    {
        $this->gitPost('stack-link', compact('child', 'parent') + ['revision' => $this->taskQuery('stack-list')['revision']])->assertOk();
    }

    private function updateChild(string $child): array
    {
        $input = ['child' => $child, 'revision' => $this->taskQuery('stack-list')['revision']];
        $preview = $this->taskQuery('stack-preview', $input);
        $this->gitPost('stack-update', $input + ['review' => $preview['review'], 'confirmed' => true, 'typed' => $child])->assertOk();

        return $preview;
    }

    public function test_rebase_em_arvore_preserva_dependencias_e_remove_vinculo_sem_excluir_branch(): void
    {
        $this->start();
        $this->git('checkout', '-b', 'filha');
        $this->disk->put('projeto/loja/tarefa.txt', 'filha');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Filha');
        $this->git('checkout', '-b', 'neta');
        $this->disk->put('projeto/loja/neta.txt', 'neta');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Neta');
        $this->git('update-ref', 'refs/remotes/origin/neta', 'HEAD');
        $this->linkChild('filha', 'main');
        $this->linkChild('neta', 'filha');
        $revision = $this->taskQuery('stack-list')['revision'];
        $this->gitPost('stack-link', ['child' => 'main', 'parent' => 'neta', 'revision' => $revision])->assertUnprocessable();
        $this->git('checkout', 'main');
        $this->disk->put('projeto/loja/base.txt', 'base avançou');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Main');
        $this->git('checkout', 'filha');
        $list = $this->taskQuery('stack-list');
        self::assertSame(1, $list['items'][0]['ahead']);
        self::assertSame(1, $list['items'][0]['behind']);
        $this->updateChild('filha');
        $this->git('checkout', 'neta');
        $preview = $this->updateChild('neta');
        self::assertTrue($preview['published']);
        self::assertSame(['Neta'], array_column($preview['commits'], 'subject'));
        self::assertSame("Neta\nFilha\nMain\nBase", $this->git('log', '--format=%s'));
        $revision = $this->taskQuery('stack-list')['revision'];
        $head = $this->git('rev-parse', 'neta');
        $this->gitPost('stack-detach', ['child' => 'neta', 'revision' => $revision, 'confirmed' => true])->assertOk();
        self::assertSame($head, $this->git('rev-parse', 'neta'));
        self::assertCount(1, $this->taskQuery('stack-list')['items']);
    }

    public function test_pilha_preserva_edicoes_e_retoma_o_conflito_no_commit_reaplicado(): void
    {
        $this->start();
        $this->git('checkout', '-b', 'filha');
        $this->disk->put(self::PATH, "filha\n");
        $this->git('commit', '-am', 'Filha');
        $this->linkChild('filha', 'main');
        $this->git('checkout', 'main');
        $this->disk->put(self::PATH, "principal\n");
        $this->git('commit', '-am', 'Main');
        $this->git('checkout', 'filha');
        $input = ['revision' => $this->taskQuery('stack-list')['revision'], 'child' => 'filha'];
        $this->disk->put(self::PATH, "pendente\n");
        $this->gitPost('stack-preview', $input)->assertUnprocessable();
        $this->git('restore', '--', self::FILE);
        $review = $this->taskQuery('stack-preview', $input)['review'];
        $this->gitPost('stack-update', $input + ['confirmed' => true, 'review' => $review, 'typed' => 'main'])->assertUnprocessable();
        $this->gitPost('stack-update', $input + ['confirmed' => true, 'review' => $review, 'typed' => 'filha'])->assertOk()
            ->assertJsonPath('conflicts', true)->assertJsonPath('operation', 'Rebase');
        $detail = $this->gitPost('conflict-detail', ['path' => self::FILE])->assertOk()->json();
        self::assertSame("filha\n", $detail['theirs']['text']);
        $this->gitPost('conflict-resolve', ['path' => self::FILE, 'choice' => 'theirs', 'confirmed' => true, 'review' => $detail['review']])->assertOk();
        $this->gitPost('operation-continue', ['confirmed' => true])->assertOk()->assertJsonPath('operation', null);
        self::assertSame('filha', $this->git('branch', '--show-current'));
        self::assertSame($this->git('rev-parse', 'main'), $this->git('rev-parse', 'HEAD^'));
    }
}
