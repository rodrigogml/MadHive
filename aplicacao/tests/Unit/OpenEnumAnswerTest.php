<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Service\CardAnswerSchema;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class OpenEnumAnswerTest extends TestCase
{
    private const ROOT = __DIR__.'/../../../definitions';

    private Validator $validator;

    private object $card;

    private object $cardSchema;

    private object $enumeration;

    protected function setUp(): void
    {
        $this->validator = new Validator;
        $this->cardSchema = json_decode(file_get_contents(self::ROOT.'/schemas/card.schema.json'), flags: JSON_THROW_ON_ERROR);
        $this->card = json_decode(file_get_contents(self::ROOT.'/cards/vision.project-purpose.json'), flags: JSON_THROW_ON_ERROR);
        $this->enumeration = (object) [
            'id' => 'interaction.channels', 'title' => 'Canais', 'version' => 1,
            'values' => (object) ['cli' => 'Linha de comando', 'web' => 'Web', 'terminal-v2' => 'Terminal'],
        ];
        $this->card->answer = (object) ['type' => 'string', 'openEnum' => $this->enumeration->values];
    }

    private function accepts(mixed $value): bool
    {
        return $this->validator->validate($value, CardAnswerSchema::forValue($this->card->answer, $value))->isValid();
    }

    public function test_mapa_local_e_externo_exigem_codigos_portateis_e_titulos_preenchidos(): void
    {
        $schema = json_decode(file_get_contents(self::ROOT.'/schemas/enumeration.schema.json'), flags: JSON_THROW_ON_ERROR);
        self::assertTrue($this->validator->validate($this->enumeration, $schema)->isValid());
        self::assertTrue($this->validator->validate($this->card, $this->cardSchema)->isValid());
        foreach ([[], (object) [], null, false, ['Web'], (object) ['cli' => ' '], (object) ['cli' => 4],
            (object) ['CLI' => 'Terminal'], (object) ['web.' => 'Site'], (object) ['a--b' => 'App'],
            (object) ["code\n" => 'Inválido'], (object) ['' => 'Vazio']] as $invalid) {
            $this->enumeration->values = $invalid;
            $this->card->answer->openEnum = $invalid;
            self::assertFalse($this->validator->validate($this->enumeration, $schema)->isValid(), json_encode($invalid));
            self::assertFalse($this->validator->validate($this->card, $this->cardSchema)->isValid(), json_encode($invalid));
        }
    }

    public function test_referencias_usam_as_mesmas_restricoes_de_id_do_cartao(): void
    {
        $schema = json_decode(file_get_contents(self::ROOT.'/schemas/enumeration.schema.json'), flags: JSON_THROW_ON_ERROR);
        $this->card->answer->openEnum = $this->enumeration->id;
        self::assertTrue($this->validator->validate($this->card, $this->cardSchema)->isValid());
        foreach (['..', '../other', 'aux.id', 'con', 'lpt1', 'A', 'a b', str_repeat('a', 251)] as $invalid) {
            $this->enumeration->id = $this->card->answer->openEnum = $invalid;
            self::assertFalse($this->validator->validate($this->enumeration, $schema)->isValid());
            self::assertFalse($this->validator->validate($this->card, $this->cardSchema)->isValid());
        }
    }

    public function test_enumeracao_externa_exige_versao_titulo_e_objeto_fechado(): void
    {
        $schema = json_decode(file_get_contents(self::ROOT.'/schemas/enumeration.schema.json'), flags: JSON_THROW_ON_ERROR);
        foreach (['version', 'id', 'title', 'values'] as $field) {
            $partial = clone $this->enumeration;
            unset($partial->$field);
            self::assertFalse($this->validator->validate($partial, $schema)->isValid());
        }
        foreach ([['version' => '1'], ['version' => 0], ['version' => 1.5], ['title' => ' '], ['extra' => true]] as $change) {
            $invalid = (object) ($change + (array) $this->enumeration);
            self::assertFalse($this->validator->validate($invalid, $schema)->isValid());
        }
    }

    public function test_open_enum_e_exclusiva_de_textos_sem_enum_fechada(): void
    {
        $this->card->answer->enum = ['web'];
        self::assertFalse($this->validator->validate($this->card, $this->cardSchema)->isValid());
        unset($this->card->answer->enum);
        $this->card->answer->type = 'integer';
        self::assertFalse($this->validator->validate($this->card, $this->cardSchema)->isValid());
        $this->card->answer->type = 'string';
        $this->card->answer->openEnum = 'interaction.channels';
        $this->expectException(UnexpectedValueException::class);
        CardAnswerSchema::forValue($this->card->answer, 'web');
    }

    public function test_resposta_aceita_codigo_ou_outro_texto_explicito(): void
    {
        $this->card->answer->description = 'Canal principal';
        $before = json_encode($this->card->answer);
        self::assertTrue($this->accepts('cli'));
        self::assertTrue($this->accepts((object) ['other' => 'Interface neural']));
        foreach (['CLI', 'Linha de comando', 'Desconhecido', '', null, 1, true, [], (object) [],
            (object) ['other' => '  '], (object) ['other' => 1], (object) ['other' => 'Outro', 'extra' => 1]] as $invalid) {
            self::assertFalse($this->accepts($invalid), json_encode($invalid));
        }
        self::assertSame($before, json_encode($this->card->answer));
        $this->card->answer->minLength = 5;
        self::assertTrue($this->accepts('cli'));
        self::assertFalse($this->accepts((object) ['other' => 'abc']));
    }

    public function test_lista_objeto_e_alternativas_preservam_as_regras_aninhadas(): void
    {
        $this->card->answer = (object) [
            'type' => 'object',
            'additionalProperties' => false,
            'properties' => (object) ['channels' => (object) [
                'type' => 'array', 'items' => (object) [
                    'oneOf' => [$this->card->answer, (object) ['type' => 'boolean']],
                ],
            ]],
        ];
        self::assertTrue($this->validator->validate($this->card, $this->cardSchema)->isValid());
        $before = json_encode($this->card->answer);
        self::assertTrue($this->accepts((object) ['channels' => ['web', false, (object) ['other' => 'Canal especial']]]));
        self::assertFalse($this->accepts((object) ['channels' => ['Canal especial']]));
        self::assertSame($before, json_encode($this->card->answer));
    }

    public function test_eixo_exige_somente_os_titulos_dos_codigos_utilizados(): void
    {
        $this->card->answer = (object) [
            'type' => 'matrix',
            'dimensions' => [
                (object) ['id' => 'channel', 'title' => 'Canal', 'type' => 'string', 'openEnum' => $this->enumeration->values],
                (object) ['id' => 'year', 'title' => 'Ano', 'type' => 'integer'],
            ],
            'cell' => $this->card->answer,
        ];
        self::assertTrue($this->validator->validate($this->card, $this->cardSchema)->isValid());
        $axis = (object) [
            'id' => 'channel', 'title' => 'Canal', 'values' => ['cli', 'web', (object) ['other' => 'Painel']],
            'labels' => (object) ['web' => 'Web', 'cli' => 'Linha de comando'],
        ];
        $value = (object) [
            'type' => 'matrix',
            'dimensions' => [$axis, (object) ['id' => 'year', 'title' => 'Ano', 'values' => [2026]]],
            'cells' => [['web'], [null], [(object) ['other' => 'Painel']]],
        ];
        self::assertTrue($this->accepts($value));
        $answer = json_decode(json_encode($this->card->answer), true);
        self::assertTrue($this->validator->validate($value, CardAnswerSchema::forValue($answer, $value))->isValid());
        $value->cells[0][0] = 'Painel';
        self::assertFalse($this->accepts($value));
        $value->cells[0][0] = 'web';
        unset($axis->labels);
        self::assertFalse($this->accepts($value));
        foreach ([[], null, (object) [], (object) ['web' => 'Web'], (object) ['web' => 'Site', 'cli' => 'Linha de comando'],
            $this->enumeration->values] as $labels) {
            $axis->labels = $labels;
            self::assertFalse($this->accepts($value), json_encode($labels));
        }
        $axis->values = [(object) ['other' => 'Painel']];
        $axis->labels = (object) [];
        $value->cells = [['web']];
        self::assertTrue($this->accepts($value));
        $axis->labels = [];
        self::assertFalse($this->accepts($value));
        $axis->values = ['Painel'];
        $axis->labels = (object) [];
        self::assertFalse($this->accepts($value));
        $axis->values = [(object) ['other' => 'Painel']];
        $value->dimensions[1]->labels = (object) [];
        self::assertFalse($this->accepts($value));
    }
}
