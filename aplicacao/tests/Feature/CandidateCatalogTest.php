<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Briefing\Service\DiscoveryRepertoire;
use App\Knowledge\Service\KnowledgeCatalog;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use MadHive\KnowledgeLab\CandidateCatalog;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/CandidateCatalog.php';

final class CandidateCatalogTest extends TestCase
{
    private const ROOT = __DIR__.'/../../../definitions';

    private const CARD = 'engineering.quality';

    private const QUESTION = 'Como reconhecer um resultado satisfatório?';

    private static function cards(string $root = self::ROOT): array
    {
        $catalog = (new KnowledgeCatalog($root))->read();
        self::assertSame([], $catalog['warnings']);

        return array_column(array_merge(...array_column($catalog['modules'], 'cards')), null, 'id');
    }

    public function test_repertorio_usa_a_candidata_sem_mudar_a_base_e_a_operacao_pode_devolver_o_recorte(): void
    {
        $before = self::cards();
        $original = $before[self::CARD];
        $changes = [
            'question' => self::QUESTION, 'intent' => 'Distinguir recebimento e execução.',
            'probes' => ['É suficiente receber o protocolo?', 'O que confirma a conclusão?'],
            'sufficiency' => ['sufficient' => 'Indica o evento esperado.', 'insufficient' => 'Falta definir o critério.'],
            'recommendation' => 'Use um exemplo do cliente.',
        ];
        $expected = $before;
        $expected[self::CARD] = array_replace($original, $changes);
        $copy = null;
        $result = (new CandidateCatalog)->evaluate(self::CARD, $original, $changes, function (string $root) use (&$copy, $before, $expected) {
            $copy = $root;
            self::assertNotSame(realpath(self::ROOT), realpath($root));
            self::assertSame($before, self::cards());
            self::assertSame($expected, self::cards($root));

            return (new DiscoveryRepertoire($root))->opening('Quero enviar um pedido.', [self::CARD]);
        });

        self::assertDirectoryDoesNotExist($copy);
        self::assertSame(self::QUESTION, $result['cards'][0]['question']);
        self::assertSame($changes['probes'], $result['cards'][0]['probes']);
        self::assertSame($before, self::cards());
    }

    public function test_falha_da_operacao_descarta_a_copia_e_preserva_a_excecao_original(): void
    {
        $original = self::cards()[self::CARD];
        $copy = null;
        $failure = new RuntimeException('Ensaio interrompido.');
        try {
            (new CandidateCatalog)->evaluate(self::CARD, $original, ['question' => self::QUESTION], function (string $root) use (&$copy, $failure) {
                $copy = $root;
                throw $failure;
            });
            self::fail('A falha da operação deveria chegar ao chamador.');
        } catch (RuntimeException $exception) {
            self::assertSame($failure, $exception);
        }
        self::assertDirectoryDoesNotExist($copy);
        self::assertSame($original, self::cards()[self::CARD]);
    }

    #[TestWith([[]])]
    #[TestWith([['id' => 'engineering.context']])]
    #[TestWith([['question' => self::QUESTION, 'choices' => []]])]
    #[TestWith([['question' => null]])]
    #[TestWith([['question' => "Inválida\0?"]])]
    #[TestWith([['intent' => '   ']])]
    #[TestWith([['recommendation' => false]])]
    #[TestWith([['probes' => 'Uma pergunta?']])]
    #[TestWith([['probes' => [['question' => 'Aninhada?']]]])]
    #[TestWith([['sufficiency' => ['sufficient' => 'Válido', 'insufficient' => 1]]])]
    public function test_rejeita_campos_nao_editoriais_e_textos_invalidos(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new CandidateCatalog)->evaluate(self::CARD, self::cards()[self::CARD], $changes, self::fail(...));
    }

    public function test_rejeita_substituicao_identica(): void
    {
        $original = self::cards()[self::CARD];
        $this->expectException(InvalidArgumentException::class);
        (new CandidateCatalog)->evaluate(self::CARD, $original, ['question' => $original['question']], self::fail(...));
    }

    #[TestWith([['probes' => []]])]
    #[TestWith([['probes' => ['Pergunta?', 'Pergunta?']]])]
    #[TestWith([['probes' => ['primeira' => 'Pergunta?']]])]
    #[TestWith([['sufficiency' => ['sufficient' => 'Falta o contraponto.']]])]
    #[TestWith([['sufficiency' => ['sufficient' => 'Sim', 'insufficient' => 'Não', 'unknown' => 'Talvez']]])]
    public function test_schema_do_modulo_valida_o_cartao_resultante(array $changes): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('repertoire.schema.json');
        (new CandidateCatalog)->evaluate(self::CARD, self::cards()[self::CARD], $changes, self::fail(...));
    }

    public function test_mudanca_em_outro_campo_da_origem_invalida_a_proposta(): void
    {
        $original = self::cards()[self::CARD];
        $original['intent'] = 'Intenção anterior.';
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('original mudou');
        (new CandidateCatalog)->evaluate(self::CARD, $original, ['question' => self::QUESTION], self::fail(...));
    }

    public function test_id_inexistente_nao_vira_caminho_de_arquivo(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('não existe');
        (new CandidateCatalog)->evaluate('../engineering', self::cards()[self::CARD], ['question' => self::QUESTION], self::fail(...));
    }

    #[TestWith([''])]
    #[TestWith([self::ROOT.'/inexistente'])]
    #[TestWith([self::ROOT.'/cards'])]
    public function test_raiz_indisponivel_nao_recai_na_base_ativa(string $root): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('indisponível');
        (new CandidateCatalog($root))->evaluate(self::CARD, self::cards()[self::CARD], ['question' => self::QUESTION], self::fail(...));
    }

    public function test_alerta_em_outro_modulo_impede_o_ensaio_mesmo_com_o_cartao_valido(): void
    {
        $filesystem = new Filesystem;
        $root = sys_get_temp_dir().'/mh-catalog-test-'.bin2hex(random_bytes(12));
        try {
            self::assertTrue($filesystem->copyDirectory(self::ROOT, $root));
            file_put_contents($root.'/cards/invalid.json', '{}');
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('alertas');
            (new CandidateCatalog($root))->evaluate(self::CARD, self::cards()[self::CARD], ['question' => self::QUESTION], self::fail(...));
        } finally {
            $filesystem->deleteDirectory($root);
        }
    }
}
