<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\KnowledgeCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CardReviewTest extends TestCase
{
    private function definitions(): FilesystemAdapter
    {
        $disk = Storage::fake('card-review');
        File::copyDirectory(base_path('../definitions'), $disk->path(''));
        $this->app->instance(KnowledgeCatalog::class, new KnowledgeCatalog($disk->path('')));

        return $disk;
    }

    private function cards(array $catalog): array
    {
        return array_column(array_merge(...array_column($catalog['modules'], 'cards')), null, 'id');
    }

    private function resources(string $id): array
    {
        $review = app(CardReview::class);
        $revision = $this->cards($review->catalog())[$id]['reviewRevision'];
        $snapshot = $review->resolve($id, $revision);
        self::assertSame($id, $snapshot['focus']);
        self::assertSame($revision, $snapshot['revision']);
        self::assertSame($id, $snapshot['resources'][0]['id']);
        $resources = [];
        foreach ($snapshot['resources'] as $resource) {
            self::assertArrayNotHasKey($resource['id'], $resources);
            $resources[$resource['id']] = json_decode($resource['content'], true, flags: JSON_THROW_ON_ERROR);
        }

        return $resources;
    }

    public function test_so_o_navegador_corporativo_publica_a_revisao_sem_mudar_o_briefing(): void
    {
        $catalog = app(KnowledgeCatalog::class);
        $published = $this->actingAs(new User)->getJson('/api/knowledge')->assertOk()->json();
        foreach ($published['modules'] as $i => $module) {
            foreach ($module['cards'] as $j => $card) {
                self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $card['reviewRevision']);
                unset($published['modules'][$i]['cards'][$j]['reviewRevision']);
            }
        }
        self::assertSame($catalog->read(), $published);
        $briefing = $this->cards($catalog->read(withMadHiveExtension: true));
        self::assertArrayHasKey('operation.authority', $briefing);
        self::assertSame([], array_column($briefing, 'reviewRevision'));
    }

    public function test_preserva_os_tres_caminhos_e_as_condicoes_sem_os_cartoes_irmaos(): void
    {
        $resources = $this->resources('ui.recovery');
        $dimension = $resources['dimension:human-interaction'];
        $positions = [];
        array_walk_recursive($dimension['children'], static function ($value, $key) use (&$positions) {
            $positions[$key][] = $value;
        });
        self::assertSame(['desktop', 'tui', 'cli'], $positions['surface']);
        self::assertSame(['ui.recovery', 'ui.recovery', 'ui.recovery'], $positions['card']);
        self::assertSame(['terminal.modes', 'terminal.modes'], $positions['answer']);
        self::assertEqualsCanonicalizing(['direct-use', 'manual-entry', 'gui', 'desktop', 'terminal'], array_keys($dimension['facts']));

        $branches = $this->resources('terminal.modes')['dimension:human-interaction']['children'][0]['children'][0]['children'];
        self::assertSame(['tui', 'cli'], array_column($branches, 'group'));
        self::assertSame(['terminal.modes'], array_column($branches, 'card'));
        self::assertSame([
            'tui' => ['answer' => 'terminal.modes', 'in' => ['menus', 'both']],
            'cli' => ['answer' => 'terminal.modes', 'in' => ['commands', 'both']],
        ], array_column($branches, 'when', 'group'));
    }

    public function test_inclui_apenas_o_cartao_e_seus_vinculos_no_repertorio_e_no_template(): void
    {
        $resources = $this->resources('language.rtl');
        self::assertSame(['language.rtl', 'module:human-text', 'dimension:human-interaction', 'repertoire:discovery-briefing', 'template:desktop-language'], array_keys($resources));
        self::assertSame($this->cards(app(KnowledgeCatalog::class)->read())['language.rtl'], $resources['language.rtl']);
        self::assertArrayNotHasKey('cards', $resources['module:human-text']);
        $work = $resources['repertoire:discovery-briefing'];
        self::assertCount(1, $work['bindings']);
        self::assertSame('/contexts', $work['bindings'][0]['forEach']);
        self::assertSame('/contexts/{context}/humanText/applies', $work['bindings'][0]['when']['at']);
        self::assertSame('required', $work['defaults']['requirement']);
        self::assertSame(['language.rtl' => [
            'dimension' => 'operation.channels', 'priority' => 'low', 'path' => '/contexts/{context}/humanText/decisions/rtl',
        ]], $work['bindings'][0]['targets']);
        self::assertSame(['desktop-language'], array_keys($work['suggestions']));
        self::assertArrayNotHasKey('reviewOnChange', $work);
        self::assertSame(['language.rtl'], array_keys($resources['template:desktop-language']['answers']));
    }

    public function test_preserva_o_impacto_nos_dois_sentidos_sem_acrescentar_a_extensao_do_projeto(): void
    {
        $source = $this->resources('access.multiple-users')['repertoire:discovery-briefing'];
        self::assertArrayNotHasKey('suggestions', $source);
        self::assertSame(['access.multiple-users' => ['product.actors', 'operation.constraints', 'access.authentication']], $source['reviewOnChange']);
        $target = $this->resources('operation.constraints')['repertoire:discovery-briefing'];
        self::assertSame(['access.multiple-users' => ['operation.constraints']], $target['reviewOnChange']);
    }

    public function test_mudar_outros_cartoes_e_respostas_do_mesmo_template_preserva_a_revisao(): void
    {
        $disk = $this->definitions();
        $review = app(CardReview::class);
        $revision = $this->cards($review->catalog())['language.rtl']['reviewRevision'];
        $module = $disk->json('cards/human-text.json');
        $module['cards'][0]['question'] = 'Quais idiomas serão oferecidos?';
        $disk->put('cards/human-text.json', json_encode($module));
        $template = $disk->json('templates/desktop-language.json');
        $template['answers']['language.locales'] = 'Somente português.';
        $disk->put('templates/desktop-language.json', json_encode($template));
        self::assertSame($revision, $review->resolve('language.rtl', $revision)['revision']);
    }

    #[TestWith(['cards/human-text.json', ['cards', 2, 'question']])]
    #[TestWith(['templates/desktop-language.json', ['answers', 'language.rtl']])]
    #[TestWith(['dimensions/human-interaction.json', ['facts', 'human-text']])]
    #[TestWith(['repertoires/discovery-briefing.json', ['bindings', 3, 'clarify']])]
    public function test_detecta_mudancas_no_envio_mesmo_sem_trocar_versao(string $file, array $field): void
    {
        $disk = $this->definitions();
        $review = app(CardReview::class);
        $revision = $this->cards($review->catalog())['language.rtl']['reviewRevision'];
        $source = $disk->json($file);
        data_set($source, $field, 'Outro texto.');
        $disk->put($file, json_encode($source));
        try {
            $review->resolve('language.rtl', $revision);
            self::fail('A revisão anterior deveria ser rejeitada.');
        } catch (CardReviewChanged $exception) {
            self::assertSame(409, $exception->getStatusCode());
            self::assertStringContainsString('Revisar', $exception->getMessage());
        }
    }

    #[TestWith(['operation.authority'])]
    #[TestWith(['../definitions/cards/human-text.json'])]
    #[TestWith(['language.RTL'])]
    public function test_so_resolve_ids_exatos_do_catalogo_corporativo(string $id): void
    {
        try {
            app(CardReview::class)->resolve($id, str_repeat('a', 64));
            self::fail('O identificador deveria ser rejeitado.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertStringNotContainsString($id, $exception->getMessage());
        }
    }

    public function test_falha_estrutural_nao_revela_conteudo_nem_caminho(): void
    {
        $disk = $this->definitions();
        $disk->put('knowledge.json', 'conteúdo inválido');
        try {
            app(CardReview::class)->resolve('language.rtl', str_repeat('a', 64));
            self::fail('O catálogo inválido deveria ser rejeitado.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertStringNotContainsString('conteúdo inválido', $exception->getMessage());
            self::assertStringNotContainsString('knowledge.json', $exception->getMessage());
        }
    }
}
