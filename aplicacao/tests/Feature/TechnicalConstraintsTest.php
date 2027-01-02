<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class TechnicalConstraintsTest extends TestCase
{
    private const ID = 'constraints.technical';

    public function test_technical_constraints_are_required_in_the_constitution_after_the_briefing_inputs(): void
    {
        $data = (new NavigationCatalog)->read();
        $dimension = array_column($data['dimensions'], null, 'id')['constraints'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertSame('constitution', $link['stage']);
        self::assertSame(['requiredWhen' => true], $link['conditions']);
        self::assertEqualsCanonicalizing([
            'vision.project-purpose', 'interaction.channels', 'scope.functional-scope', 'constraints.operating-cost',
            'technology.resources', 'technology.integrations',
        ], $link['dependsOn']);
    }

    public function test_examples_have_valid_shapes_and_sufficient_answers_agree_with_the_decision(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $decisions = [];
        foreach ($examples as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasRestrictions, isset($answer->restrictions), $example['reason']);
                $decisions[] = $answer->hasRestrictions;
            }
        }
        self::assertContains(true, $decisions);
        self::assertContains(false, $decisions);
    }

    public function test_update_examples_distinguish_a_specific_exception_from_unspecified_special_cases(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $cases = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            foreach ($example['answer']->restrictions ?? [] as $item) {
                if ($item->scope === 'Atualizações do aplicativo desktop') {
                    self::assertStringContainsString('sem privilégios de administrador', $item->restriction);
                    $cases[$example['evaluation']] = $item->exceptions;
                }
            }
        }
        self::assertStringContainsString('substituição do driver da impressora', $cases['sufficient']);
        self::assertStringContainsString('demais etapas devem funcionar com a conta comum', $cases['sufficient']);
        self::assertStringContainsString('em casos especiais', $cases['insufficient']);
    }

    public function test_decision_is_boolean_and_only_the_declared_fields_are_allowed(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        // A coerência entre a decisão e a tabela é um critério de suficiência.
        self::assertTrue($validator->validate((object) ['hasRestrictions' => true], $schema)->isValid());
        foreach ([
            null, (object) [], (object) ['hasRestrictions' => null], (object) ['hasRestrictions' => 'false'],
            (object) ['hasRestrictions' => false, 'other' => true],
            (object) ['hasRestrictions' => true, 'restrictions' => null],
            (object) ['hasRestrictions' => true, 'restrictions' => []],
        ] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }
    }

    public function test_restrictions_accept_the_three_natures_and_require_non_blank_fields(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = ['scope' => 'Banco de dados', 'nature' => 'required', 'restriction' => 'Usar MySQL.'];
        $rows = [
            (object) $row,
            (object) ['scope' => 'Dados', 'nature' => 'forbidden', 'restriction' => 'Enviar a terceiros.'],
            (object) [
                'scope' => 'Conexões', 'nature' => 'conditional', 'restriction' => 'Exigir VPN.',
                'application' => 'Acesso remoto', 'exceptions' => 'Consultas públicas',
            ],
        ];
        self::assertTrue($validator->validate((object) ['hasRestrictions' => true, 'restrictions' => $rows], $schema)->isValid());

        $invalid = [null, ['nature' => 'preferred'] + $row, ['other' => 'x'] + $row];
        foreach (array_keys($row) as $field) {
            $invalid[] = array_diff_key($row, [$field => true]);
        }
        foreach (['scope', 'nature', 'restriction', 'application', 'exceptions'] as $field) {
            $invalid[] = [$field => ' '] + $row;
            $invalid[] = [$field => null] + $row;
        }
        foreach ($invalid as $entry) {
            $answer = (object) ['hasRestrictions' => true, 'restrictions' => [$entry === null ? null : (object) $entry]];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($entry));
        }
    }
}
