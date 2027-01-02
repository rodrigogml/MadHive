<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\NavigationCatalog;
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
        $this->app->instance(NavigationCatalog::class, new NavigationCatalog($disk->path('')));

        return $disk;
    }

    public function test_revisao_identifica_o_cartao_e_todos_os_seus_caminhos(): void
    {
        $catalog = app(NavigationCatalog::class)->read();
        self::assertNotEmpty($catalog['cards']);
        foreach ($catalog['cards'] as $card) {
            $id = $card['id'];
            $review = app(CardReview::class)->resolve($id, $card['reviewRevision']);
            self::assertSame($id, $review['focus']);
            self::assertSame($card['reviewRevision'], $review['revision']);
            self::assertSame([$id, "dimension:$id"], array_column($review['resources'], 'id'));
            self::assertSame($card['intent'], json_decode($review['resources'][0]['content'])->intent);
            self::assertNotEmpty(json_decode($review['resources'][1]['content'])->paths);
        }
    }

    public function test_mudar_um_irmao_preserva_a_revisao_mas_mudar_o_cartao_a_invalida(): void
    {
        $disk = $this->definitions();
        $id = 'interaction.channels';
        $review = app(NavigationCatalog::class)->review($id);
        $resolver = app(CardReview::class);
        $other = 'cards/interaction.channel-actors.json';
        $disk->put($other, json_encode(['title' => 'Atores'] + $disk->json($other), JSON_THROW_ON_ERROR));
        self::assertSame($review, $resolver->resolve($id, $review['revision']));
        $disk->put("cards/$id.json", json_encode(['intent' => 'Outro objetivo.'] + $disk->json("cards/$id.json"), JSON_THROW_ON_ERROR));
        $this->expectException(CardReviewChanged::class);
        $resolver->resolve($id, $review['revision']);
    }

    #[TestWith(['../vision.project-purpose'])]
    #[TestWith(['Interaction.channels'])]
    #[TestWith(['interaction.channels.json'])]
    #[TestWith(['missing'])]
    public function test_so_resolve_ids_exatos_do_catalogo_corporativo(string $id): void
    {
        $this->expectException(HttpException::class);
        $this->expectExceptionMessage('não está disponível');
        app(CardReview::class)->resolve($id, str_repeat('a', 64));
    }

    public function test_falha_estrutural_nao_revela_conteudo_nem_caminho(): void
    {
        $disk = $this->definitions();
        $disk->put('cards/interaction.channels.json', 'conteúdo privado');
        try {
            app(CardReview::class)->resolve('interaction.channels', str_repeat('a', 64));
            self::fail('A definição inválida deveria falhar.');
        } catch (HttpException $exception) {
            self::assertSame(422, $exception->getStatusCode());
            self::assertStringNotContainsString($disk->path(''), $exception->getMessage());
            self::assertStringNotContainsString('privado', $exception->getMessage());
        }
    }
}
