<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

final class ProjectGitShelvesTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const FILE = 'cálculo final.txt';

    private const BASE = "um\ndois\ntrês\nquatro\ncinco\nseis\nsete\noito\nnove\ndez\n";

    private function start(): string
    {
        $this->gitProject('loja');
        Storage::set('local', $this->disk);
        $this->git('init', '-b', 'main');
        $this->git('config', 'core.autocrlf', 'false');
        $this->disk->put('projeto/loja/'.self::FILE, self::BASE);
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');

        return $this->git('rev-parse', 'HEAD');
    }

    private function shelfQuery(string $action, array $data = []): TestResponse
    {
        return $this->postJson(self::API.'local/'.$action, $data + ['root' => 'loja']);
    }

    public function test_lista_e_prateleira_parcial_preservam_preparo_e_disco_e_isolam_a_conta(): void
    {
        $this->start();
        $file = 'projeto/loja/'.self::FILE;
        $this->disk->put($file, str_replace('um', 'preparado', self::BASE));
        $this->git('add', '.');
        $this->disk->put($file, str_replace(['um', 'dez'], ['mudança privada', 'fim'], self::BASE));
        $version = $this->gitVersion();
        $paths = [self::FILE];
        $list = $this->gitPost('shelf-save', compact('paths', 'version') + ['name' => 'Principal', 'kind' => 'list'])
            ->assertOk()->json('id');
        $this->shelfQuery('patch-export', compact('paths') + ['source' => 'staged'])->assertOk()->assertJsonPath('files.0.added', 1);
        $patch = $this->shelfQuery('patch-export', compact('paths') + ['source' => 'disk'])->assertOk()
            ->assertJsonPath('files.0.added', 2)->json('patch');
        self::assertStringContainsString('-preparado', $patch);
        $first = substr($patch, 0, strrpos($patch, "\n@@ ") + 1);
        $shelf = $this->gitPost('shelf-save', ['version' => $version, 'name' => 'Trecho', 'kind' => 'patch', 'patch' => $first])
            ->assertOk()->json('id');
        $this->shelfQuery('shelf-list')->assertOk()->assertJsonCount(2, 'items')->assertJsonMissingPath('items.0.body');
        $this->shelfQuery('shelf-read', ['id' => $list])->assertOk()->assertJsonPath('paths', $paths);
        $this->shelfQuery('shelf-read', ['id' => $shelf])->assertOk()->assertJsonPath('body', $first);
        foreach ($this->disk->allFiles('git-shelves') as $entry) {
            self::assertStringNotContainsString('mudança privada', $this->disk->get($entry));
        }
        self::assertSame($version, $this->gitVersion());
        $this->gitPost('shelf-delete', ['id' => $list, 'version' => $version])->assertUnprocessable();
        $this->gitPost('shelf-delete', ['id' => $list, 'confirmed' => true, 'version' => $version])->assertOk();
        $this->shelfQuery('shelf-read', ['id' => $list])->assertUnprocessable();
        $selection = ['patch' => $first, 'reverse' => true];
        $review = $this->shelfQuery('patch-preview', $selection)->assertOk()->json();
        $this->gitPost('patch-apply', ['confirmed' => true] + $selection + $review)->assertOk();
        self::assertSame(str_replace(['um', 'dez'], ['preparado', 'fim'], self::BASE), $this->disk->get($file));
        self::assertSame(trim(str_replace('um', 'preparado', self::BASE)), $this->git('show', ':'.self::FILE));
        $this->actingAs(User::create(['name' => 'Outra', 'email' => 'outro@example.test', 'password' => Str::random()]));
        $this->shelfQuery('shelf-list')->assertOk()->assertJsonCount(0, 'items');
        $this->shelfQuery('shelf-read', ['id' => $shelf])->assertUnprocessable();
        $this->shelfQuery('shelf-read', ['id' => '../'.$shelf])->assertUnprocessable();
    }

    public function test_aplica_e_reverte_patch_com_novo_arquivo_sem_quebra_final_sem_preparar(): void
    {
        $this->start();
        $file = 'projeto/loja/'.self::FILE;
        $this->disk->put($file, 'novo texto');
        $this->disk->put('projeto/loja/novo.txt', 'novo sem quebra');
        $this->disk->put('projeto/loja/com quebra.txt', "novo com quebra\n");
        $paths = [self::FILE, 'novo.txt', 'com quebra.txt'];
        $patch = $this->shelfQuery('patch-export', compact('paths') + ['source' => 'total'])->assertOk()
            ->assertJsonCount(3, 'files')->assertJsonPath('files.0.change', 'modify')
            ->assertJsonPath('files.1.change', 'create')->json('patch');
        $reverse = true;
        $preview = $this->shelfQuery('patch-preview', compact('patch', 'reverse'))->assertOk()->json();
        $data = ['paths' => $preview['paths'], 'review' => $preview['review'], 'patch' => $patch, 'reverse' => true];
        $this->gitPost('patch-apply', $data)->assertUnprocessable();
        $this->gitPost('patch-apply', ['paths' => [self::FILE], 'confirmed' => true] + $data)->assertUnprocessable();
        $this->gitPost('patch-apply', ['confirmed' => true] + $data)->assertOk();
        $this->disk->assertMissing('projeto/loja/novo.txt');
        self::assertSame(self::BASE, $this->disk->get($file));
        $reverse = false;
        $preview = $this->shelfQuery('patch-preview', compact('patch', 'reverse'))->assertOk()->json();
        $this->gitPost('patch-apply', compact('patch', 'reverse') + ['confirmed' => true] + $preview)->assertOk();
        self::assertSame('novo texto', $this->disk->get($file));
        self::assertSame('novo sem quebra', $this->disk->get('projeto/loja/novo.txt'));
        self::assertSame("novo com quebra\n", $this->disk->get('projeto/loja/com quebra.txt'));
        self::assertSame('', $this->git('diff', '--cached'));
        $this->shelfQuery('patch-preview', compact('patch', 'reverse'))->assertUnprocessable();
    }

    public function test_conferencia_de_patch_vincula_bytes_direcao_e_destinos_autorizados(): void
    {
        $this->start();
        $patch = "--- a/f.txt\n+++ b/f.txt\n@@ -1,2 +1,2 @@\n-um\n+um novo\n dois\n";
        $this->disk->put('projeto/loja/f.txt', self::BASE);
        $data = ['patch' => $patch, 'reverse' => false];
        $preview = $this->shelfQuery('patch-preview', $data)->assertOk()->json();
        $this->disk->put('projeto/loja/f.txt', self::BASE."onze\n");
        $this->gitPost('patch-apply', $data + $preview + ['confirmed' => true])->assertUnprocessable();
        foreach (['../fora.txt', '.git/config', '.env', 'pasta/.git/index', '/absoluto', 'pasta\\saida.txt', 'interno/index'] as $path) {
            $this->disk->makeDirectory('projeto/loja/interno/.git');
            $this->shelfQuery('patch-preview', ['patch' => str_replace('f.txt', $path, $patch), 'reverse' => false])->assertUnprocessable();
        }
        foreach (["\0", "rename from original\n", "diff --git a/link b/link\nnew file mode 120000\n"] as $prefix) {
            $this->shelfQuery('patch-preview', ['patch' => $prefix.$patch, 'reverse' => false])->assertUnprocessable();
        }
        $this->shelfQuery('patch-preview', ['patch' => $patch.$patch, 'reverse' => false])->assertUnprocessable();
        $this->shelfQuery('patch-preview', ['patch' => null])->assertUnprocessable();
        $this->shelfQuery('patch-export', ['paths' => ['.git/config'], 'source' => 'disk'])->assertUnprocessable();
        self::assertSame(self::BASE."onze\n", $this->disk->get('projeto/loja/f.txt'));
    }

    public function test_recupera_copia_restauracao_e_instantaneo_sem_sobrescrever_mudancas_concorrentes(): void
    {
        $hash = $this->start();
        $file = 'projeto/loja/'.self::FILE;
        $this->disk->put($file, 'atual');
        $this->git('add', '.');
        $input = ['path' => self::FILE, 'hash' => $hash];
        $preview = $this->shelfQuery('version-preview', ['copy' => 'outra.txt'] + $input)
            ->assertOk()->assertJsonPath('exists', false)->assertJsonPath('after.text', self::BASE)->json();
        $copy = $input + ['copy' => 'outra.txt', 'confirmed' => true] + $preview;
        $this->gitPost('version-recover', $copy)->assertOk();
        $this->gitPost('version-recover', $copy)->assertUnprocessable();
        self::assertSame(self::BASE, $this->disk->get('projeto/loja/outra.txt'));
        self::assertSame('atual', $this->disk->get($file));
        $this->shelfQuery('version-preview', ['copy' => '../fora.txt'] + $input)->assertUnprocessable();
        $preview = $this->shelfQuery('version-preview', $input)->assertOk()->assertJsonPath('before.text', 'atual')->json();
        $this->disk->put($file, 'externo');
        $this->gitPost('version-recover', $input + $preview + ['confirmed' => true])->assertUnprocessable();
        self::assertSame('externo', $this->disk->get($file));
        $restore = $this->shelfQuery('version-preview', $input)->assertOk()->json();
        $this->gitPost('version-recover', $input + $restore + ['confirmed' => true])->assertOk();
        self::assertSame(self::BASE, $this->disk->get($file));
        $id = $this->shelfQuery('shelf-list')->assertOk()->assertJsonPath('items.0.kind', 'snapshot')->json('items.0.id');
        $input = ['id' => $id, 'path' => self::FILE];
        $review = $this->shelfQuery('version-preview', $input)->assertOk()->assertJsonPath('after.text', 'externo')->json();
        $this->gitPost('version-recover', $input + $review + ['confirmed' => true])->assertOk();
        self::assertSame('externo', $this->disk->get($file));
        self::assertSame('atual', $this->git('show', ':'.self::FILE));
    }

    public function test_instantaneo_binario_preserva_os_bytes_e_o_nome_protegido_e_recusado(): void
    {
        $this->start();
        $bytes = "\0\xFF\x91";
        $this->disk->put('projeto/loja/item.bin', $bytes);
        $id = $this->gitPost('shelf-save', ['name' => 'Antes', 'path' => 'item.bin', 'kind' => 'snapshot'])->assertOk()->json('id');
        $input = ['id' => $id, 'path' => 'item.bin', 'copy' => 'cópia.bin'];
        $this->shelfQuery('version-preview', ['copy' => '.env'] + $input)->assertUnprocessable();
        $preview = $this->shelfQuery('version-preview', $input)->assertOk()->assertJsonPath('after.text', null)->assertJsonPath('after.size', 3)->json();
        $this->gitPost('version-recover', $input + $preview + ['confirmed' => true])->assertOk();
        self::assertSame($bytes, $this->disk->get('projeto/loja/cópia.bin'));
    }

    public function test_abre_branch_na_base_do_stash_restaurando_preparo_e_conservando_a_entrada(): void
    {
        $hash = $this->start();
        $file = 'projeto/loja/'.self::FILE;
        $this->disk->put($file, 'preparado');
        $this->git('add', '.');
        $this->disk->put($file, 'disco');
        $this->git('stash', 'push', '-m', 'trabalho');
        $this->disk->put($file, 'atual');
        $this->git('commit', '-am', 'Depois');
        $entry = $this->shelfQuery('stash-list')->assertOk()->json('entries.0');
        $this->gitPost('stash-branch', ['name' => 'nova'] + $entry)->assertUnprocessable();
        $this->gitPost('stash-branch', ['name' => 'nova', 'confirmed' => true] + $entry)->assertOk()->assertJsonPath('conflicts', false);
        self::assertSame('nova', $this->git('branch', '--show-current'));
        self::assertSame($hash, $this->git('rev-parse', 'HEAD'));
        self::assertSame('disco', $this->disk->get($file));
        self::assertSame('preparado', $this->git('show', ':'.self::FILE));
        self::assertSame($entry['hash'], $this->git('rev-parse', 'stash@{0}'));
    }

    public function test_conflito_ao_reaplicar_encaminha_ao_editor_e_preserva_o_stash_apos_resolver(): void
    {
        $this->start();
        $file = 'projeto/loja/'.self::FILE;
        $this->disk->put($file, "trabalho\n");
        $this->git('stash', 'push', '-m', 'retomar');
        $this->disk->put($file, "estado atual\n");
        $this->git('commit', '-am', 'Outro trabalho');
        $entry = $this->shelfQuery('stash-list')->assertOk()->json('entries.0');
        $this->gitPost('stash-pop', ['restoreIndex' => false] + $entry)->assertOk()->assertJsonPath('conflicts', true);
        $path = self::FILE;
        $review = $this->shelfQuery('conflict-detail', compact('path'))->assertOk()
            ->assertJsonPath('ours.text', "estado atual\n")->assertJsonPath('theirs.text', "trabalho\n")->json('review');
        $this->gitPost('conflict-resolve', compact('path', 'review') + ['confirmed' => true, 'choice' => 'theirs'])
            ->assertOk()->assertJsonPath('conflicts', false);
        self::assertSame("trabalho\n", $this->disk->get($file));
        self::assertSame($entry['hash'], $this->git('rev-parse', 'stash@{0}'));
    }
}
