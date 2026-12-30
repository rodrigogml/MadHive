<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardQuestionPublication;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\KnowledgeCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\Process\Process;
use Tests\TestCase;

final class CardQuestionPublicationTest extends TestCase
{
    private const MODULE = 'cards/operation.json';

    private const ID = 'operation.channels';

    private const AFTER = "Qual é o canal “principal” 🐝?\nInclua \"web\", CLI/TUI e C:\\dados.";

    private FilesystemAdapter $disk;

    private CardQuestionPublication $publication;

    private CardReview $reviews;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = Storage::fake('card-question-publication');
        File::copyDirectory(base_path('../definitions'), $this->disk->path(''));
        $this->app->instance(KnowledgeCatalog::class, new KnowledgeCatalog($this->disk->path('')));
        $this->publication = app(CardQuestionPublication::class);
        $this->reviews = app(CardReview::class);
    }

    private function card(string $id = self::ID): array
    {
        $catalog = $this->reviews->catalog();
        self::assertSame([], $catalog['warnings']);

        return collect($catalog['modules'])->pluck('cards')->flatten(1)->firstWhere('id', $id);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_preserva_todos_os_demais_bytes_e_preve_a_revisao_que_o_catalogo_vai_ler(bool $compact): void
    {
        $module = $this->disk->json(self::MODULE);
        $before = 'Onde usar "question" e \\ no catálogo?';
        $module['cards'][0]['question'] = $module['cards'][1]['question'] = $before;
        $module['cards'][0]['probes'] = [$before, '"question": "outro texto"'];
        $module['cards'][0]['choices'] = [['value' => false, 'label' => $before], ['value' => 7, 'label' => 'Sete']];
        $module['cards'][1]['question'] = 'SUBSTITUIR';
        $json = json_encode($module, JSON_THROW_ON_ERROR | ($compact ? 0 : JSON_PRETTY_PRINT));
        $json = str_replace("\n", "\r\n", $json).($compact ? '' : "\r\n");
        $json = preg_replace('/"question":\s*"SUBSTITUIR"/', '"que\u0073tion" : "SUBSTITUIR"', $json);
        $contents = str_replace('"SUBSTITUIR"', json_encode($before), $json);
        $this->disk->put(self::MODULE, $contents);
        $card = $this->card('operation.constraints');
        $result = $this->publication->prepare($card['id'], $card['reviewRevision'], $before, self::AFTER);
        self::assertSame(realpath($this->disk->path(self::MODULE)), $result['path']);
        self::assertSame($contents, $this->disk->get(self::MODULE));
        self::assertSame($contents, $result['contents']);
        $literal = json_encode(self::AFTER, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        self::assertSame(str_replace('"SUBSTITUIR"', $literal, $json), $result['replacement']);
        self::assertSame('operation', $result['module']);
        self::assertSame($module['version'], $result['version']);
        self::assertNotSame($card['reviewRevision'], $result['nextRevision']);

        $this->disk->put(self::MODULE, $result['replacement']);
        $next = $this->reviews->resolve($card['id'], $result['nextRevision']);
        self::assertSame(self::AFTER, json_decode($next['resources'][0]['content'], true)['question']);
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare($card['id'], $card['reviewRevision'], $before, self::AFTER);
    }

    public function test_modulo_corporativo_fora_da_arvore_de_dimensoes_tambem_tem_origem_valida(): void
    {
        $card = $this->card('product.purpose');
        $prepared = $this->publication->prepare($card['id'], $card['reviewRevision'], $card['question'], self::AFTER);
        self::assertSame(realpath($this->disk->path('cards/product.json')), $prepared['path']);
    }

    #[TestWith([''])]
    #[TestWith(["\t \n"])]
    #[TestWith(["Nova\0pergunta?"])]
    #[TestWith(["\xff"])]
    #[TestWith([null])]
    public function test_rejeita_pergunta_invalida_ou_identica(?string $question): void
    {
        $card = $this->card();
        try {
            $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], $question ?? ' '.$card['question']);
            self::fail('A pergunta deveria ser rejeitada.');
        } catch (HttpException $error) {
            self::assertSame(422, $error->getStatusCode());
        }
    }

    #[TestWith(['operation.authority'])]
    #[TestWith(['../cards/operation.json'])]
    #[TestWith([self::ID])]
    public function test_exige_identificador_corporativo_e_texto_original_exatos(string $id): void
    {
        $card = $this->card();
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare($id, $card['reviewRevision'], 'Outra pergunta?', self::AFTER);
    }

    public function test_alteracao_de_consumidor_exige_nova_comparacao(): void
    {
        $card = $this->card('language.rtl');
        $file = 'templates/desktop-language.json';
        $template = $this->disk->json($file);
        $template['answers']['language.rtl'] = 'Alterado depois da comparação.';
        $this->disk->put($file, json_encode($template));
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare($card['id'], $card['reviewRevision'], $card['question'], self::AFTER);
    }

    public function test_recusa_substituicao_que_viola_o_contrato_mesmo_quando_a_origem_e_valida(): void
    {
        $file = 'schemas/repertoire.schema.json';
        $schema = $this->disk->json($file);
        $schema['$defs']['card']['properties']['question'] = ['type' => 'string', 'pattern' => '^[^@]'];
        $this->disk->put($file, json_encode($schema));
        $card = $this->card();
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], '@Qual canal?');
    }

    public function test_recusa_vinculos_incompletos_mesmo_sem_alterar_a_pergunta(): void
    {
        $card = $this->card();
        $file = 'repertoires/discovery-briefing.json';
        $work = $this->disk->json($file);
        foreach ($work['bindings'] as $i => $binding) {
            unset($work['bindings'][$i]['targets']['operation.constraints']);
        }
        $this->disk->put($file, json_encode($work));
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
    }

    public function test_recusa_identificadores_ambiguos(): void
    {
        $card = $this->card();
        $module = $this->disk->json(self::MODULE);
        $module['cards'][] = $module['cards'][0];
        $this->disk->put(self::MODULE, json_encode($module));
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
    }

    public function test_chave_json_duplicada_com_escape_nao_pode_ser_silenciosamente_sobrescrita(): void
    {
        $card = $this->card();
        $contents = str_replace('"question":', '"que\u0073tion":"Primeira?", "question":', $this->disk->get(self::MODULE));
        $this->disk->put(self::MODULE, $contents);
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
    }

    public function test_indice_ilegivel_invalida_a_comparacao_sem_expor_o_caminho(): void
    {
        $card = $this->card();
        $this->disk->put('knowledge.json', '{');
        try {
            $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
            self::fail('A comparação precisa de uma origem legível.');
        } catch (CardReviewChanged $error) {
            self::assertSame(409, $error->getStatusCode());
            self::assertStringNotContainsString($this->disk->path(''), $error->getMessage());
        }
    }

    public function test_recusa_arquivo_com_mais_de_um_link_fisico(): void
    {
        $card = $this->card();
        self::assertTrue(link($this->disk->path(self::MODULE), $this->disk->path('outro.json')));
        $this->expectException(CardReviewChanged::class);
        $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
    }

    public function test_recusa_pasta_de_modulos_redirecionada(): void
    {
        $card = $this->card();
        $folder = $this->disk->path('cards');
        $target = $this->disk->path('outra-pasta');
        self::assertTrue(rename($folder, $target));
        if (PHP_OS_FAMILY === 'Windows') {
            (new Process(['powershell.exe', '-NoProfile', '-NonInteractive', '-Command',
                'New-Item -ItemType Junction -Path $env:MH_LINK -Target $env:MH_TARGET -ErrorAction Stop | Out-Null',
            ], env: ['MH_LINK' => $folder, 'MH_TARGET' => $target]))->mustRun();
        } else {
            self::assertTrue(symlink($target, $folder));
        }
        try {
            $this->expectException(CardReviewChanged::class);
            $this->publication->prepare(self::ID, $card['reviewRevision'], $card['question'], self::AFTER);
        } finally {
            PHP_OS_FAMILY === 'Windows' ? rmdir($folder) : unlink($folder);
        }
    }
}
