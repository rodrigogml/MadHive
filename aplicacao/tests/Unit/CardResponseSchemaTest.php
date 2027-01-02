<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CardResponseSchemaTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    private const HEADER = [
        'id' => 'vision.project-purpose',
        'version' => 1,
        'title' => 'Função ou propósito do projeto',
        'origin' => 'explicit',
    ];

    private object $schema;

    private Validator $validator;

    protected function setUp(): void
    {
        $json = file_get_contents(self::ROOT.'/definitions/schemas/card-response.schema.json');
        $this->schema = json_decode($json, flags: JSON_THROW_ON_ERROR);
        $this->validator = new Validator;
    }

    private function accepts(array $fields): bool
    {
        return $this->validator->validate((object) $fields, $this->schema)->isValid();
    }

    #[TestWith(['draft', true])]
    #[TestWith(['incomplete', false])]
    #[TestWith(['complete', false])]
    public function test_combinacoes_de_resposta_e_observacao_por_estado(string $status, bool $allowsNotesOnly): void
    {
        $header = self::HEADER + ['status' => $status];
        $answer = ['answer' => 'Calculadora financeira para bancários compararem propostas de crédito.'];
        $notes = ['notes' => 'O cliente vai confirmar os detalhes.'];

        self::assertFalse($this->accepts($header));
        self::assertSame($allowsNotesOnly, $this->accepts($header + $notes));
        self::assertTrue($this->accepts($header + $answer));
        self::assertTrue($this->accepts($header + $answer + $notes));
    }

    public function test_rascunho_com_apenas_observacao_exige_identificacao_estado_e_origem_unica(): void
    {
        $draft = self::HEADER + ['status' => 'draft', 'notes' => 'Aguardando confirmação.'];
        foreach (['id', 'version', 'title', 'status', 'origin'] as $key) {
            $partial = $draft;
            unset($partial[$key]);
            self::assertFalse($this->accepts($partial), $key);
        }
        foreach (['explicit', 'inferred', 'template'] as $origin) {
            self::assertTrue($this->accepts(['origin' => $origin] + $draft));
        }
        foreach ([null, 'other', ['explicit', 'template']] as $origin) {
            self::assertFalse($this->accepts(['origin' => $origin] + $draft));
        }
    }

    public function test_identificacao_e_estado_nao_admitem_valores_invalidos_ou_dados_da_navegacao(): void
    {
        $file = self::HEADER + ['status' => 'complete', 'answer' => 'Calculadora financeira.'];
        foreach ([
            'id' => ['../id', 'con.test', 'A', str_repeat('x', 251)],
            'title' => [null, " \t"],
            'version' => [0, -1, 1.5, '1'],
            'status' => ['ignored', 'completed', null],
            'stage' => ['briefing'],
        ] as $field => $invalid) {
            foreach ($invalid as $value) {
                self::assertFalse($this->accepts([$field => $value] + $file), $field);
            }
        }
    }

    public function test_valor_da_resposta_preserva_negativas_zero_e_dados_parciais(): void
    {
        $draft = self::HEADER + ['status' => 'draft'];
        foreach ([false, 0, 0.5, 'Texto', ['web'], (object) ['cells' => [[false, null]]]] as $value) {
            self::assertTrue($this->accepts($draft + ['answer' => $value]));
        }
        foreach ([null, '', " \n"] as $empty) {
            self::assertFalse($this->accepts($draft + ['answer' => $empty]));
            self::assertFalse($this->accepts($draft + ['notes' => $empty]));
        }
        foreach ([false, 0, []] as $value) {
            self::assertFalse($this->accepts($draft + ['notes' => $value]));
        }
    }

    public function test_exemplos_documentados_respeitam_o_contrato_e_o_formato_dos_cartoes_concluidos(): void
    {
        $doc = file_get_contents(self::ROOT.'/docs/discovery/rascunhos-de-respostas.md');
        preg_match_all('/```json\R(.*?)\R```/s', $doc, $matches);
        self::assertNotEmpty($matches[1]);
        $cards = array_column((new NavigationCatalog)->read()['cards'], null, 'id');
        foreach ($matches[1] as $json) {
            $file = json_decode($json, flags: JSON_THROW_ON_ERROR);
            self::assertTrue($this->validator->validate($file, $this->schema)->isValid(), $json);
            $card = $cards[$file->id];
            self::assertSame($card['version'], $file->version);
            self::assertSame($card['title'], $file->title);
            if ($file->status === 'complete') {
                $format = CardAnswerSchema::forValue($card['answer'], $file->answer);
                self::assertTrue($this->validator->validate($file->answer, $format)->isValid(), $file->id);
            }
        }
    }
}
