<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\DefinitionFiles;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class MatrixAnswerTest extends TestCase
{
    private const ROOT = __DIR__.'/../../../definitions';

    private const FILE = 'cards/vision.project-purpose.json';

    private object $card;

    private object $value;

    protected function setUp(): void
    {
        $this->card = json_decode(file_get_contents(self::ROOT.'/'.self::FILE), flags: JSON_THROW_ON_ERROR);
        unset($this->card->sufficiency->examples);
        $this->card->answer = json_decode('{
            "type": "matrix",
            "dimensions": [
                {"id":"channel","title":"Canal","type":"string"},
                {"id":"device","title":"Dispositivo","type":"string"},
                {"id":"platform","title":"Plataforma","type":"string"}
            ],
            "cell": {"type":"boolean"}
        }', flags: JSON_THROW_ON_ERROR);
        $this->value = json_decode('{
            "type": "matrix",
            "dimensions": [
                {"id":"channel","title":"Canal","values":["Desktop","TUI"]},
                {"id":"device","title":"Dispositivo","values":["Computador"]},
                {"id":"platform","title":"Plataforma","values":["Windows","Linux","macOS"]}
            ],
            "cells": [[[true,true,null]],[[false,true,false]]]
        }', flags: JSON_THROW_ON_ERROR);
    }

    private function parseCard(): array
    {
        return (new DefinitionFiles(self::ROOT))->parse(self::FILE, 'card', json_encode($this->card, JSON_THROW_ON_ERROR));
    }

    private function accepts(mixed $value): bool
    {
        $schema = CardAnswerSchema::forValue($this->card->answer, $value);

        return (new Validator)->validate($value, $schema)->isValid();
    }

    public function test_exemplos_documentados_da_calculadora_preservam_o_contrato(): void
    {
        $file = __DIR__.'/../../../docs/repertorios/exemplos/calculadora.matriz.json';
        $card = (new DefinitionFiles(self::ROOT))->parse('cards/interaction.channels.json', 'card', file_get_contents($file));
        $validator = new Validator;
        foreach ($card['sufficiency']['examples'] as $example) {
            $value = $example['answer'];
            $schema = CardAnswerSchema::forValue($card['answer'], $value);
            self::assertTrue($validator->validate($value, $schema)->isValid());
            $value->dimensions[0]->values[0] = '  ';
            self::assertFalse($validator->validate($value, $schema)->isValid());
        }
    }

    public function test_matriz_densa_preserva_a_diferenca_entre_resposta_negativa_e_pendencia(): void
    {
        $answer = $this->parseCard()['answer'];
        self::assertSame('matrix', $answer['type']);
        self::assertTrue($this->accepts($this->value));
        self::assertEquals(CardAnswerSchema::forValue($this->card->answer, $this->value),
            CardAnswerSchema::forValue($answer, $this->value));
        self::assertFalse($this->value->cells[1][0][0]);
        self::assertNull($this->value->cells[0][0][2]);
        $this->value->cells[1][0][0] = 'false';
        self::assertFalse($this->accepts($this->value));
    }

    public function test_titulos_da_matriz_e_da_celula_nao_substituem_os_titulos_dos_eixos(): void
    {
        $this->card->answer->title = 'Plataformas por canal';
        $this->card->answer->cell->title = 'Suporte';
        $schema = CardAnswerSchema::forValue($this->parseCard()['answer'], $this->value);
        self::assertSame('Plataformas por canal', $schema->title);
        self::assertSame('Suporte', $schema->properties->cells->items->items->items->anyOf[0]->title);
        self::assertTrue((new Validator)->validate($this->value, $schema)->isValid());

        unset($this->card->answer->dimensions[0]->title);
        $this->expectException(UnexpectedValueException::class);
        $this->parseCard();
    }

    #[TestWith(['title', ' '])]
    #[TestWith(['cell.title', null])]
    #[TestWith(['dimensions', []])]
    #[TestWith(['dimensions', [['id' => 'channel', 'title' => 'Canal', 'type' => 'string']]])]
    #[TestWith(['dimensions.1.id', 'channel'])]
    #[TestWith(['dimensions.0.title', ' '])]
    #[TestWith(['dimensions.0.type', 'object'])]
    #[TestWith(['cell', ['type' => 'matrix']])]
    #[TestWith(['cell', null])]
    #[TestWith(['default', false])]
    public function test_definicao_invalida_e_recusada_na_leitura_do_cartao(string $path, mixed $replacement): void
    {
        data_set($this->card->answer, $path, $replacement);
        $this->expectException(UnexpectedValueException::class);
        $this->parseCard();
    }

    public function test_ordem_e_identidade_dos_eixos_devem_coincidir_com_a_definicao(): void
    {
        [$channel, $device, $platform] = $this->value->dimensions;
        foreach ([[$channel, $device], [$device, $channel, $platform], [$channel, $channel, $platform],
            [$channel, $device, $platform, $channel]] as $axes) {
            $this->value->dimensions = $axes;
            self::assertFalse($this->accepts($this->value), json_encode($axes));
        }
    }

    public function test_valores_dos_eixos_sao_obrigatorios_unicos_e_tipados(): void
    {
        $platform = $this->value->dimensions[2];
        unset($platform->values);
        self::assertFalse($this->accepts($this->value));
        foreach ([[], null, 'Linux', ['Windows', 'Linux', 'Linux'], ['Windows', 'Linux', 1], ['Windows', 'Linux', null]] as $values) {
            $platform->values = $values;
            self::assertFalse($this->accepts($this->value), json_encode($values));
        }
    }

    public function test_todos_os_niveis_respeitam_o_tamanho_dos_eixos_sem_celulas_omitidas(): void
    {
        foreach ([
            null, [], [[[true, true, false]]],
            [[[true, true, false]], [[true, false]]],
            [[[true, true, false]], [[true, false, null, false]]],
            [[[true, true, false]], [[true, false, false], [false, false, false]]],
            [[[true, true, false]], null],
            [[true, true, false], [false, true, false]],
            [[[0, 0, 0], true], [[1, 0, 1], true]],
        ] as $cells) {
            $this->value->cells = $cells;
            self::assertFalse($this->accepts($this->value), json_encode($cells));
        }
    }

    public function test_resposta_nao_admite_valor_padrao_ou_ausencia_de_campos(): void
    {
        self::assertFalse($this->accepts(null));
        $this->value->default = false;
        self::assertFalse($this->accepts($this->value));
        unset($this->value->default);
        foreach (['type', 'dimensions', 'cells'] as $field) {
            $incomplete = clone $this->value;
            unset($incomplete->$field);
            self::assertFalse($this->accepts($incomplete), $field);
        }
    }

    public function test_duas_dimensoes_com_celulas_estruturadas(): void
    {
        array_pop($this->card->answer->dimensions);
        array_pop($this->value->dimensions);
        $this->card->answer->cell = json_decode('{
            "type":"object", "required":["coverage"], "additionalProperties":false,
            "properties":{"coverage":{"type":"string","enum":["mvp","later"]}}
        }', flags: JSON_THROW_ON_ERROR);
        $this->value->cells = [[(object) ['coverage' => 'mvp']], [null]];
        self::assertSame('object', $this->parseCard()['answer']['cell']['type']);
        self::assertTrue($this->accepts($this->value));
        $this->value->cells[0][0]->coverage = 'other';
        self::assertFalse($this->accepts($this->value));
    }

    public function test_quatro_dimensoes_com_tipos_independentes(): void
    {
        $this->card->answer->dimensions = json_decode('[
            {"id":"product","title":"Produto","type":"string"},
            {"id":"year","title":"Ano","type":"integer"},
            {"id":"tax","title":"Taxa","type":"number"},
            {"id":"active","title":"Ativo","type":"boolean"}
        ]', flags: JSON_THROW_ON_ERROR);
        $this->value->dimensions = json_decode('[
            {"id":"product","title":"Produto","values":["A"]},
            {"id":"year","title":"Ano","values":[2026]},
            {"id":"tax","title":"Taxa","values":[0.5]},
            {"id":"active","title":"Ativo","values":[true,false]}
        ]', flags: JSON_THROW_ON_ERROR);
        $this->value->cells = [[[[true, false]]]];
        self::assertCount(4, $this->parseCard()['answer']['dimensions']);
        self::assertTrue($this->accepts($this->value));
        $this->value->dimensions[1]->values = [2026.5];
        self::assertFalse($this->accepts($this->value));
    }

    public function test_formatos_nativos_conservam_seus_schemas(): void
    {
        foreach (['{"type":"string"}', '{"type":"boolean"}', '{"oneOf":[{"type":"integer"},{"type":"string"}]}'] as $json) {
            $answer = json_decode($json, flags: JSON_THROW_ON_ERROR);
            self::assertEquals($answer, CardAnswerSchema::forValue($answer, null));
        }
    }
}
