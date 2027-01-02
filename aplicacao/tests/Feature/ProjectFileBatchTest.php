<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Project\Entity\Project;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class ProjectFileBatchTest extends WorkspaceTestCase
{
    private FilesystemAdapter $disk;

    private const URL = '/api/projects/lote/files';

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::create([
            'name' => 'Teste', 'email' => 'arquivos@example.test', 'password' => Str::random(),
        ]));
        $this->disk = Storage::fake('project-file-batch');
        $this->disk->makeDirectory('produto');
        $project = new Project;
        $project->id = 'lote';
        $project->name = 'Produto';
        $project->assignDirectory(realpath($this->disk->path('produto')));
        $project->save();
    }

    public function test_envia_um_resultado_por_item_e_mantem_o_bloqueio_ate_consumir_a_resposta(): void
    {
        $this->disk->put('produto/a.txt', 'arquivo na raiz');
        $this->disk->put('produto/relatórios/b.txt', 'arquivo em pasta');
        $request = ['operation' => 'delete', 'progress' => true, 'entries' => [
            ['path' => '', 'name' => 'a.txt'],
            ['path' => 'relatórios', 'name' => 'b.txt'],
        ]];
        $response = $this->postJson(self::URL, $request)->assertOk()
            ->assertHeader('Content-Type', 'application/x-ndjson')->assertHeader('X-Accel-Buffering', 'no');
        $this->postJson(self::URL, $request)->assertConflict()->assertJsonMissingPath('conflicts');
        $this->disk->assertExists(['produto/a.txt', 'produto/relatórios/b.txt']);
        $response->assertStreamedContent(
            '{"name":"a.txt","status":"done","path":""}'."\n".
            '{"name":"b.txt","status":"done","path":"relatórios"}'."\n"
        );
        $this->disk->assertMissing(['produto/a.txt', 'produto/relatórios/b.txt']);
        self::assertFalse(Cache::lock('project-files:lote')->isLocked());
    }

    public function test_valida_o_lote_inteiro_e_recusa_origens_invalidas_sem_alterar_o_primeiro_item(): void
    {
        $this->disk->put('produto/arquivo', 'origem');
        $this->disk->put('externo/arquivo', 'fora do projeto');
        $base = ['operation' => 'delete', 'progress' => true];
        $first = ['path' => '', 'name' => 'arquivo'];
        foreach ([
            [], ['items' => []], ['entries' => null], ['items' => ['arquivo'], 'entries' => [$first]],
            ['items' => ['arquivo', 'arquivo']], ['items' => ['arquivo', null]],
            ['entries' => [$first, $first]], ['entries' => [$first, 'texto']],
            ['entries' => [$first, ['path' => [], 'name' => 'arquivo']]],
            ['entries' => [$first, ['path' => '../externo', 'name' => 'arquivo']]],
            ['entries' => [$first, ['path' => '', 'name' => '../externo/arquivo']]],
            ['entries' => [$first, ['path' => '', 'name' => 'ausente']]],
        ] as $invalid) {
            $this->postJson(self::URL, $base + $invalid)->assertUnprocessable();
        }
        $this->postJson(self::URL, $base + ['entries' => [$first, ['path' => 'ausente', 'name' => 'arquivo']]])
            ->assertForbidden();
        self::assertSame('origem', $this->disk->get('produto/arquivo'));
        self::assertSame('fora do projeto', $this->disk->get('externo/arquivo'));
        self::assertFalse(Cache::lock('project-files:lote')->isLocked());
    }

    public function test_se_o_bloqueio_expirar_antes_do_envio_nao_aplica_o_plano_nem_libera_o_novo_dono(): void
    {
        $this->disk->put('produto/arquivo', 'origem');
        $response = $this->postJson(self::URL, ['operation' => 'delete', 'items' => ['arquivo'], 'progress' => true])
            ->assertOk();
        $this->travel(3)->minutes();
        $other = Cache::lock('project-files:lote', 120);
        self::assertTrue($other->get());
        try {
            $response->assertStreamedContent('{"name":"arquivo","status":"failed","path":""}'."\n");
            self::assertTrue($other->isOwnedByCurrentProcess());
            self::assertSame('origem', $this->disk->get('produto/arquivo'));
        } finally {
            $other->release();
            $this->travelBack();
        }
    }

    public function test_selecao_de_pasta_e_descendentes_em_qualquer_ordem_processa_a_arvore_uma_vez(): void
    {
        $this->disk->put('produto/docs/notas/texto', 'texto');
        $this->disk->makeDirectory('produto/destino');
        $this->postJson(self::URL, ['operation' => 'move', 'destination' => 'destino', 'entries' => [
            ['path' => 'docs/notas', 'name' => 'texto'],
            ['path' => '', 'name' => 'docs'],
            ['path' => 'docs', 'name' => 'notas'],
        ]])->assertOk()->assertExactJson([
            'conflicts' => [], 'results' => [['path' => '', 'name' => 'docs', 'status' => 'done']],
        ]);
        $this->disk->assertMissing(['produto/docs', 'produto/destino/texto', 'produto/destino/notas']);
        self::assertSame('texto', $this->disk->get('produto/destino/docs/notas/texto'));
    }

    public function test_colisoes_entre_origens_pedem_resolucao_antes_do_progresso_e_nao_sobrescrevem_a_selecao(): void
    {
        $this->disk->put('produto/a/nota.txt', 'primeira');
        $this->disk->put('produto/b/nota.txt', 'segunda');
        $this->disk->put('produto/b/nota (1).txt', 'outra');
        $this->disk->makeDirectory('produto/destino');
        $batch = ['operation' => 'copy', 'destination' => 'destino', 'entries' => [
            ['path' => 'a', 'name' => 'nota.txt'],
            ['path' => 'b', 'name' => 'nota.txt'],
            ['path' => 'b', 'name' => 'nota (1).txt'],
        ]];
        $this->postJson(self::URL, $batch + ['progress' => true])->assertConflict()
            ->assertExactJson(['conflicts' => ['nota.txt'], 'results' => []]);
        $this->postJson(self::URL, $batch + ['conflict' => 'replace'])->assertUnprocessable();
        $this->disk->assertMissing('produto/destino/nota.txt');
        $this->postJson(self::URL, ['operation' => 'move', 'destination' => 'b', 'conflict' => 'rename'] + $batch)
            ->assertUnprocessable()->assertJsonValidationErrors('destination');
        $this->disk->assertMissing('produto/b/nota (2).txt');
        $this->postJson(self::URL, $batch + ['conflict' => 'rename'])->assertOk()
            ->assertJsonPath('results.0.status', 'done')->assertJsonPath('results.1.status', 'done')
            ->assertJsonPath('results.2.status', 'done');
        self::assertSame('primeira', $this->disk->get('produto/destino/nota.txt'));
        self::assertSame('segunda', $this->disk->get('produto/destino/nota (2).txt'));
        self::assertSame('outra', $this->disk->get('produto/destino/nota (1).txt'));
    }

    public function test_substituicao_preserva_pasta_que_contem_outra_origem(): void
    {
        $this->disk->put('produto/origem/pasta/outra', 'substituição');
        $this->disk->put('produto/destino/pasta/notas/guia.txt', 'protegido');
        $batch = ['operation' => 'copy', 'destination' => 'destino', 'conflict' => 'replace', 'entries' => [
            ['path' => 'origem', 'name' => 'pasta'],
            ['path' => 'destino/pasta/notas', 'name' => 'guia.txt'],
        ]];
        $this->postJson(self::URL, $batch)->assertOk()->assertJsonPath('results.0.status', 'failed')
            ->assertJsonPath('results.1.status', 'done');
        self::assertSame('protegido', $this->disk->get('produto/destino/pasta/notas/guia.txt'));
        self::assertSame('protegido', $this->disk->get('produto/destino/guia.txt'));
        $this->disk->assertMissing('produto/destino/pasta/outra');
    }

    public function test_mover_com_nomes_novos_confirma_o_destino_efetivo_de_arquivos_e_pastas_no_progresso(): void
    {
        $this->disk->put('produto/destino/notas.txt', 'anterior');
        $this->disk->put('produto/destino/guias/antigo.md', 'anterior');
        $this->disk->put('produto/a/notas.txt', 'a');
        $this->disk->put('produto/b/notas.txt', 'b');
        $this->disk->put('produto/b/guias/ação.md', 'c');
        $this->disk->put('produto/b/aberto.txt', 'd');
        $response = $this->postJson(self::URL, [
            'operation' => 'move', 'destination' => 'destino', 'conflict' => 'rename', 'progress' => true,
            'entries' => [
                ['path' => 'a', 'name' => 'notas.txt'],
                ['path' => 'b', 'name' => 'notas.txt'],
                ['path' => 'b', 'name' => 'guias'],
                ['path' => 'b', 'name' => 'aberto.txt'],
            ],
        ])->assertOk();
        $results = array_map(fn ($line) => json_decode($line, true, flags: JSON_THROW_ON_ERROR), explode("\n", trim($response->streamedContent())));
        self::assertSame(['notas (1).txt', 'notas (2).txt', 'guias (1)', 'aberto.txt'], array_column($results, 'destinationName'));
        self::assertSame(['notas.txt', 'notas.txt', 'guias', 'aberto.txt'], array_column($results, 'name'));
        self::assertSame('a', $this->disk->get('produto/destino/notas (1).txt'));
        self::assertSame('b', $this->disk->get('produto/destino/notas (2).txt'));
        self::assertSame('c', $this->disk->get('produto/destino/guias (1)/ação.md'));
        self::assertSame('anterior', $this->disk->get('produto/destino/notas.txt'));
    }

    public function test_selecao_maior_que_uma_pagina_processa_todos_os_itens_da_pasta(): void
    {
        $names = [];
        for ($index = 0; $index < 2001; $index++) {
            $names[] = $name = "$index.txt";
            file_put_contents($this->disk->path('produto/'.$name), '');
        }
        $stream = $this->postJson(self::URL, ['operation' => 'delete', 'items' => $names, 'progress' => true])
            ->assertOk()->streamedContent();
        self::assertSame(2001, substr_count($stream, "\n"));
        self::assertStringContainsString('{"name":"2000.txt","status":"done","path":""}', $stream);
        self::assertSame([], $this->disk->files('produto'));
    }

    public function test_busca_em_varias_pastas_distingue_homonimos_e_nomes_numericos(): void
    {
        $entries = [];
        for ($index = 0; $index < 6; $index++) {
            $this->disk->put("produto/$index/0", 'arquivo');
            $entries[] = ['path' => (string) $index, 'name' => '0'];
        }
        $this->postJson(self::URL, ['operation' => 'delete', 'entries' => $entries])->assertOk()
            ->assertJsonCount(6, 'results')->assertJsonPath('results.0.path', '0')->assertJsonPath('results.5.path', '5');
        self::assertSame([], $this->disk->allFiles('produto'));
    }
}
