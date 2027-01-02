<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ArchitecturalBoundariesTest extends TestCase
{
    private const ID = 'technology.architectural-boundaries';

    public function test_only_the_constitution_includes_the_conditional_boundaries_in_technical_context(): void
    {
        $this->actingAs(new User);
        $url = '/api/knowledge/navigation';
        $briefing = $this->getJson("$url?stage=briefing")->assertOk()->json();
        $constitution = $this->getJson("$url?stage=constitution")->assertOk()->assertJsonPath('warnings', [])->json();
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['technical-context'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertSame('constitution', $position['stage']);
        self::assertTrue($position['conditions']['requiredWhen']);
        self::assertCount(2, $position['conditions']['applicableWhen']);
        self::assertEqualsCanonicalizing([
            'scope.functional-scope', 'constraints.technical', 'vision.product-principles',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        foreach ([...$position['dependsOn'], 'interaction.channels', 'technology.integrations'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_examples_distinguish_independence_from_consistency_and_allow_confirmed_absence(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $evaluations = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasBoundaries, isset($answer->boundaries), $example['reason']);
            }
            $evaluations[$answer->boundaries[0]->owner ?? 'absence'][] = $example['evaluation'];
        }
        self::assertSame(['sufficient'], $evaluations['Cálculo financeiro']);
        self::assertSame(['insufficient'], $evaluations['Calculadora financeira']);
        self::assertSame(['sufficient'], $evaluations['absence']);
        self::assertEqualsCanonicalizing(['sufficient', 'insufficient'], $evaluations['Pagamentos']);
    }

    public function test_payment_examples_change_only_the_exception_and_keep_confirmation_with_payments(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $cases = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            foreach ($example['answer']->boundaries ?? [] as $item) {
                if ($item->owner === 'Pagamentos') {
                    $cases[$example['evaluation']] = (array) $item;
                }
            }
        }

        $valid = $cases['sufficient'];
        $vague = $cases['insufficient'];
        self::assertStringContainsString('Pagamentos manuais autorizados podem ser registrados pela administração', $valid['exceptions']);
        self::assertStringContainsString('confirmação continua exclusiva da área de Pagamentos', $valid['exceptions']);
        self::assertStringContainsString('em casos especiais', $vague['exceptions']);
        unset($valid['exceptions'], $vague['exceptions']);
        self::assertSame($valid, $vague);
    }

    public function test_multiple_distinct_limits_are_accepted_with_optional_exceptions_and_non_blank_fields(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = [
            'owner' => 'Estoque', 'responsibility' => 'Efetivar movimentações.',
            'boundary' => 'Vendas solicita reservas sem alterar o saldo.', 'rationale' => 'Evitar reservas duplicadas.',
        ];
        $other = [
            'owner' => 'Cobrança', 'responsibility' => 'Registrar recebimentos.',
            'boundary' => 'Somente Cobrança registra os pagamentos.', 'rationale' => 'Evitar divergências.',
            'exceptions' => 'A administração pode registrar pagamentos manuais autorizados.',
        ];
        $answer = static fn (array ...$rows): object => (object) [
            'hasBoundaries' => true, 'boundaries' => array_map(static fn (array $row) => (object) $row, $rows),
        ];
        self::assertTrue($validator->validate($answer($row, $other), $schema)->isValid());
        $invalid = [
            null, (object) [], (object) ['hasBoundaries' => 'false'], (object) ['hasBoundaries' => null],
            (object) ['hasBoundaries' => false, 'extra' => 1], $answer(), $answer($row, $row),
            $answer(['extra' => 'x'] + $row),
        ];
        foreach (array_keys($row) as $field) {
            $invalid[] = $answer(array_diff_key($row, [$field => true]));
        }
        foreach (array_keys($other) as $field) {
            $invalid[] = $answer([$field => " \t"] + $other);
            $invalid[] = $answer([$field => null] + $other);
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
