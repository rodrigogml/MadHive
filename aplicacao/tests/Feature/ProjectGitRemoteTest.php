<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Testing\TestResponse;

final class ProjectGitRemoteTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const ORIGIN = ['name' => 'origin'];

    private function remote(string $action, array $data = []): TestResponse
    {
        $root = $data['root'] ?? 'local';
        $version = $action === 'clone' ? '' : $this->postJson(self::API.'status', ['root' => $root])->assertOk()->json('version');

        return $this->postJson(self::API.'remote/'.$action, $data + compact('root', 'version'));
    }

    private function destination(): string
    {
        return $this->disk->path('projeto/central.git');
    }

    private function start(): string
    {
        $this->gitProject('local');
        $this->git('init', '-b', 'main');
        $this->git('init', '--bare', '-b', 'main', $this->destination());
        $this->disk->put('projeto/local/preço final.txt', "um\n");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $this->remote('save', self::ORIGIN + ['url' => 'central.git', 'confirmed' => true])->assertOk();

        return $this->git('rev-parse', 'HEAD');
    }

    private function publish(array $options = []): array
    {
        $input = $options + self::ORIGIN + ['kind' => 'branch', 'source' => 'main', 'target' => 'main'];
        $preview = $this->remote('push-preview', $input)->assertOk()->json();
        $send = $input + ['review' => $preview['review'], 'expected' => $preview['expected'], 'confirmed' => true];
        $this->remote('push', $send)->assertOk();

        return $preview;
    }

    public function test_publica_clona_busca_e_acompanha_outra_branch_sem_integrar_automaticamente(): void
    {
        $head = $this->start();
        $this->remote('list')->assertOk()->assertJsonPath('remotes.0.url', 'central.git')->assertDontSee($this->directory);
        $preview = $this->publish(['track' => true]);
        self::assertSame('', $preview['expected']);
        self::assertSame($head, $preview['commits'][0]['hash']);
        self::assertSame('preço final.txt', $preview['files'][0]['path']);
        self::assertSame('origin/main', $this->git('rev-parse', '--abbrev-ref', '@{upstream}'));
        $this->disk->makeDirectory('projeto/segunda');
        $clone = ['url' => 'central.git', 'root' => 'segunda', 'confirmed' => true];
        $this->remote('clone', $clone)->assertOk();
        $this->remote('clone', $clone)->assertUnprocessable();
        $copy = $this->disk->path('projeto/segunda');
        self::assertSame($head, $this->git('-C', $copy, 'rev-parse', 'HEAD'));
        $this->git('-C', $copy, 'switch', '-c', 'feat/a');
        $this->disk->put('projeto/segunda/preço final.txt', "dois\n");
        $this->git('-C', $copy, 'commit', '-am', 'Segundo');
        $this->git('-C', $copy, 'push', 'origin', 'feat/a');
        $this->remote('probe', self::ORIGIN)->assertOk()->assertJsonCount(2, 'branches');
        $this->remote('fetch', self::ORIGIN)->assertOk();
        $this->remote('list')->assertOk()->assertJsonPath('remotes.0.lastFetch', fn ($v) => is_string($v));
        $this->remote('track', self::ORIGIN + ['branch' => 'copia', 'target' => 'feat/a', 'create' => true])->assertOk();
        self::assertSame('origin/feat/a', $this->git('rev-parse', '--abbrev-ref', 'copia@{upstream}'));
        self::assertSame($head, $this->git('rev-parse', 'HEAD'));
        self::assertSame('um', trim($this->disk->get('projeto/local/preço final.txt')));
    }

    public function test_rejeicao_preserva_commit_e_mudanca_concorrente_invalida_previa_de_reescrita(): void
    {
        $head = $this->start();
        $this->publish();
        $this->git('--git-dir='.$this->destination(), 'config', 'receive.denyNonFastForwards', 'true');
        $this->git('commit', '--amend', '-m', 'Histórico corrigido');
        $new = $this->git('rev-parse', 'HEAD');
        $args = self::ORIGIN + ['kind' => 'branch', 'target' => 'main'];
        $review = $this->remote('push-preview', $args)->assertOk()->assertJsonPath('rewrite', true)->json('review');
        $data = $args + ['review' => $review, 'expected' => $head, 'confirmed' => true];
        $this->remote('push', $data)->assertUnprocessable();
        $data['confirmation'] = 'origin/main';
        $this->remote('push', $data)->assertUnprocessable();
        self::assertSame($new, $this->git('rev-parse', 'HEAD'));
        self::assertSame($head, $this->git('--git-dir='.$this->destination(), 'rev-parse', 'main'));
        $this->git('--git-dir='.$this->destination(), 'config', 'receive.denyNonFastForwards', 'false');
        $this->git('--git-dir='.$this->destination(), 'update-ref', '-d', 'refs/heads/main');
        $this->remote('push', $data)->assertUnprocessable();
        self::assertSame('', $this->git('--git-dir='.$this->destination(), 'branch', '--list'));
        $this->publish();
        self::assertSame($new, $this->git('--git-dir='.$this->destination(), 'rev-parse', 'main'));
    }

    public function test_tags_exclusao_de_branch_e_limpeza_de_obsoletas_exigem_previa(): void
    {
        $head = $this->start();
        $this->git('tag', 'v1');
        $this->publish(['kind' => 'tag', 'source' => 'v1', 'target' => 'v1']);
        $this->remote('probe', self::ORIGIN)->assertOk()->assertJsonPath('tags.0.name', 'v1');
        $this->publish(['kind' => 'tag', 'target' => 'v1', 'delete' => true, 'confirmation' => 'origin/v1']);
        $this->remote('probe', self::ORIGIN)->assertOk()->assertJsonCount(0, 'tags');
        $this->publish(['target' => 'revisao']);
        $this->publish(['target' => 'revisao', 'delete' => true, 'confirmation' => 'origin/revisao']);
        $this->git('update-ref', 'refs/remotes/origin/antiga', $head);
        $review = $this->remote('prune-preview', self::ORIGIN)->assertOk()->assertJsonPath('obsolete.0', 'origin/antiga')->json('review');
        $this->remote('prune', self::ORIGIN + ['confirmed' => true])->assertUnprocessable();
        $this->remote('prune', self::ORIGIN + ['review' => $review, 'confirmed' => true])->assertOk();
        self::assertSame('', $this->git('branch', '-r'));
        self::assertSame($head, $this->git('rev-parse', 'v1'));
    }

    public function test_preserva_segredos_restringe_destino_e_exige_confirmacao_de_remocao(): void
    {
        $this->start();
        $this->git('remote', 'add', 'privado', 'https://teste:segredo-apenas-teste@example.invalid/grupo/repositorio');
        $this->remote('list')->assertOk()->assertDontSee('segredo-apenas-teste')->assertJsonPath('remotes.1.url', null);
        $this->remote('probe', ['name' => 'privado'])->assertUnprocessable()->assertDontSee('segredo-apenas-teste');
        $this->remote('save', ['name' => 'externo', 'url' => '../fora', 'confirmed' => true])->assertUnprocessable();
        $this->remote('save', ['name' => 'principal', 'previous' => 'origin', 'url' => 'central.git',
            'pushUrl' => 'central.git', 'confirmed' => true])->assertOk();
        $this->remote('list')->assertOk()->assertJsonPath('remotes.0.pushUrl', 'central.git');
        $this->remote('remove', ['name' => 'principal'])->assertUnprocessable();
        $this->remote('remove', ['name' => 'principal', 'confirmation' => 'principal'])->assertOk();
        self::assertSame('privado', $this->git('remote'));
        self::assertDirectoryExists($this->destination());
    }
}
