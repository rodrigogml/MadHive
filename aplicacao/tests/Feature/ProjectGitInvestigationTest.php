<?php

declare(strict_types=1);

namespace Tests\Feature;

final class ProjectGitInvestigationTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    private const PATH = 'src/cálculo novo.php';

    private const ORIGINAL = 'src/ação.php';

    private const TEXT = "<?php\n// início\n// valor antigo\n// total\n";

    private const QUERY = self::API.'local/investigation-';

    private function renamed(): array
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/'.self::ORIGINAL, self::TEXT);
        $this->git('add', '.');
        $this->git('commit', '-m', 'Primeira entrega');
        $first = $this->git('rev-parse', 'HEAD');
        $this->git('tag', '-a', 'v1', '-m', 'Original');
        $this->git('mv', self::ORIGINAL, self::PATH);
        $this->git('commit', '-m', 'Renomeia arquivo');
        $move = $this->git('rev-parse', 'HEAD');
        $this->disk->put('projeto/'.self::PATH, str_replace('antigo', 'atual', self::TEXT));
        $this->git('commit', '--author=João <joao@example.test>', '-am', 'Ajusta cálculo');
        $last = $this->git('rev-parse', 'HEAD');

        return [$first, $move, $last];
    }

    public function test_rastreia_autoria_e_historico_da_selecao_ate_a_origem_sem_ler_o_rascunho(): void
    {
        [$first, $move, $last] = $this->renamed();
        $this->disk->put('projeto/'.self::PATH, "outra linha\n");
        $this->git('add', '.');
        $index = $this->disk->get('projeto/.git/index');
        $target = ['root' => '', 'path' => self::PATH, 'hash' => $last];
        $this->postJson(self::QUERY.'lines', $target + ['view' => 'blame', 'line' => 2, 'endLine' => 3])
            ->assertOk()->assertJsonPath('more', false)->assertJsonPath('total', 4)->assertJsonCount(2, 'lines')
            ->assertJsonPath('lines.0.hash', $first)->assertJsonPath('lines.0.text', '// início')
            ->assertJsonPath('lines.0.path', self::ORIGINAL)->assertJsonPath('lines.0.origin', 2)
            ->assertJsonPath('lines.1.author', 'João')->assertJsonPath('lines.1.hash', $last)
            ->assertJsonPath('lines.1.path', self::PATH)->assertJsonPath('lines.1.line', 3);
        $selection = $this->postJson(self::QUERY.'lines', $target + ['view' => 'selection', 'line' => 3])
            ->assertOk()->json('commits');
        self::assertSame([$last, $first], array_column($selection, 'hash'));
        $this->postJson(self::API.'commit', ['hash' => $last, 'parent' => $selection[0]['parents'][0]])
            ->assertOk()->assertJsonPath('files.0.path', self::PATH);
        $this->postJson(self::QUERY.'lines', $target + ['view' => 'selection', 'line' => 3, 'offset' => 1])
            ->assertOk()->assertJsonCount(1, 'commits')->assertJsonPath('commits.0.hash', $first);
        $file = $this->postJson(self::API.'history', ['path' => self::PATH, 'follow' => true])->assertOk();
        self::assertSame([$last, $move, $first], array_column($file['commits'], 'hash'));
        $this->postJson(self::API.'history', ['path' => 'src'])->assertOk()->assertJsonCount(3, 'commits');
        self::assertSame($index, $this->disk->get('projeto/.git/index'));
        self::assertSame("outra linha\n", $this->disk->get('projeto/'.self::PATH));
    }

    public function test_aplica_filtros_de_data_hash_e_texto_literal_e_preserva_a_pilha_fora_da_paginacao(): void
    {
        [, $move, $last] = $this->renamed();
        $this->disk->put('projeto/.temporario', 'conteúdo');
        $this->git('stash', 'push', '--include-untracked', '-m', 'Anotação');
        $stash = $this->git('rev-parse', 'refs/stash');
        $this->postJson(self::API.'history', ['stashes' => true])->assertOk()->assertJsonCount(3, 'commits')
            ->assertJsonPath('stashes.commits.0.hash', $stash)->assertJsonPath('stashes.commits.0.parents.0', $last);
        $this->postJson(self::API.'history', ['hash' => substr($move, 0, 12)])->assertOk()
            ->assertJsonCount(1, 'commits')->assertJsonPath('commits.0.hash', $move);
        $this->postJson(self::API.'history', ['pattern' => '*.PHP', 'changed' => 'valor atual',
            'since' => '2000-01-01', 'until' => '2099-12-31', 'q' => 'Ajusta', 'author' => 'João'])
            ->assertOk()->assertJsonCount(1, 'commits')->assertJsonPath('commits.0.hash', $last);
        $this->postJson(self::API.'history', ['changed' => 'valor.*'])->assertOk()->assertJsonCount(0, 'commits');
        $this->postJson(self::API.'history', ['until' => '1999-01-01'])->assertOk()->assertJsonCount(0, 'commits');
        foreach ([['hash' => 'HEAD'], ['hash' => $stash], ['hash' => '0000000000'], ['follow' => true],
            ['hash' => $last, 'ref' => $move], ['pattern' => '../*.php'], ['pattern' => ':(exclude)src/'],
            ['pattern' => '*.php', 'path' => 'src'], ['pattern' => '*.php', 'follow' => true],
            ['since' => '2020-01-02', 'until' => '2019-01-01'], ['since' => '2026-02-31'], ['changed' => "\0"]] as $invalid) {
            self::assertSame(422, $this->postJson(self::API.'history', $invalid)->status(), json_encode($invalid));
        }
    }

    public function test_reconhece_filhos_em_outras_branches_e_tags_anotadas_que_contem_a_revisao(): void
    {
        [$first, $move, $last] = $this->renamed();
        $this->git('switch', '-c', 'outra', $first);
        $this->git('commit', '--allow-empty', '-m', 'Outra branch');
        $other = $this->git('rev-parse', 'HEAD');
        $links = $this->postJson(self::QUERY.'links', ['root' => '', 'hash' => $first])
            ->assertOk()->assertJsonPath('truncated', false);
        self::assertEqualsCanonicalizing([$move, $other], $links['children']);
        self::assertEqualsCanonicalizing(['refs/heads/main', 'refs/heads/outra', 'refs/tags/v1'], $links['refs']);
        $this->postJson(self::QUERY.'links', ['root' => '', 'hash' => $last])
            ->assertOk()->assertJsonCount(0, 'children')->assertJsonCount(1, 'refs');
        $this->postJson(self::QUERY.'links', ['root' => '', 'hash' => 'HEAD~1'])->assertUnprocessable();
    }

    public function test_mede_volume_por_autor_periodo_e_caminho_sem_contar_renomeacao_como_reescrita(): void
    {
        $this->renamed();
        $this->disk->put('projeto/imagem.bin', "a\0b");
        $this->git('add', '.');
        $this->git('commit', '-m', 'Binário');
        $this->git('commit', '--allow-empty', '-m', 'Sem alteração de arquivo');
        $data = $this->postJson(self::QUERY.'activity', ['root' => ''])->assertOk()
            ->assertJsonPath('count', 5)->assertJsonPath('binary', 1)->assertJsonPath('truncated', false)
            ->assertJsonPath('added', 5)->assertJsonPath('removed', 1)->assertJsonPath('pathCount', 3)
            ->assertJsonPath('paths.0.path', self::PATH)->assertJsonPath('paths.0.touches', 2)
            ->assertJsonPath('authors.0.name', 'Ana')->assertJsonPath('authors.0.commits', 4)
            ->assertJsonPath('authors.1.name', 'João')->assertJsonPath('authors.1.removed', 1);
        self::assertSame(5, array_sum($data['days']));
        $this->postJson(self::QUERY.'activity', ['root' => '', 'pattern' => '*.php', 'author' => 'João'])->assertOk()
            ->assertJsonPath('count', 1)->assertJsonPath('added', 1)->assertJsonPath('removed', 1);
        $this->postJson(self::QUERY.'activity', ['root' => '', 'path' => self::PATH, 'follow' => true])->assertOk()
            ->assertJsonPath('count', 3)->assertJsonPath('added', 5)->assertJsonPath('removed', 1);
        $this->postJson(self::QUERY.'activity', ['root' => '', 'path' => '../pasta'])->assertUnprocessable();
    }

    public function test_pagina_autoria_e_recusa_linhas_inexistentes_binarios_e_caminhos_invalidos(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->postJson(self::QUERY.'activity', ['root' => ''])->assertOk()->assertJsonPath('count', 0);
        $this->disk->put('projeto/-largura.txt', str_repeat("\ttexto\n", 100).'fim');
        $this->disk->put('projeto/dados.bin', "a\0b");
        $this->disk->put('projeto/vazio.txt', '');
        $this->git('add', '.');
        $this->git('commit', '-m', 'Vários');
        $input = ['root' => '', 'view' => 'blame', 'hash' => $this->git('rev-parse', 'HEAD'), 'path' => '-largura.txt'];
        $this->postJson(self::QUERY.'lines', $input)->assertOk()->assertJsonPath('more', true)
            ->assertJsonPath('lines.0.text', "\ttexto")->assertJsonCount(100, 'lines');
        $this->postJson(self::QUERY.'lines', $input + ['offset' => 100])->assertOk()->assertJsonPath('more', false)
            ->assertJsonPath('lines.0.text', 'fim')->assertJsonPath('lines.0.line', 101);
        foreach ([['path' => 'dados.bin'], ['path' => 'vazio.txt'], ['path' => '../dados'], ['path' => 'nada'],
            ['path' => null], ['hash' => null], ['line' => 0], ['line' => 5, 'endLine' => 3], ['endLine' => 102],
            ['offset' => 101], ['line' => '1,2'], ['view' => 'outra']] as $invalid) {
            $this->postJson(self::QUERY.'lines', $invalid + $input)->assertUnprocessable();
        }
    }
}
