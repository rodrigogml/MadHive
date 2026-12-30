<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardModuleWriter;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

final class CardModuleWriterTest extends TestCase
{
    private FilesystemAdapter $disk;

    private CardModuleWriter $writer;

    private array $plan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = Storage::fake('module-writer-'.getmypid());
        $this->disk->put('module.json', 'original');
        $this->writer = new CardModuleWriter;
        $this->plan = [
            'path' => realpath($this->disk->path('module.json')),
            'contents' => 'original', 'replacement' => 'nova pergunta',
        ];
    }

    public function test_confere_resultado_e_remove_temporarios(): void
    {
        $this->writer->replace($this->plan, function () {
            self::assertSame('nova pergunta', $this->disk->get('module.json'));
        });
        self::assertSame('nova pergunta', $this->disk->get('module.json'));
        $this->onlyModule();
    }

    public function test_preserva_todo_o_modulo_se_outro_cartao_mudar_entre_preparo_e_troca(): void
    {
        $this->disk->put('module.json', 'edição externa');
        try {
            $this->writer->replace($this->plan, fn () => self::fail('Não deveria trocar o arquivo.'));
            self::fail('Esperado conflito com a edição externa.');
        } catch (CardReviewChanged) {
            self::assertSame('edição externa', $this->disk->get('module.json'));
            $this->onlyModule();
        }
    }

    public function test_restaura_o_original_se_a_verificacao_apos_a_troca_falhar(): void
    {
        try {
            $this->writer->replace($this->plan, fn () => throw new RuntimeException('Vínculo removido.'));
            self::fail('Esperada falha de conferência.');
        } catch (RuntimeException $exception) {
            self::assertSame('Vínculo removido.', $exception->getMessage());
            self::assertSame('original', $this->disk->get('module.json'));
            $this->onlyModule();
        }
    }

    public function test_nao_reverte_uma_edicao_externa_posterior(): void
    {
        try {
            $this->writer->replace($this->plan, function () {
                $this->disk->put('module.json', 'edição posterior');
                throw new RuntimeException('A revisão já mudou.');
            });
            self::fail('Esperado conflito ao restaurar.');
        } catch (CardReviewChanged) {
            self::assertSame('edição posterior', $this->disk->get('module.json'));
            $this->onlyModule();
        }
    }

    public function test_falha_na_criacao_do_temporario_nao_expoe_o_caminho(): void
    {
        $this->plan['path'] = $this->disk->path('inexistente/module.json');
        try {
            $this->writer->replace($this->plan, fn () => self::fail('A pasta não existe.'));
            self::fail('Esperada falha de armazenamento.');
        } catch (HttpException $exception) {
            self::assertSame(503, $exception->getStatusCode());
            self::assertStringNotContainsString($this->disk->path(''), $exception->getMessage());
            $this->onlyModule();
        }
    }

    public function test_publicacoes_concorrentes_falham_sem_bloquear_a_proxima_tentativa(): void
    {
        try {
            $this->writer->exclusive(fn () => (new CardModuleWriter)->exclusive(fn () => self::fail('Escrita concorrente.')));
            self::fail('Esperado conflito de publicação.');
        } catch (HttpException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }
        self::assertSame(['ok'], $this->writer->exclusive(fn () => ['ok']));
    }

    private function onlyModule(): void
    {
        self::assertSame(['module.json'], array_values(array_diff(scandir($this->disk->path('')), ['.', '..'])));
    }
}
