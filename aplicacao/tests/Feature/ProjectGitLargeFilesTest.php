<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Project\Entity\Project;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Symfony\Component\Process\Process;

final class ProjectGitLargeFilesTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const NAME = 'ilustração laranja.bin';

    private const FILE = 'projeto/'.self::NAME;

    private const CONTENT = "Objeto de teste\0\n";

    private const TARGET = 'https://origem.test/loja.git/info/lfs';

    private function start(bool $pointer = true): void
    {
        Http::preventStrayRequests();
        $this->gitProject();
        Project::query()->whereKey('madhive')->delete();
        config(['madhive.git.hosts' => ['origem.test', 'arquivos.test'], 'madhive.git.profiles' => null,
            'madhive.git.svn_mirrors' => null, 'madhive.git.lfs_bytes' => 2048]);
        $this->git('init', '-b', 'main');
        $this->git('remote', 'add', 'origin', 'https://origem.test/loja');
        $this->disk->put('projeto/.gitattributes', "*.bin filter=lfs diff=lfs merge=lfs -text\n");
        $this->git('add', '.gitattributes');
        if ($pointer) {
            $this->disk->put(self::FILE, $this->pointer());
            $this->git('add', self::NAME);
        }
        $this->git('commit', '-m', 'Base');
    }

    private function pointer(): string
    {
        return "version https://git-lfs.github.com/spec/v1\noid sha256:".hash('sha256', self::CONTENT)."\nsize ".strlen(self::CONTENT)."\n";
    }

    private function inspect(): TestResponse
    {
        return $this->gitPost('large-inspect', ['version' => '', 'path' => self::NAME])->assertOk();
    }

    private function remote(string $action, array $data): TestResponse
    {
        return $this->postJson(self::API.'remote/'.$action, $data + [
            'target' => self::TARGET, 'path' => self::NAME, 'confirmed' => true,
            'root' => '', 'version' => $this->gitVersion(),
        ]);
    }

    public function test_lista_ponteiros_e_arquivos_grandes_sem_dependencias_de_rede_e_limita_a_inspecao(): void
    {
        $this->start();
        config(['madhive.preview.text' => 512]);
        $this->disk->put('projeto/som.wav', str_repeat('x', 2500));
        $this->disk->put('projeto/.env', str_repeat('x', 2500));
        $this->git('remote', 'add', 'oculto', 'https://usuario:segredo@origem.test/loja');
        $this->gitPost('large-list', ['version' => ''])->assertOk()->assertJsonCount(2, 'items')
            ->assertJsonPath('items.0.pointer.oid', hash('sha256', self::CONTENT))
            ->assertJsonPath('items.1.bytes', 2500)->assertJsonCount(1, 'targets')
            ->assertJsonPath('targets.0.url', self::TARGET)->assertJsonPath('svn.enabled', false)->assertDontSee('segredo');
        $this->gitPost('large-list', ['version' => '', 'query' => 'som'])->assertJsonCount(1, 'items');
        $this->gitPost('large-inspect', ['version' => '', 'path' => 'som.wav'])->assertJsonPath('oid', null);
        foreach (['.env', '../x', '.git/config', 'inexistente', '', null] as $path) {
            $this->gitPost('large-inspect', ['version' => '', 'path' => $path])->assertUnprocessable();
        }
        $this->inspect()->assertJsonPath('available', false)->assertJsonPath('canCheckout', false);
        $this->gitPost('large-svn', ['version' => '', 'revision' => 5])->assertUnprocessable();
        $this->remote('svn-fetch', [])->assertUnprocessable();
        Http::assertNothingSent();
    }

    public function test_prepara_so_o_ponteiro_com_filtros_desativados_revalida_e_alterna_as_copias(): void
    {
        $this->start(false);
        $this->git('config', 'filter.lfs.clean', 'git-lfs clean -- %f');
        $this->git('config', 'filter.lfs.smudge', 'git-lfs smudge -- %f');
        $this->git('config', 'filter.lfs.required', 'true');
        $this->git('config', 'filter.lfs.process', 'git-lfs filter-process');
        $this->disk->put(self::FILE, self::CONTENT);
        $this->disk->put('projeto/outro.txt', 'dados');
        $this->gitPost('stage', ['paths' => ['outro.txt', self::NAME]])->assertUnprocessable();
        self::assertSame('', $this->git('diff', '--name-only', '--cached'));
        $review = $this->inspect()->assertJsonPath('canStage', true)->json('review');
        $data = ['review' => $review, 'path' => self::NAME, 'confirmed' => true];
        $this->gitPost('large-stage', ['confirmed' => false] + $data)->assertUnprocessable();
        $this->disk->put(self::FILE, 'versão concorrente');
        $this->gitPost('large-stage', $data)->assertUnprocessable();
        $this->disk->put(self::FILE, self::CONTENT);
        $this->gitPost('large-stage', $data)->assertOk();
        self::assertSame(trim($this->pointer()), $this->git('show', ':'.self::NAME));
        self::assertSame(self::CONTENT, $this->disk->get(self::FILE));
        $review = $this->inspect()->assertJsonPath('available', true)->assertJsonPath('canCollapse', true)->json('review');
        $this->gitPost('large-stage', ['review' => $review] + $data)->assertUnprocessable();
        self::assertSame(self::CONTENT, $this->disk->get(self::FILE));
        $this->gitPost('large-collapse', ['review' => $review] + $data)->assertOk();
        self::assertSame($this->pointer(), $this->disk->get(self::FILE));
        $review = $this->inspect()->assertJsonPath('canCheckout', true)->json('review');
        $this->gitPost('large-checkout', ['review' => $review] + $data)->assertOk();
        self::assertSame(self::CONTENT, $this->disk->get(self::FILE));
        $this->git('config', 'filter.lfs.clean', 'inexistente');
        $this->inspect()->assertJsonPath('available', true);
        $this->git('config', 'filter.LFS.clean', 'inexistente');
        $this->gitPost('large-list', ['version' => ''])->assertUnprocessable();
    }

    public function test_preserva_ponteiro_irregular_arquivo_ignorado_e_objeto_corrompido(): void
    {
        $this->start();
        $oid = hash('sha256', self::CONTENT);
        $object = 'projeto/.git/lfs/objects/'.substr($oid, 0, 2).'/'.substr($oid, 2, 2).'/'.$oid;
        $this->disk->put('projeto/.gitignore', "ignorado.bin\n");
        $this->disk->put('projeto/ignorado.bin', self::CONTENT);
        $this->gitPost('large-inspect', ['version' => '', 'path' => 'ignorado.bin'])->assertUnprocessable();
        $this->disk->put(self::FILE, $this->pointer()."extra\n");
        $this->inspect()->assertJsonPath('irregular', true)->assertJsonPath('canStage', false);
        $this->disk->put(self::FILE, self::CONTENT);
        $this->disk->put($object, str_repeat('x', strlen(self::CONTENT)));
        $review = $this->inspect()->assertJsonPath('available', false)->assertJsonPath('corrupt', true)
            ->assertJsonPath('canStage', false)->assertJsonPath('canCollapse', false)->json('review');
        $this->remote('lfs-fetch', compact('review'))->assertUnprocessable();
        $this->gitPost('large-stage', ['review' => $review, 'path' => self::NAME, 'confirmed' => true])->assertUnprocessable();
        self::assertSame(self::CONTENT, $this->disk->get(self::FILE));
        self::assertSame(str_repeat('x', strlen(self::CONTENT)), $this->disk->get($object));
        Http::assertNothingSent();
    }

    public function test_recebe_por_https_sem_levar_credenciais_ao_armazenamento_e_envia_com_verificacao(): void
    {
        $this->start();
        $profile = 'perfis/'.auth()->id().'/origem.test/https.json';
        $this->disk->put($profile, json_encode(['username' => 'ana', 'token' => 'privado']));
        chmod($this->disk->path($profile), 0600);
        config(['madhive.git.profiles' => realpath($this->disk->path('perfis'))]);
        $info = ['oid' => hash('sha256', self::CONTENT), 'size' => strlen(self::CONTENT)];
        $storage = 'https://arquivos.test/objeto?token=temporario';
        Http::fake([
            self::TARGET.'/objects/batch' => Http::sequence()
                ->push(['objects' => [$info + ['actions' => ['download' => ['href' => $storage]]]]])
                ->push(['objects' => [$info + ['actions' => ['upload' => ['href' => $storage], 'verify' => ['href' => self::TARGET.'/verificar']]]]]),
            self::TARGET.'/verificar' => Http::response('', 200),
            'https://arquivos.test/*' => function (Request $request) {
                if ($request->method() === 'PUT') {
                    self::assertSame(self::CONTENT, $request->body());
                }

                return Http::response(self::CONTENT, 200);
            },
        ]);
        $review = $this->inspect()->json('review');
        $this->remote('lfs-fetch', compact('review'))->assertOk()->assertDontSee('privado')->assertDontSee('temporario');
        self::assertSame($this->pointer(), $this->disk->get(self::FILE));
        $review = $this->inspect()->assertJsonPath('available', true)->json('review');
        $this->remote('lfs-push', compact('review'))->assertOk();
        Http::assertSentCount(5);
        Http::assertSent(fn (Request $request) => $request->url() === self::TARGET.'/verificar' && $request->hasHeader('Authorization'));
        Http::assertSent(fn (Request $request) => $request->method() === 'PUT' && $request->url() === $storage);
        Http::assertNotSent(fn (Request $request) => $request->url() === $storage && $request->hasHeader('Authorization'));
    }

    public function test_recusa_objeto_ausente_destino_alheio_redirecionamento_e_resposta_adulterada(): void
    {
        $this->start();
        $object = ['oid' => hash('sha256', self::CONTENT), 'size' => strlen(self::CONTENT)];
        $review = $this->inspect()->json('review');
        $download = static fn (string $url) => ['objects' => [$object + ['actions' => ['download' => ['href' => $url]]]]];
        Http::fake([
            self::TARGET.'/objects/batch' => Http::sequence()
                ->push(['objects' => [$object + ['error' => ['code' => 404, 'message' => 'segredo']]]])
                ->push($download('https://desconhecido.test/segredo'))
                ->push($download('https://arquivos.test/segredo'))
                ->push($download('https://arquivos.test/segredo')),
            'https://arquivos.test/*' => Http::sequence()
                ->push('', 302, ['Location' => 'https://desconhecido.test'])
                ->push(str_repeat('a', $object['size'])),
        ]);
        $this->remote('lfs-fetch', ['target' => 'https://desconhecido.test', 'review' => $review])->assertUnprocessable();
        $this->remote('lfs-push', compact('review'))->assertUnprocessable();
        for ($i = 0; $i < 4; $i++) {
            $this->remote('lfs-fetch', compact('review'))->assertUnprocessable()->assertDontSee('segredo');
        }
        $this->inspect()->assertJsonPath('available', false);
        Http::assertSentCount(6);
        self::assertSame($this->pointer(), $this->disk->get(self::FILE));
    }

    public function test_consulta_e_libera_apenas_a_trava_revalidada_sem_forcar_a_de_outro_usuario(): void
    {
        $this->start();
        $review = $this->inspect()->json('review');
        $lock = ['id' => '42', 'owner' => ['name' => 'Ana'], 'path' => self::NAME];
        Http::fake([self::TARGET.'/locks*' => Http::sequence()
            ->push(['lock' => $lock], 201)
            ->push(['locks' => [$lock]])
            ->push(['locks' => []])
            ->push(['locks' => [$lock]])
            ->push(['lock' => $lock])]);
        $this->remote('lfs-lock', compact('review'))->assertOk();
        $this->remote('lfs-locks', compact('review'))->assertOk()->assertJsonPath('locks.0.owner', 'Ana');
        $this->remote('lfs-unlock', compact('review') + ['id' => '42'])->assertUnprocessable();
        $this->remote('lfs-unlock', compact('review') + ['id' => '42'])->assertOk();
        Http::assertSentCount(5);
        Http::assertSent(fn ($request) => $request->url() === self::TARGET.'/locks/42/unlock' && json_decode($request->body(), true)['force'] === false);
    }

    public function test_importa_uma_referencia_do_espelho_svn_autorizado_sem_alterar_a_branch(): void
    {
        if ((new Process(['git', 'svn', '--version']))->run() !== 0) {
            self::markTestSkipped('Git SVN não está instalado.');
        }
        $this->start();
        $head = $this->git('rev-parse', 'HEAD');
        $this->git('init', '-b', 'main', '../espelho');
        $this->git('-C', '../espelho', 'commit', '--allow-empty', '-m', 'SVN');
        $tip = $this->git('-C', '../espelho', 'rev-parse', 'HEAD');
        $url = 'https://origem.test/svn/trunk';
        $this->git('-C', '../espelho', 'update-ref', 'refs/remotes/git-svn', $tip);
        $this->git('-C', '../espelho', 'config', 'svn-remote.svn.url', $url);
        $this->git('-C', '../espelho', 'config', 'svn-remote.svn.fetch', ':refs/remotes/git-svn');
        $file = 'espelhos.json';
        $this->disk->put($file, json_encode([auth()->id() => ['leitura' => ['' => realpath($this->disk->path('espelho'))]]]));
        config(['madhive.git.svn_mirrors' => realpath($this->disk->path($file))]);
        $this->gitPost('large-list', ['version' => ''])->assertOk()->assertJsonPath('svn.enabled', true)->assertDontSee($this->directory);
        $this->remote('svn-fetch', ['refresh' => false, 'url' => $url, 'tip' => ''])->assertUnprocessable();
        $this->remote('svn-fetch', ['refresh' => false, 'url' => $url, 'tip' => $tip])->assertOk();
        self::assertSame($tip, $this->git('rev-parse', 'refs/remotes/svn/trunk'));
        self::assertSame($head, $this->git('rev-parse', 'HEAD'));
        $this->git('update-ref', 'refs/remotes/svn/trunk', $head);
        $this->remote('svn-fetch', ['refresh' => false, 'url' => $url, 'tip' => $tip])->assertUnprocessable();
        self::assertSame($head, $this->git('rev-parse', 'refs/remotes/svn/trunk'));
        $this->git('remote', 'add', 'svn', 'https://origem.test/segundo');
        $this->remote('svn-fetch', ['refresh' => false, 'url' => $url, 'tip' => $tip])->assertUnprocessable();
        $this->disk->put($file, json_encode([auth()->id() => ['leitura' => ['' => $this->directory]]]));
        $this->gitPost('large-list', ['version' => ''])->assertJsonPath('svn.enabled', false);
    }
}
