<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Git\Service\GitReader;
use App\Project\Git\Service\GitRepositories;
use App\Project\Git\Service\GitTransport;

final class ProjectGitTransportTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private Project $project;

    private GitTransport $transport;

    private function start(): GitReader
    {
        $this->gitProject('origem');
        $this->project = Project::findOrFail('leitura');
        $this->transport = app(GitTransport::class);
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/origem/texto.txt', "primeiro\n");
        $this->git('add', 'texto.txt');
        $this->git('commit', '-m', 'Inicial');

        return app(GitRepositories::class)->open($this->project->path, 'origem');
    }

    public function test_publica_clona_e_busca_localmente_sem_executar_hooks_nas_duas_pontas(): void
    {
        $source = $this->start();
        $hash = $this->git('rev-parse', 'HEAD');
        $this->git('init', '--bare', '-b', 'main', '../servidor ação.git');
        $remote = 'servidor ação.git';
        foreach (['origem/.git/hooks/pre-push', 'servidor ação.git/hooks/pre-receive', 'servidor ação.git/hooks/post-receive'] as $hook) {
            $this->disk->put('projeto/'.$hook, "#!/bin/sh\necho executado > marca.txt\nexit 1\n");
            chmod($this->disk->path('projeto/'.$hook), 0700);
        }
        $absolute = $this->transport->normalize($this->project, $remote);
        self::assertSame(str_replace('\\', '/', $this->project->path).'/'.$remote, $absolute);
        $this->transport->run($source, $this->project, $remote, ['push', '--porcelain', '--no-follow-tags', '--force-with-lease=refs/heads/main:', '--'], [$hash.':refs/heads/main']);
        self::assertSame($hash."\trefs/heads/main\n", $this->transport->run($source, $this->project, $absolute, ['ls-remote', '--refs', '--heads', '--tags', '--']));
        $this->disk->assertMissing('projeto/origem/marca.txt');
        $this->disk->assertMissing('projeto/servidor ação.git/marca.txt');

        $this->disk->makeDirectory('projeto/cópia');
        $folder = realpath($this->disk->path('projeto/cópia'));
        $copy = new GitReader($folder, $folder.DIRECTORY_SEPARATOR.'.git', false);
        $this->transport->run($copy, $this->project, $absolute, ['clone', '--template=', '--origin', 'origin', '--'], ['.']);
        self::assertSame("primeiro\n", $this->disk->get('projeto/cópia/texto.txt'));
        $this->disk->put('projeto/origem/texto.txt', "segundo\n");
        $this->git('commit', '-am', 'Segundo');
        $second = $this->git('rev-parse', 'HEAD');
        $this->transport->run($source, $this->project, $remote, ['push', '--porcelain', '--force-with-lease=refs/heads/main:'.$hash], [$second.':refs/heads/main']);
        $copy = app(GitRepositories::class)->open($this->project->path, 'cópia');
        $this->transport->run($copy, $this->project, $absolute,
            ['fetch', '--atomic', '--no-tags', '--no-write-fetch-head', '--no-recurse-submodules', '--'], ['+refs/heads/*:refs/remotes/origin/*']);
        self::assertSame($second, trim($copy->read(['rev-parse', 'refs/remotes/origin/main'])));
        self::assertSame("primeiro\n", $this->disk->get('projeto/cópia/texto.txt'));
        try {
            $this->transport->run($copy, $this->project, $remote, ['push', '--porcelain', '--force-with-lease=refs/heads/main:'.$hash], [$hash.':refs/heads/main']);
            self::fail('A ponta concorrente deveria bloquear o envio.');
        } catch (GitReadException $failure) {
            self::assertStringContainsString('destino mudou', $failure->getMessage());
            self::assertStringNotContainsString($absolute, $failure->getMessage());
        }
        $this->git('-C', '../'.$remote, 'config', 'receive.denyDeletes', 'true');
        try {
            $this->transport->run($source, $this->project, $remote, ['push', '--porcelain', '--force-with-lease=refs/heads/main:'.$second], [':refs/heads/main']);
            self::fail('O transporte deveria respeitar a restrição de exclusão imposta pelo servidor.');
        } catch (GitReadException $failure) {
            self::assertStringContainsString('recusou', $failure->getMessage());
        }
        self::assertSame($second."\trefs/heads/main\n", $this->transport->run($source, $this->project, $remote, ['ls-remote', '--heads']));
    }

    public function test_normaliza_apenas_destinos_autorizados_sem_expor_credenciais(): void
    {
        $this->start();
        config(['madhive.git.hosts' => ['git.example.test', 'intra.test:2222']]);
        $allowed = [
            'HTTPS://GIT.example.test:443/equipe/repositorio.git/' => 'https://git.example.test/equipe/repositorio.git',
            'git@git.example.test:grupo/subgrupo/desenho.git' => 'git@git.example.test:grupo/subgrupo/desenho.git',
            'ssh://git.example.test:22/grupo/projeto.git' => 'ssh://git@git.example.test/grupo/projeto.git',
            'ssh://teste@intra.test:2222/meu%20projeto' => 'ssh://teste@intra.test:2222/meu%20projeto',
        ];
        foreach ($allowed as $original => $canonical) {
            self::assertSame($canonical, $this->transport->normalize($this->project, $original));
        }
        foreach (['', 'https://usuario:segredo@git.example.test/x', 'https://segredo@git.example.test/x',
            'https://git.example.test/repo?token=segredo', 'https://git.example.test:444/equipe/repo', 'http://git.example.test/repositorio',
            'ssh://outro.test/grupo/projeto', 'git@intra.test:x', 'https://git.example.test/x/%2e%2e/y',
            'https://git.example.test//repositorio', 'git@git.example.test:-p2222', 'https://git.example.test/in%0dvalid',
            'ext::segredo', 'file:///tmp/teste', '..', '../vizinho', '//rede/pasta', '\\\\host\\pasta', '.git', 'origem/.git',
            $this->project->path.'-outra', 'https://git.example.test.evil.test/x', 'origem/../origem', "origem\n"] as $invalid) {
            try {
                $this->transport->normalize($this->project, $invalid);
                self::fail('Este endereço não deveria ser aceito.');
            } catch (GitReadException $failure) {
                self::assertStringNotContainsString('segredo', $failure->getMessage());
            }
        }
    }

    public function test_transporte_rejeita_configuracoes_externas_mas_preserva_a_leitura_local(): void
    {
        $this->start();
        $this->git('init', '--bare', '../central.git');
        foreach (['url.exemplo.insteadof', 'http.proxy', 'credential.helper', 'core.sshCommand', 'remote.origin.uploadpack'] as $key) {
            $this->git('config', $key, 'privado');
            $git = app(GitRepositories::class)->open($this->project->path, 'origem');
            self::assertSame('main', trim($git->read(['branch', '--show-current'])));
            try {
                $this->transport->run($git, $this->project, 'central.git', ['ls-remote']);
                self::fail('A configuração externa deveria impedir o acesso.');
            } catch (GitReadException $failure) {
                self::assertStringNotContainsString('privado', $failure->getMessage());
                self::assertStringContainsString('personaliza', $failure->getMessage());
            }
            $this->git('config', '--unset', $key);
        }
    }

    public function test_recusa_perfil_de_outro_usuario_e_credencial_invalida_antes_de_conectar(): void
    {
        $source = $this->start();
        // O projeto semeado na base em memória contém a árvore de testes. Os perfis ficam fora do projeto do teste.
        Project::query()->whereKey('madhive')->delete();
        $this->disk->makeDirectory('perfis');
        config(['madhive.git.hosts' => ['git.example.test'], 'madhive.git.profiles' => realpath($this->disk->path('perfis'))]);
        $this->disk->put('perfis/9999/git.example.test/id_ed25519', 'outra conta');
        $this->disk->put('perfis/'.auth()->id().'/git.example.test/https.json', '{"token":"segredo"}');
        foreach (['ssh://git@git.example.test/repositorio', 'https://git.example.test/repositorio'] as $url) {
            try {
                $this->transport->run($source, $this->project, $url, ['ls-remote', '--get-url']);
                self::fail('O perfil deve ser recusado antes da conexão.');
            } catch (GitReadException $failure) {
                self::assertStringNotContainsString('segredo', $failure->getMessage());
                self::assertStringContainsStringIgnoringCase('perfil', $failure->getMessage());
            }
        }
    }

    /** O modo --get-url expande o endereço do Git sem abrir uma conexão de rede. */
    public function test_perfil_https_e_ssh_da_conta_nao_vaza_para_url_ou_configuracao_do_projeto(): void
    {
        $source = $this->start();
        $folder = 'perfis/'.auth()->id().'/git.example.test';
        $this->disk->put($folder.'/https.json', '{"username":"conta","token":"token-de-teste"}');
        $this->disk->put($folder.'/id_ed25519', 'chave simulada');
        $this->disk->put($folder.'/known_hosts', 'host simulado');
        chmod($this->disk->path($folder.'/https.json'), 0600);
        chmod($this->disk->path($folder.'/id_ed25519'), 0600);
        config(['madhive.git.hosts' => ['git.example.test'], 'madhive.git.profiles' => realpath($this->disk->path('perfis'))]);
        $url = 'https://git.example.test/repositorio';
        try {
            $this->transport->run($source, $this->project, $url, ['ls-remote', '--get-url']);
            self::fail('Não é possível usar um perfil acessível pelo projeto semeado.');
        } catch (GitReadException $failure) {
            self::assertStringContainsString('fora das pastas', $failure->getMessage());
        }
        Project::query()->whereKey('madhive')->delete();
        $config = $this->disk->get('projeto/origem/.git/config');
        foreach ([$url, 'git@git.example.test:equipe/repositorio.git'] as $destination) {
            $resolved = trim($this->transport->run($source, $this->project, $destination, ['ls-remote', '--get-url']));
            self::assertSame($destination, $resolved);
        }
        self::assertSame($config, $this->disk->get('projeto/origem/.git/config'));
    }

    public function test_perda_do_destino_local_nao_revela_caminhos_nem_muda_o_commit(): void
    {
        $source = $this->start();
        $head = $this->git('rev-parse', 'HEAD');
        $missing = str_replace('\\', '/', $this->project->path).'/pasta-indisponivel';
        try {
            $source->transfer(['ls-remote', '--', $missing], 'file', []);
            self::fail('O destino não existe.');
        } catch (GitReadException $failure) {
            self::assertStringNotContainsString('pasta-indisponivel', $failure->getMessage());
            self::assertStringContainsString('conexão', $failure->getMessage());
        }
        self::assertSame($head, $this->git('rev-parse', 'HEAD'));
    }
}
