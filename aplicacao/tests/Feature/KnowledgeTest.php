<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\KnowledgeCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

final class KnowledgeTest extends TestCase
{
    private function definitions(): FilesystemAdapter
    {
        $disk = Storage::fake('knowledge');
        File::copyDirectory(base_path('../definitions'), $disk->path(''));
        $this->app->instance(KnowledgeCatalog::class, new KnowledgeCatalog($disk->path('')));

        return $disk;
    }

    private function catalog(): array
    {
        return $this->actingAs(new User)->getJson('/api/knowledge')->assertOk()->json();
    }

    #[TestWith([['work'], 'outro-trabalho'])]
    #[TestWith([['id'], 'outro.briefing'])]
    #[TestWith([['specialist'], 'outro-especialista'])]
    #[TestWith([['extendsVersion'], '9.1'])]
    #[TestWith([['modules', 0, 'id'], 'product'])]
    #[TestWith([['modules', 0, 'cards', 0, 'id'], 'product.purpose'])]
    #[TestWith([['modules', 0, 'cards', 0, 'choices'], [['value' => true, 'label' => 'A'], ['value' => true, 'label' => 'B']]])]
    #[TestWith([['bindings', 0, 'moduleVersion'], '9.1'])]
    #[TestWith([['bindings', 0, 'targets'], ['outro.cartao' => ['path' => '/topics/coordinationAuthority']]])]
    #[TestWith([['bindings', 0, 'targets', 'operation.authority', 'path'], '/topics/purpose'])]
    #[TestWith([['bindings', 0, 'targets', 'operation.authority', 'path'], '/contexts/web/humanText/decisions/rtl'])]
    #[TestWith([['bindings', 0, 'targets', 'operation.authority', 'path'], '/contexts/{context}/humanText/decisions/test'])]
    #[TestWith([['bindings', 0, 'forEach'], '/contexts'])]
    public function test_extensao_incompativel_ou_ambigua_preserva_todo_o_repertorio_original(array $field, string|array $value): void
    {
        $disk = $this->definitions();
        $file = 'extensions/madhive/discovery-briefing.json';
        $extension = $disk->json($file);
        data_set($extension, $field, $value);
        $disk->put($file, json_encode($extension));

        $service = app(KnowledgeCatalog::class);
        $base = $service->read();
        self::assertSame([], $base['warnings']);
        $result = $service->read(withMadHiveExtension: true);
        self::assertCount(1, $result['warnings']);
        self::assertStringContainsString($file, $result['warnings'][0]);
        self::assertSame(array_replace($base, ['warnings' => $result['warnings']]), $result);
        self::assertSame($base, $service->read());
    }

    public function test_extensao_pode_adicionar_um_vinculo_por_contexto_e_complementar_revisoes_sem_repeticoes(): void
    {
        $disk = $this->definitions();
        $file = 'extensions/madhive/discovery-briefing.json';
        $extension = $disk->json($file);
        $extension['bindings'][0]['forEach'] = '/contexts';
        $extension['bindings'][0]['targets']['operation.authority']['path'] = '/contexts/{context}/coordination/decisions/authority';
        $extension['reviewOnChange'] = ['access.multiple-users' => ['product.actors', 'operation.authority']];
        $disk->put($file, json_encode($extension));

        $result = app(KnowledgeCatalog::class)->read(withMadHiveExtension: true);
        self::assertSame([], $result['warnings']);
        self::assertSame(['product.actors', 'operation.constraints', 'access.authentication', 'operation.authority'],
            $result['repertoires'][0]['reviewOnChange']['access.multiple-users']);
    }

    public function test_consulta_exige_sessao_e_nao_oferece_escrita(): void
    {
        $this->getJson('/api/knowledge')->assertUnauthorized();
        $this->actingAs(new User);
        $this->postJson('/api/knowledge')->assertMethodNotAllowed();
        $this->putJson('/api/knowledge')->assertMethodNotAllowed();
        $this->deleteJson('/api/knowledge')->assertMethodNotAllowed();
    }

    public function test_arvore_e_catalogo_nao_dependem_de_projeto_ou_executor(): void
    {
        Queue::fake();
        $this->actingAs(new User);
        $result = $this->getJson('/api/knowledge?project=madhive&path=extensions/madhive')
            ->assertOk()->assertHeader('Cache-Control', 'no-store, private')
            ->assertJsonPath('version', '0.2')
            ->assertJsonCount(4, 'dimensions')->assertJsonCount(23, 'modules')
            ->assertJsonCount(1, 'repertoires')->assertJsonCount(3, 'templates')
            ->assertJsonPath('warnings', [])->json();
        Queue::assertNothingPushed();

        $dimension = json_decode(file_get_contents(base_path('../definitions/dimensions/human-interaction.json')), true);
        self::assertSame($dimension, $result['dimensions'][0]);
        $repertoire = json_decode(file_get_contents(base_path('../definitions/repertoires/discovery-briefing.json')), true);
        self::assertSame($repertoire, $result['repertoires'][0]);
        $templates = array_column($result['templates'], null, 'id');
        self::assertSame(['desktop-language', 'gui-appearance', 'terminal-menu'], array_keys($templates));
        self::assertArrayHasKey('language.rtl', $templates['desktop-language']['answers']);

        $cards = array_column(array_merge(...array_column($result['modules'], 'cards')), 'id');
        self::assertCount(35, array_unique($cards));
        self::assertContains('operation.constraints', $cards);
        self::assertNotContains('users.primary-actors', $cards);
        self::assertNotContains('operation.authority', $cards);
        $references = [];
        array_walk_recursive($result['dimensions'], static function ($value, $key) use (&$references) {
            if ($key === 'card') {
                $references[] = $value;
            }
        });
        self::assertCount(34, $references);
        self::assertCount(30, array_unique($references));
        self::assertSame([], array_diff($references, $cards));
        self::assertSame(3, array_count_values($references)['ui.recovery']);
        $occurrences = array_count_values($references);
        foreach ($repertoire['bindings'] as $binding) {
            foreach (array_keys($binding['targets']) as $id) {
                self::assertSame(1, $occurrences[$id] ?? 0, $id);
            }
        }
    }

    #[TestWith([null])]
    #[TestWith(['{'])]
    #[TestWith(['{"kind":"knowledge"}'])]
    public function test_indice_corrompido_ou_ausente_identifica_a_origem_sem_caminho_da_maquina(?string $raw): void
    {
        $disk = $this->definitions();
        if ($raw === null) {
            $disk->delete('knowledge.json');
        } else {
            $disk->put('knowledge.json', $raw);
        }

        $error = $this->actingAs(new User)->getJson('/api/knowledge')->assertUnprocessable()->json();
        self::assertSame(['message'], array_keys($error));
        self::assertStringContainsString('knowledge.json', $error['message']);
        self::assertStringNotContainsString($disk->path(''), $error['message']);
    }

    public function test_versao_divergente_exclui_somente_os_vinculos_da_versao_ausente(): void
    {
        $disk = $this->definitions();
        $file = 'cards/human-access.json';
        $module = $disk->json($file);
        $module['version'] = '1.0';
        $disk->put($file, json_encode($module));
        $catalog = $this->catalog();

        $published = array_column($catalog['modules'], null, 'id')['human-access'];
        foreach ($published['cards'] as $index => $card) {
            self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $card['reviewRevision']);
            unset($published['cards'][$index]['reviewRevision']);
        }
        self::assertSame($module, $published);
        self::assertStringNotContainsString('access.authentication', json_encode($catalog['dimensions']));
        self::assertStringNotContainsString('access.authentication', json_encode($catalog['repertoires']));
        self::assertStringContainsString('language.rtl', json_encode($catalog['dimensions']));
        self::assertStringContainsString('human-access na versão v0.2', implode("\n", $catalog['warnings']));
    }

    public function test_cartao_ambiguo_nao_sobrescreve_a_definicao_original_e_preserva_os_irmaos(): void
    {
        $disk = $this->definitions();
        $module = $disk->json('cards/human-text.json');
        $module['cards'][0]['id'] = 'operation.channels';
        $disk->put('cards/human-text.json', json_encode($module));

        $catalog = $this->catalog();
        $cards = array_column(array_merge(...array_column($catalog['modules'], 'cards')), 'id');
        self::assertNotContains('operation.channels', $cards);
        self::assertContains('operation.constraints', $cards);
        self::assertContains('language.rtl', $cards);
        self::assertStringContainsString('duplicado (operation.channels)', implode("\n", $catalog['warnings']));
    }

    public function test_checa_fatos_e_respostas_herdadas_sem_avaliar_a_aplicabilidade_de_um_produto(): void
    {
        $disk = $this->definitions();
        $file = 'dimensions/human-interaction.json';
        $dimension = $disk->json($file);
        $dimension['children'] = [
            ['card' => 'unknown.card'],
            ['card' => 'terminal.modes'],
            ['card' => 'terminal.characters', 'when' => ['not' => ['fact' => 'unknown-fact']]],
            ['card' => 'ui.recovery', 'when' => ['answer' => 'terminal.modes', 'in' => ['invalid']]],
            ['card' => 'ui.coverage', 'when' => ['all' => [
                ['fact' => 'direct-use'],
                ['any' => [['answer' => 'terminal.modes', 'in' => ['commands']], ['not' => ['fact' => 'icons']]]],
            ]]],
        ];
        $disk->put($file, json_encode($dimension));

        $catalog = $this->catalog();
        self::assertSame(['terminal.modes', 'ui.coverage'], array_column($catalog['dimensions'][0]['children'], 'card'));
        $warnings = implode("\n", $catalog['warnings']);
        foreach (['unknown.card', 'unknown-fact', 'ui.recovery', 'terminal.modes'] as $reason) {
            self::assertStringContainsString($reason, $warnings);
        }
    }

    public function test_falhas_em_arquivos_independentes_nao_afetam_o_restante_do_catalogo(): void
    {
        $disk = $this->definitions();
        $disk->put('cards/operation.json', 'null');
        $disk->put('templates/desktop-language.json', '{}');
        $disk->put('cards/incorrect.json', $disk->get('cards/human-text.json'));
        $disk->delete('dimensions/human-interaction.json');
        $catalog = $this->catalog();

        self::assertCount(22, $catalog['modules']);
        self::assertCount(2, $catalog['templates']);
        self::assertSame(['product-scope', 'technology-architecture', 'vision-purpose'], array_column($catalog['dimensions'], 'id'));
        self::assertStringNotContainsString('operation.constraints', json_encode($catalog['dimensions']));
        self::assertStringNotContainsString('desktop-language', json_encode($catalog['repertoires']));
        foreach (['operation.json', 'incorrect.json', 'desktop-language.json', 'human-interaction.json'] as $file) {
            self::assertStringContainsString($file, implode("\n", $catalog['warnings']));
        }
    }

    #[TestWith(['null'])]
    #[TestWith(['{"$ref":"#/$defs/ausente"}'])]
    public function test_falha_no_schema_do_indice_nao_expoe_a_excecao_da_biblioteca(string $schema): void
    {
        $disk = $this->definitions();
        $disk->put('schemas/knowledge.schema.json', $schema);
        $this->actingAs(new User)->getJson('/api/knowledge')->assertUnprocessable()
            ->assertJsonPath('message', fn (string $value) => str_starts_with($value, 'schemas/knowledge.schema.json · '));
    }

    public function test_dimensao_sem_versao_compativel_preserva_o_catalogo_para_busca(): void
    {
        $disk = $this->definitions();
        $index = $disk->json('knowledge.json');
        $index['dimensions'][0]['version'] = '3.0';
        $disk->put('knowledge.json', json_encode($index));
        $catalog = $this->catalog();
        self::assertSame(['product-scope', 'technology-architecture', 'vision-purpose'], array_column($catalog['dimensions'], 'id'));
        self::assertCount(23, $catalog['modules']);
        self::assertStringContainsString('v3.0', $catalog['warnings'][0]);

        $index['dimensions'][] = ['id' => 'human-interaction', 'version' => '0.1'];
        $disk->put('knowledge.json', json_encode($index));
        $catalog = $this->catalog();
        self::assertSame(['product-scope', 'technology-architecture', 'vision-purpose'], array_column($catalog['dimensions'], 'id'));
        self::assertCount(1, $catalog['warnings']);
        self::assertStringContainsString('mais de uma versão', $catalog['warnings'][0]);
    }

    public function test_valores_repetidos_e_ocorrencias_ambiguas_nao_geram_nos_enganosos(): void
    {
        $disk = $this->definitions();
        $module = $disk->json('cards/terminal-modes.json');
        $module['cards'][0]['choices'][1]['value'] = 'menus';
        $disk->put('cards/terminal-modes.json', json_encode($module));
        $dimension = $disk->json('dimensions/human-interaction.json');
        $dimension['children'][] = ['card' => 'operation.channels'];
        $disk->put('dimensions/human-interaction.json', json_encode($dimension));
        $catalog = $this->catalog();

        $warnings = implode("\n", $catalog['warnings']);
        self::assertStringContainsString('repete um valor', $warnings);
        self::assertStringContainsString('operation.channels repetido', $warnings);
        self::assertStringNotContainsString('terminal.modes', json_encode($catalog['dimensions']));
        self::assertStringNotContainsString('operation.channels', json_encode($catalog['dimensions']));
    }

    public function test_templates_e_repertorios_ausentes_nao_impedem_a_consulta_da_arvore(): void
    {
        $disk = $this->definitions();
        $disk->deleteDirectory('repertoires');
        $disk->deleteDirectory('templates');
        $catalog = $this->catalog();
        self::assertSame([], $catalog['repertoires']);
        self::assertSame([], $catalog['templates']);
        self::assertSame([], $catalog['warnings']);
        self::assertCount(4, $catalog['dimensions']);
    }

    public function test_vinculos_sem_cartoes_nao_sugerem_trabalhos_ou_templates(): void
    {
        $disk = $this->definitions();
        $disk->deleteDirectory('cards');
        $catalog = $this->catalog();
        self::assertSame([], $catalog['modules']);
        self::assertSame([], $catalog['repertoires']);
        self::assertSame([], $catalog['templates']);
        self::assertStringContainsString('Módulo operation', implode("\n", $catalog['warnings']));
    }
}
