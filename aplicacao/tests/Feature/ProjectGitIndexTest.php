<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitIndexTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    public function test_prepara_apenas_as_entradas_literais_e_retira_antes_do_primeiro_commit(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        foreach (['src/[ab].txt', 'src/a.txt', '-novo ç.txt'] as $file) {
            $this->disk->put('projeto/'.$file, $file);
        }
        $this->gitPost('stage', ['paths' => ['src/[ab].txt', '-novo ç.txt']])->assertOk();
        self::assertSame('src/[ab].txt', $this->git('show', ':src/[ab].txt'));
        self::assertSame('-novo ç.txt', $this->git('show', ':-novo ç.txt'));
        self::assertSame('', $this->git('ls-files', 'src/a.txt'));

        $this->gitPost('unstage', ['paths' => ['src/[ab].txt', '-novo ç.txt']])->assertOk();
        self::assertSame('', $this->git('ls-files'));
        self::assertSame('-novo ç.txt', $this->disk->get('projeto/-novo ç.txt'));
    }

    public function test_preparo_parcial_confere_as_duas_versoes_e_nunca_troca_o_arquivo_do_disco(): void
    {
        $this->gitProject('loja');
        $this->git('init', '-b', 'main');
        $filename = 'projeto/loja/src/valor.ts';
        $base = "\xEF\xBB\xBF100\r\nantes\n";
        $partial = "\xEF\xBB\xBF150\r\nantes\n";
        $current = "\xEF\xBB\xBF150\r\ndepois\n";
        $this->disk->put($filename, $base);
        $this->git('add', '.');
        $this->git('commit', '-m', 'Base');
        $this->disk->put($filename, $current);
        $data = ['source' => 'disk', 'path' => 'src/valor.ts', 'base' => $base, 'current' => $current, 'text' => $partial];

        $this->gitPost('index-text', ['current' => 'desatualizado'] + $data)->assertUnprocessable();
        self::assertSame(trim($base), $this->git('show', ':src/valor.ts'));
        $this->gitPost('index-text', $data)->assertOk();
        self::assertSame(trim($partial), $this->git('show', ':src/valor.ts'));
        self::assertSame($current, $this->disk->get($filename));

        $this->gitPost('index-text', ['source' => 'staged', 'current' => $partial, 'text' => $base] + $data)->assertOk();
        self::assertSame(trim($base), $this->git('show', ':src/valor.ts'));
        self::assertSame($current, $this->disk->get($filename));
        $this->gitPost('restore-text', $data)->assertUnprocessable();
        $this->gitPost('restore-text', ['confirmed' => true] + $data)->assertOk();
        self::assertSame($partial, $this->disk->get($filename));
        self::assertSame(trim($base), $this->git('show', ':src/valor.ts'));
    }

    public function test_diferencia_conteudo_vazio_de_arquivo_ausente(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/novo.txt', 'conteúdo');
        $data = ['path' => 'novo.txt', 'base' => null, 'current' => 'conteúdo', 'source' => 'disk', 'text' => ''];
        $this->gitPost('index-text', $data)->assertOk();
        self::assertSame('0', $this->git('cat-file', '-s', ':novo.txt'));
        $this->gitPost('index-text', ['current' => '', 'text' => null, 'source' => 'staged'] + $data)->assertOk();
        self::assertSame('', $this->git('ls-files'));
        self::assertSame('conteúdo', $this->disk->get('projeto/novo.txt'));
    }

    public function test_restaurar_distingue_indice_de_revisao_historica_e_preserva_preparo(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/nota.txt', 'inicial');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $this->disk->put('projeto/nota.txt', 'preparado');
        $this->git('add', 'nota.txt');
        $this->disk->put('projeto/nota.txt', 'no disco');
        $input = ['paths' => ['nota.txt'], 'confirmed' => true];
        $this->gitPost('restore', $input)->assertConflict();
        $input += $this->gitPost('disk-review', $input)->assertOk()->json();

        $this->gitPost('restore', ['confirmed' => false] + $input)->assertUnprocessable();
        self::assertSame('no disco', $this->disk->get('projeto/nota.txt'));
        $this->gitPost('restore', $input)->assertOk();
        self::assertSame('preparado', $this->disk->get('projeto/nota.txt'));
        $hash = $this->git('rev-parse', 'HEAD');
        $this->gitPost('restore', ['from' => $hash] + $input)->assertConflict();
        $input = $this->gitPost('disk-review', $input)->assertOk()->json() + $input;
        $this->gitPost('restore', ['from' => $hash] + $input)->assertOk();
        self::assertSame('inicial', $this->disk->get('projeto/nota.txt'));
        self::assertSame('preparado', $this->git('show', ':nota.txt'));

        $this->disk->put('projeto/extra.txt', 'novo');
        $disk = $this->gitPost('disk-review', ['paths' => ['extra.txt']])->assertOk()->json();
        $this->gitPost('restore', ['from' => $hash, 'paths' => ['extra.txt'], 'confirmed' => true] + $disk)->assertUnprocessable();
        self::assertSame('novo', $this->disk->get('projeto/extra.txt'));
    }

    public function test_renomeacao_sai_do_indice_em_um_passo_e_a_exclusao_pode_ser_preparada(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/antes.txt', 'primeiro');
        $this->disk->put('projeto/removido.txt', 'segundo');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $this->git('mv', 'antes.txt', 'depois.txt');
        $this->disk->delete('projeto/removido.txt');
        $this->gitPost('unstage', ['paths' => ['depois.txt']])->assertOk();
        self::assertSame('', $this->git('diff', '--cached', '--name-only'));
        self::assertSame('primeiro', $this->disk->get('projeto/depois.txt'));
        $this->gitPost('stage', ['paths' => ['removido.txt']])->assertOk();
        self::assertSame('removido.txt', $this->git('diff', '--cached', '--name-only'));
        $this->gitPost('unstage', ['paths' => ['removido.txt']])->assertOk();
        $this->gitPost('index-text', [
            'path' => 'removido.txt', 'source' => 'disk', 'base' => 'segundo', 'current' => null, 'text' => null,
        ])->assertOk();
        self::assertSame('removido.txt', $this->git('diff', '--cached', '--name-only'));
        $this->disk->put('projeto/removido.txt', 'recriado');
        $this->gitPost('unstage', ['paths' => ['removido.txt']])->assertOk();
        self::assertSame('segundo', $this->git('show', ':removido.txt'));
        self::assertSame('recriado', $this->disk->get('projeto/removido.txt'));
    }

    public function test_arquivo_no_lugar_de_pasta_nao_prepara_nem_restaura_outras_entradas(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/pasta/nota.txt', 'nota');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Inicial');
        $this->disk->deleteDirectory('projeto/pasta');
        $this->disk->put('projeto/pasta', 'arquivo');

        $this->gitPost('stage', ['paths' => ['pasta']])->assertUnprocessable();
        $this->gitPost('restore', ['paths' => ['pasta/nota.txt'], 'confirmed' => true])->assertUnprocessable();
        self::assertSame('', $this->git('diff', '--cached', '--name-only'));
        self::assertSame('arquivo', $this->disk->get('projeto/pasta'));
    }

    public function test_recusa_lote_com_arquivo_protegido_ou_diretorio_sem_preparo_parcial(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/notas/ok.txt', 'ok');
        $this->disk->put('projeto/.env', 'restrito');
        $version = $this->gitVersion();
        foreach (['.env', 'notas', '.git/config', '../fora', 'inexistente'] as $path) {
            $this->gitPost('stage', ['paths' => ['notas/ok.txt', $path], 'version' => $version])->assertUnprocessable();
            self::assertSame('', $this->git('ls-files'));
        }
        $this->gitPost('stage', ['paths' => [], 'version' => $version])->assertUnprocessable();
        $this->gitPost('index-text', [
            'path' => 'notas/ok.txt', 'base' => null, 'source' => 'disk', 'current' => 'ok',
            'text' => "incompleto\0", 'version' => $version,
        ])->assertUnprocessable();
        self::assertSame('', $this->git('ls-files'));
    }
}
