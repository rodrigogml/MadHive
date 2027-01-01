<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Finder\Finder;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

final class ProjectGitTest extends PilotTestCase
{
    private const API = '/api/projects/leitura/git/';

    private FilesystemAdapter $disk;

    private string $directory;

    protected function tearDown(): void
    {
        try {
            if (isset($this->disk)) {
                $root = realpath($this->disk->path(''));
                $parent = realpath(storage_path('framework/testing/disks'));
                if ($root && $parent && dirname($root) === $parent && str_starts_with(basename($root), 'project-git-'.getmypid().'-')) {
                    // Os objetos gravados pelo Git no Windows são somente leitura.
                    if (PHP_OS_FAMILY === 'Windows') {
                        foreach (Finder::create()->in($root)->files()->ignoreVCS(false)->ignoreDotFiles(false) as $file) {
                            if (! $file->isLink()) {
                                chmod($file->getPathname(), 0600);
                            }
                        }
                    }
                    File::deleteDirectory($root);
                    self::assertDirectoryDoesNotExist($root);
                }
            }
        } finally {
            parent::tearDown();
        }
    }

    private function project(string $folder = ''): void
    {
        $this->actingAs(User::create(['name' => 'Teste', 'email' => 'git@example.test', 'password' => Str::random()]));
        $this->disk = Storage::fake('project-git-'.getmypid().'-'.Str::random(6));
        $this->disk->makeDirectory('projeto/'.$folder);
        $this->directory = realpath($this->disk->path('projeto/'.$folder));
        $project = new Project;
        $project->id = 'leitura';
        $project->name = 'Produto';
        $project->assignDirectory(realpath($this->disk->path('projeto')));
        $project->save();
    }

    /** Cria apenas fixtures no volume de teste sem usar credenciais, assinatura ou hooks do desenvolvedor. */
    private function git(string ...$args): string
    {
        $process = new Process(['git', '-c', 'user.email=teste@example.test', '-c', 'user.name=Ana',
            '-c', 'core.autocrlf=false', '-c', 'core.hooksPath=/dev/null', '-c', 'commit.gpgSign=false', ...$args],
            $this->directory, [
                'GIT_CONFIG_NOSYSTEM' => '1', 'GIT_CONFIG_GLOBAL' => PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null',
                'GIT_DIR' => false, 'GIT_WORK_TREE' => false, 'GIT_INDEX_FILE' => false,
            ]);

        return trim($process->mustRun()->getOutput());
    }

    public function test_requer_sessao_e_impede_a_descoberta_do_repositorio_pai_e_acesso_fora_da_raiz(): void
    {
        $this->postJson(self::API.'status')->assertUnauthorized();
        $this->project();
        $this->post('/api/projects/leitura/git/status')->assertUnsupportedMediaType();
        $this->postJson(self::API.'status', [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->postJson(self::API.'checkout')->assertNotFound();
        $this->postJson('/api/projects/ausente/git/status')->assertNotFound();
        $this->postJson(self::API.'status')->assertUnprocessable()->assertDontSee('MadHive');
        $this->disk->put('projeto/.git', 'gitdir: ../../fora');
        $this->postJson(self::API.'status')->assertUnprocessable()->assertDontSee('../../fora');
        foreach (['../projeto', '/fora', 'projeto\\fora', '.git', 'a//b'] as $path) {
            $this->postJson(self::API.'status', ['root' => $path])->assertUnprocessable();
            $this->postJson(self::API.'compare', ['path' => $path, 'from' => 'empty', 'to' => 'disk'])->assertUnprocessable();
        }
    }

    public function test_status_preparo_parcial_e_comparacao_de_bytes_sem_alterar_o_indice_ou_o_disco(): void
    {
        $this->project();
        $this->git('init', '-b', 'main');
        $this->postJson(self::API.'status')->assertOk()->assertJsonPath('root', '')->assertJsonPath('branch', 'main')
            ->assertJsonPath('head', null)->assertJsonPath('remote', false)->assertJsonPath('ahead', null);
        $this->postJson(self::API.'history', ['root' => '', 'mode' => 'local', 'offset' => 0])->assertExactJson(['commits' => [], 'more' => false]);
        $file = ' ação de teste.md';
        $this->disk->put('projeto/'.$file, "100\n");
        $this->disk->put('projeto/antigo.txt', 'antigo');
        $this->disk->put('projeto/excluir.txt', 'excluir');
        $this->disk->put('projeto/.gitignore', "cache.log\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Primeira entrega');
        $hash = $this->git('rev-parse', 'HEAD');
        $this->disk->put('projeto/'.$file, "150\n");
        $this->git('add', '--', $file);
        $this->git('mv', 'antigo.txt', 'novo.txt');
        $this->disk->put('projeto/'.$file, "\xEF\xBB\xBF180\r\n");
        $this->disk->delete('projeto/excluir.txt');
        $this->disk->put('projeto/-chave.txt', '');
        $this->disk->put('projeto/cache.log', 'ignorado');
        $index = $this->disk->get('projeto/.git/index');
        $status = $this->postJson(self::API.'status', ['root' => '', 'ignored' => true])->assertOk()
            ->assertJsonPath('head', $hash)->assertJsonPath('operation', null)->assertJsonPath('truncated', false);
        $byPath = array_column($status['changes'], null, 'path');
        self::assertSame('M', $byPath[$file]['x']);
        self::assertSame('M', $byPath[$file]['y']);
        self::assertSame('R', $byPath['novo.txt']['x']);
        self::assertSame('antigo.txt', $byPath['novo.txt']['oldPath']);
        self::assertSame('D', $byPath['excluir.txt']['y']);
        self::assertSame('?', $byPath['-chave.txt']['x']);
        self::assertSame('!', $byPath['cache.log']['x']);
        $this->postJson(self::API.'compare', ['root' => '', 'path' => $file, 'from' => $hash, 'to' => 'index'])
            ->assertOk()->assertJsonPath('before.text', "100\n")->assertJsonPath('after.text', "150\n");
        $this->postJson(self::API.'compare', ['root' => '', 'path' => $file, 'from' => 'index', 'to' => 'disk'])
            ->assertOk()->assertJsonPath('before.text', "150\n")->assertJsonPath('after.text', "\xEF\xBB\xBF180\r\n");
        $this->postJson(self::API.'compare', ['path' => 'excluir.txt', 'from' => 'index', 'to' => 'disk'])
            ->assertOk()->assertJsonPath('before.text', 'excluir')->assertJsonPath('after.text', null);
        $this->postJson(self::API.'compare', ['path' => '-chave.txt', 'from' => 'empty', 'to' => 'disk'])
            ->assertOk()->assertJsonPath('before.text', null)->assertJsonPath('after.text', '');
        $this->postJson(self::API.'compare', ['path' => 'novo.txt', 'oldPath' => 'antigo.txt', 'from' => $hash, 'to' => 'index'])
            ->assertOk()->assertJsonPath('before.text', 'antigo')->assertJsonPath('after.text', 'antigo');
        $this->postJson(self::API.'changes', ['from' => $hash, 'to' => 'disk'])->assertOk()->assertJsonCount(3, 'files');
        self::assertSame($index, $this->disk->get('projeto/.git/index'));
        self::assertSame("\xEF\xBB\xBF180\r\n", $this->disk->get('projeto/'.$file));
        self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
    }

    public function test_historico_diferencia_commits_a_enviar_e_receber_de_mudancas_liquidas_e_arvore(): void
    {
        $this->project('produto');
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/produto/src/prazo.txt', '10');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $base = $this->git('rev-parse', 'HEAD');
        $this->git('tag', '-a', 'v1', '-m', 'Original');
        $this->git('switch', '-c', 'recebida');
        $this->disk->put('projeto/produto/src/prazo.txt', '40');
        $this->git('commit', '-am', 'Recebida');
        $incoming = $this->git('rev-parse', 'HEAD');
        $this->git('switch', 'main');
        $this->git('remote', 'add', 'origin', 'https://example.invalid/loja');
        $this->git('update-ref', 'refs/remotes/origin/main', $incoming);
        $this->git('branch', '--set-upstream-to', 'origin/main', 'main');
        $this->disk->put('projeto/produto/src/prazo.txt', '20');
        $this->git('commit', '-am', 'Aumenta');
        $this->disk->put('projeto/produto/src/prazo.txt', '10');
        $this->git('commit', '-am', 'Retorna');
        $head = $this->git('rev-parse', 'HEAD');

        $root = ['root' => 'produto'];
        $this->postJson(self::API.'status')->assertOk()->assertJsonPath('roots', ['produto'])
            ->assertJsonPath('root', 'produto')->assertJsonPath('head', $head)
            ->assertJsonPath('push', 'origin/main')->assertJsonPath('upstream', 'origin/main')
            ->assertJsonPath('ahead', 2)->assertJsonPath('behind', 1)->assertJsonPath('remote', true)
            ->assertJsonFragment(['name' => 'v1', 'type' => 'tag', 'hash' => $base]);
        $this->postJson(self::API.'history', $root + ['mode' => 'in'])->assertOk()
            ->assertJsonCount(1, 'commits')->assertJsonPath('commits.0.hash', $incoming);
        $this->postJson(self::API.'history', $root + ['mode' => 'out'])->assertOk()
            ->assertJsonCount(2, 'commits')->assertJsonPath('commits.1.parents', [$base]);
        $this->postJson(self::API.'history', $root + [
            'mode' => 'local', 'q' => 'aumenta', 'author' => 'ana', 'path' => 'src/prazo.txt',
        ])->assertOk()->assertJsonCount(1, 'commits')->assertJsonPath('commits.0.subject', 'Aumenta');
        $this->postJson(self::API.'history', $root + ['mode' => 'local', 'ref' => $incoming, 'offset' => 1])
            ->assertOk()->assertJsonPath('commits.0.hash', $base)->assertJsonPath('more', false);
        $this->postJson(self::API.'commit', $root + ['hash' => $base])->assertOk()
            ->assertJsonCount(1, 'files')->assertJsonPath('files.0.status', 'A');
        $this->postJson(self::API.'commit', $root + ['hash' => $incoming, 'parent' => $base])
            ->assertOk()->assertJsonPath('files.0.status', 'M');
        $this->postJson(self::API.'commit', $root + ['hash' => $incoming, 'parent' => $head])->assertUnprocessable();
        $this->postJson(self::API.'changes', $root + ['from' => $base, 'to' => $head])->assertOk()->assertJsonCount(0, 'files');
        $this->postJson(self::API.'changes', $root + ['from' => 'disk', 'to' => $incoming])
            ->assertOk()->assertJsonPath('files.0.path', 'src/prazo.txt');
        $this->postJson(self::API.'tree', $root + ['ref' => $base, 'path' => ''])->assertOk()
            ->assertJsonPath('entries.0.type', 'directory')->assertJsonPath('entries.0.name', 'src');
        $this->postJson(self::API.'tree', $root + ['ref' => $base, 'path' => 'src'])->assertOk()
            ->assertJsonPath('entries.0.path', 'src/prazo.txt')->assertJsonPath('entries.0.name', 'prazo.txt');
        $this->postJson(self::API.'compare', $root + ['from' => $incoming, 'to' => $head, 'path' => 'src/prazo.txt'])
            ->assertOk()->assertJsonPath('before.text', '40')->assertJsonPath('after.text', '10');
        $this->git('remote', 'add', 'fork', 'https://example.invalid/fork');
        $this->git('update-ref', 'refs/remotes/fork/main', $base);
        $this->git('config', 'push.default', 'current');
        $this->git('config', 'remote.pushDefault', 'fork');
        $this->postJson(self::API.'status', $root)->assertOk()->assertJsonPath('push', 'fork/main')
            ->assertJsonPath('upstream', 'origin/main')->assertJsonPath('ahead', 2)->assertJsonPath('behind', 1);
        $this->git('switch', '--detach', $base);
        $this->postJson(self::API.'status', $root)->assertOk()->assertJsonPath('branch', null)
            ->assertJsonPath('head', $base)->assertJsonPath('ahead', null)->assertJsonPath('behind', null);
    }

    public function test_arquivos_sensiveis_binarios_grandes_revisoes_orfas_e_configuracoes_externas(): void
    {
        $this->project();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/.env.local', 'NUNCA DEVOLVER');
        $this->disk->put('projeto/imagem.bin', "a\0b");
        $this->disk->put('projeto/grande.txt', '123456');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $hash = $this->git('rev-parse', 'HEAD');
        $orphan = $this->git('commit-tree', 'HEAD^{tree}', '-m', 'Inacessível');
        $versions = ['from' => $hash, 'to' => 'disk', 'root' => ''];
        $this->postJson(self::API.'compare', $versions + ['path' => '.env.local'])->assertOk()
            ->assertDontSee('NUNCA DEVOLVER')->assertJsonStructure(['before' => ['notice'], 'after' => ['notice']]);
        $this->postJson(self::API.'compare', $versions + ['path' => 'imagem.bin'])->assertOk()
            ->assertJsonPath('before.text', null)->assertJsonPath('after.size', 3);
        config(['madhive.preview.text' => 4]);
        $this->postJson(self::API.'compare', $versions + ['path' => 'grande.txt'])->assertOk()
            ->assertJsonPath('before.text', null)->assertJsonPath('before.size', 6)->assertJsonPath('after.size', 6);
        foreach ([$orphan, '--all', 'HEAD~1', 'origin', 'HEAD:grande.txt', null] as $revision) {
            $this->postJson(self::API.'commit', ['root' => '', 'hash' => $revision])->assertUnprocessable();
        }
        $this->git('config', 'filter.entrance.clean', 'echo negado');
        $this->postJson(self::API.'status')->assertUnprocessable()->assertDontSee('echo negado');
    }

    public function test_conflito_mostra_base_e_os_dois_lados_do_indice_sem_resolver_o_merge(): void
    {
        $this->project();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/valor.txt', "10\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $this->git('switch', '-c', 'proposta');
        $this->disk->put('projeto/valor.txt', "20\n");
        $this->git('commit', '-am', 'Proposta');
        $this->git('switch', 'main');
        $this->disk->put('projeto/valor.txt', "30\n");
        $this->git('commit', '-am', 'Local');
        try {
            $this->git('merge', '--no-edit', 'proposta');
            self::fail('A fixture precisa ter um conflito de conteúdo.');
        } catch (ProcessFailedException $error) {
            self::assertSame(1, $error->getProcess()->getExitCode());
        }
        $index = $this->disk->get('projeto/.git/index');
        $this->postJson(self::API.'status')->assertOk()->assertJsonPath('operation', 'Merge')
            ->assertJsonPath('changes.0.conflict', true)->assertJsonPath('changes.0.path', 'valor.txt');
        $this->postJson(self::API.'compare', ['path' => 'valor.txt', 'from' => 'base', 'to' => 'ours'])
            ->assertOk()->assertJsonPath('before.text', "10\n")->assertJsonPath('after.text', "30\n");
        $this->postJson(self::API.'compare', ['path' => 'valor.txt', 'from' => 'ours', 'to' => 'theirs'])
            ->assertOk()->assertJsonPath('before.text', "30\n")->assertJsonPath('after.text', "20\n");
        self::assertSame($index, $this->disk->get('projeto/.git/index'));
        $this->disk->assertExists('projeto/.git/MERGE_HEAD');
    }

    public function test_repositorio_bare_permite_consulta_de_historico_e_recusa_leitura_de_disco(): void
    {
        $this->project();
        $this->git('init', '--bare', '-b', 'main');
        $this->postJson(self::API.'status')->assertOk()->assertJsonPath('bare', true)
            ->assertJsonPath('branch', 'main')->assertJsonPath('changes', []);
        $this->postJson(self::API.'history')->assertOk()->assertJsonCount(0, 'commits');
        $this->postJson(self::API.'compare', ['path' => 'HEAD', 'from' => 'empty', 'to' => 'disk'])->assertUnprocessable();
    }
}
