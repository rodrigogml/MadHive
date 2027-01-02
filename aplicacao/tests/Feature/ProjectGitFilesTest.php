<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;

final class ProjectGitFilesTest extends WorkspaceTestCase
{
    use UsesLocalGit;

    public function test_acoes_locais_exigem_sessao_origem_e_json_e_so_aceitam_operacoes_previstas(): void
    {
        $url = self::API.'local/init';
        $this->postJson($url)->assertUnauthorized();
        $this->gitProject();
        $this->post($url)->assertUnsupportedMediaType();
        $this->postJson($url, [], ['Origin' => 'https://externo.invalid'])->assertForbidden();
        $this->postJson(self::API.'local/push')->assertNotFound();
        $this->postJson(self::API.'local/stage', ['root' => ''])->assertUnprocessable();
        $this->disk->assertMissing('projeto/.git');
    }

    public function test_inicializa_apenas_uma_pasta_autorizada_e_nao_reinicializa(): void
    {
        $this->gitProject('prj');
        $this->gitPost('init', ['branch' => 'nao vale', 'confirmed' => true])->assertUnprocessable();
        $this->gitPost('init', ['branch' => 'inicial', 'confirmed' => true, 'root' => '..'])->assertUnprocessable();
        $this->gitPost('init', ['branch' => 'inicial', 'confirmed' => true])->assertOk();
        $this->gitPost('init', ['branch' => 'outra', 'confirmed' => true])->assertUnprocessable();
        self::assertSame('inicial', $this->git('branch', '--show-current'));
        $this->disk->assertMissing('projeto/.git');
    }

    public function test_exige_previa_das_regras_preserva_texto_e_separa_indice_de_disco(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/a.log', '1');
        $this->git('add', '--', 'a.log');
        $this->git('commit', '-m', 'Base');
        $rules = ['rules' => "*.log\n*.log"];
        $preview = $this->gitPost('ignore-preview', $rules)->assertOk()->json();
        self::assertSame("*.log\n", $preview['text']);
        $this->disk->assertMissing('projeto/.gitignore');
        $this->gitPost('ignore', $rules + ['original' => null, 'confirmed' => true])->assertOk();
        $this->gitPost('ignore', ['original' => null, 'rules' => '/dist/', 'confirmed' => true])->assertUnprocessable();
        self::assertSame("*.log\n", $this->disk->get('projeto/.gitignore'));
        $this->disk->put('projeto/.gitignore', "# Regras\r\n*.log");
        $this->gitPost('ignore', ['original' => "# Regras\r\n*.log", 'rules' => '/dist/', 'confirmed' => true])->assertOk();
        self::assertSame("# Regras\r\n*.log\r\n/dist/\r\n", $this->disk->get('projeto/.gitignore'));
        $original = "\u{FEFF}*.log\n";
        $this->disk->put('projeto/.gitignore', $original);
        $this->gitPost('ignore', ['original' => $original, 'rules' => '*.tmp', 'confirmed' => true])->assertOk();
        self::assertSame($original."*.tmp\n", $this->disk->get('projeto/.gitignore'));
        self::assertSame('a.log', $this->git('ls-files'));
        $this->gitPost('untrack', ['path' => 'a.log', 'confirmed' => true])->assertOk();
        self::assertSame('', $this->git('ls-files'));
        $this->disk->assertExists('projeto/a.log');
        $disk = $this->gitPost('disk-review', ['paths' => ['a.log']])->assertOk()->json();
        $this->gitPost('clean', ['path' => 'a.log', 'confirmed' => true] + $disk)->assertUnprocessable();
    }

    public function test_limpa_somente_o_arquivo_novo_confirmado_e_recusa_base_antiga_mesmo_com_status_identico(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $this->disk->put('projeto/teste.txt', 'A');
        $input = ['path' => 'teste.txt', 'confirmed' => true];
        $old = $this->gitVersion();
        $this->disk->put('projeto/teste.txt', 'B');
        $this->gitPost('clean', $input + ['version' => $old])->assertConflict();
        $input += $this->gitPost('disk-review', ['paths' => ['teste.txt']])->assertOk()->json();
        $this->gitPost('clean', ['confirmed' => false] + $input)->assertUnprocessable();
        $this->gitPost('clean', ['path' => '.git/config', 'confirmed' => true])->assertUnprocessable();
        $lock = Cache::lock('project-files:leitura', 120);
        $lock->get();
        try {
            $this->gitPost('clean', $input)->assertConflict();
        } finally {
            $lock->release();
        }
        self::assertSame('B', $this->disk->get('projeto/teste.txt'));
        $this->gitPost('clean', $input)->assertOk();
        $this->disk->assertMissing('projeto/teste.txt');
    }

    public function test_limpeza_valida_todos_os_bytes_de_arquivo_grande_antes_da_exclusao(): void
    {
        $this->gitProject();
        $this->git('init', '-b', 'main');
        $large = str_repeat('a', 2097152);
        $this->disk->put('projeto/grande.txt', $large.'1');
        $this->gitPost('disk-review', ['paths' => ['../fora']])->assertUnprocessable();
        $disk = $this->gitPost('disk-review', ['paths' => ['grande.txt']])->assertOk()->json();
        $this->disk->put('projeto/grande.txt', $large.'2');
        $this->gitPost('clean', ['path' => 'grande.txt', 'confirmed' => true] + $disk)->assertConflict();
        self::assertSame($large.'2', $this->disk->get('projeto/grande.txt'));
    }
}
