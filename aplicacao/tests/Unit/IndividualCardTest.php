<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\DefinitionFiles;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class IndividualCardTest extends TestCase
{
    private const ROOT = __DIR__.'/../../../definitions';

    private object $card;

    private object $schema;

    private Validator $validator;

    protected function setUp(): void
    {
        $this->card = json_decode(file_get_contents(self::ROOT.'/cards/vision.project-purpose.json'), flags: JSON_THROW_ON_ERROR);
        $this->schema = json_decode(file_get_contents(self::ROOT.'/schemas/card.schema.json'), flags: JSON_THROW_ON_ERROR);
        $this->validator = new Validator;
    }

    public function test_id_portatil_e_nome_do_arquivo(): void
    {
        foreach (['vision.project-purpose', 'console', 'com10', 'lpt1-a', 'app.aux', str_repeat('a', 250)] as $id) {
            self::assertTrue($this->validator->validate((object) (['id' => $id] + (array) $this->card), $this->schema)->isValid(), $id);
        }
        foreach (['con', 'nul', 'prn.a', 'aux.x', 'com1', 'com9.z', 'lpt1', 'lpt9.x.y', 'a.', 'a..b', 'a/b', 'A', "a\n", str_repeat('a', 251)] as $id) {
            self::assertFalse($this->validator->validate((object) (['id' => $id] + (array) $this->card), $this->schema)->isValid(), $id);
        }
        $this->expectException(UnexpectedValueException::class);
        (new DefinitionFiles(self::ROOT))->parse('cards/outro.json', 'card', json_encode($this->card, JSON_THROW_ON_ERROR));
    }

    public function test_resposta_obrigatoria_e_campos_de_interacao_excluidos(): void
    {
        foreach (['question', 'probes', 'choices', 'recommendation'] as $key) {
            $copy = clone $this->card;
            $copy->$key = 'Teste';
            self::assertFalse($this->validator->validate($copy, $this->schema)->isValid());
        }
        foreach ([null, (object) [], (object) ['type' => 'array'], (object) ['type' => 'bool'], (object) ['type' => 'boolean', 'minimum' => 1]] as $answer) {
            $this->card->answer = $answer;
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid());
        }
        unset($this->card->answer);
        self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid());
    }

    public function test_titulos_opcionais_descrevem_os_campos_sem_alterar_os_valores(): void
    {
        $this->card->answer = json_decode('{
            "title":"Eventos", "type":"array",
            "items":{
                "title":"Evento", "type":"object", "additionalProperties":false, "required":["value"],
                "properties":{"value":{"title":"Resultado","oneOf":[
                    {"title":"Contagem","type":"integer","minimum":0},
                    {"title":"Concluído","type":"boolean"}
                ]}}
            }
        }', flags: JSON_THROW_ON_ERROR);
        self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid());
        $schema = CardAnswerSchema::forValue($this->card->answer, null);
        self::assertEquals($this->card->answer, $schema);
        self::assertTrue($this->validator->validate([(object) ['value' => 0], (object) ['value' => false]], $schema)->isValid());
        self::assertFalse($this->validator->validate([(object) ['Resultado' => 0]], $schema)->isValid());
        self::assertFalse($this->validator->validate([(object) ['value' => -1]], $schema)->isValid());

        $value = $this->card->answer->items->properties->value;
        foreach ([null, '', " \t", 1, false] as $title) {
            $value->title = $title;
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid());
        }
        unset($value->title);
        self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid());
    }

    public function test_versao_obrigatoria_e_inteira_independente_do_modulo_anterior(): void
    {
        unset($this->card->version);
        self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid());
        foreach ([null, false, '0.1', '1', 0, -1, 1.5] as $invalid) {
            $this->card->version = $invalid;
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid());
        }

        $this->card->version = 12;
        $files = new DefinitionFiles(self::ROOT);
        $module = $files->parse('cards/vision.project-purpose.json', 'module', json_encode($this->card, JSON_THROW_ON_ERROR));
        self::assertSame(12, $module['cards'][0]['version']);
        self::assertSame('0.1', $module['version']);

        $this->card->version = 1.0;
        $this->expectException(UnexpectedValueException::class);
        $files->parse('cards/vision.project-purpose.json', 'card', json_encode($this->card, JSON_PRESERVE_ZERO_FRACTION));
    }

    public function test_exemplos_opcionais_aceitam_respostas_livres_estruturadas_ou_parciais(): void
    {
        unset($this->card->sufficiency->examples);
        self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid());
        $this->card->sufficiency->examples = [];
        self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid());

        $this->card->sufficiency->examples = [
            (object) ['answer' => 'Para organizar minhas fotos.', 'evaluation' => 'sufficient', 'reason' => 'O uso é pessoal.'],
            (object) ['answer' => (object) ['product' => 'ERP'], 'evaluation' => 'insufficient', 'reason' => 'Falta o público.'],
            (object) ['answer' => null, 'evaluation' => 'insufficient', 'reason' => 'Nenhuma informação.'],
        ];
        self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid());
    }

    public function test_exemplos_exigem_resposta_avaliacao_e_justificativa_sem_campos_extras(): void
    {
        $example = (object) ['answer' => 'ERP', 'evaluation' => 'insufficient', 'reason' => 'Falta o público.'];
        foreach (['answer', 'evaluation', 'reason'] as $field) {
            $partial = clone $example;
            unset($partial->$field);
            $this->card->sufficiency->examples = [$partial];
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid(), $field);
        }
        foreach ([null, $example, [null], ['ERP'], [$example, (object) []]] as $invalid) {
            $this->card->sufficiency->examples = $invalid;
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid(), json_encode($invalid));
        }
        foreach ([['evaluation' => 'partial'], ['reason' => " \n"], ['reason' => 1], ['extra' => true]] as $change) {
            $this->card->sufficiency->examples = [(object) ($change + (array) $example)];
            self::assertFalse($this->validator->validate($this->card, $this->schema)->isValid(), json_encode($change));
        }
    }

    public function test_atores_exigem_papeis_e_atividades_preenchidos_sem_repeticoes(): void
    {
        $card = json_decode(file_get_contents(self::ROOT.'/cards/users.primary-actors.json'), flags: JSON_THROW_ON_ERROR);
        $actor = (object) ['role' => 'Paciente', 'activities' => ['Agendar consulta']];
        $doctor = (object) ['role' => 'Médico', 'activities' => ['Consultar agenda', 'Definir horários']];
        self::assertTrue($this->validator->validate([$actor], $card->answer)->isValid());
        self::assertTrue($this->validator->validate([$actor, $doctor], $card->answer)->isValid());
        foreach ([
            null, [], $actor, [$actor, $actor],
            [(object) ['role' => 'Paciente']],
            [(object) ['activities' => ['Agendar consulta']]],
            [(object) ['role' => ' ', 'activities' => ['Agendar consulta']]],
            [(object) ['role' => 'Paciente', 'activities' => []]],
            [(object) ['role' => 'Paciente', 'activities' => [' ']]],
            [(object) ['role' => 'Paciente', 'activities' => ['Agendar', 'Agendar']]],
            [(object) ['role' => 'Paciente', 'activities' => ['Agendar'], 'extra' => true]],
        ] as $invalid) {
            self::assertFalse($this->validator->validate($invalid, $card->answer)->isValid(), json_encode($invalid));
        }
    }

    public function test_exemplos_de_atores_distinguem_suficiencia_do_formato_da_resposta(): void
    {
        $card = json_decode(file_get_contents(self::ROOT.'/cards/users.primary-actors.json'), flags: JSON_THROW_ON_ERROR);
        $counts = ['sufficient' => 0, 'insufficient' => 0];
        foreach ($card->sufficiency->examples as $example) {
            if ($this->validator->validate($example->answer, $card->answer)->isValid()) {
                $counts[$example->evaluation]++;
            }
        }
        self::assertGreaterThanOrEqual(3, $counts['sufficient']);
        self::assertGreaterThanOrEqual(3, $counts['insufficient']);
    }

    public function test_contrato_e_valores_de_resposta(): void
    {
        $enum = (object) ['type' => 'string', 'enum' => ['linux', 'windows']];
        $other = (object) ['type' => 'object', 'properties' => (object) ['other' => $this->card->answer],
            'required' => ['other'], 'additionalProperties' => false];
        foreach ([
            [$this->card->answer, 'Gestão de fotos', '  '],
            [(object) ['type' => 'boolean'], false, 'false'],
            [(object) ['type' => 'integer', 'minimum' => 1], 3, 0],
            [(object) ['type' => 'number'], 3.5, '3.5'],
            [$enum, 'linux', 'outro'],
            [(object) ['oneOf' => [$enum, $other]], (object) ['other' => 'FreeBSD'], (object) ['other' => '']],
            [(object) ['type' => 'array', 'items' => $enum, 'uniqueItems' => true], ['linux'], ['linux', 'linux']],
            [$other, (object) ['other' => 'macOS'], (object) []],
        ] as [$schema, $valid, $invalid]) {
            $this->card->answer = $schema;
            self::assertTrue($this->validator->validate($this->card, $this->schema)->isValid(), json_encode($schema));
            self::assertTrue($this->validator->validate($valid, $schema)->isValid());
            self::assertFalse($this->validator->validate($invalid, $schema)->isValid());
        }
    }
}
