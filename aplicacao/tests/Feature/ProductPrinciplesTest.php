<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ProductPrinciplesTest extends TestCase
{
    private const ID = 'vision.product-principles';

    public function test_constitution_requires_the_card_and_keeps_priorities_and_technical_constraints_as_references(): void
    {
        $this->actingAs(new User);
        $url = '/api/knowledge/navigation';
        $briefing = $this->getJson("$url?stage=briefing")->assertOk()->json();
        $constitution = $this->getJson("$url?stage=constitution")->assertOk()->assertJsonPath('warnings', [])->json();
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['vision-purpose'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertSame('constitution', $position['stage']);
        self::assertSame(['requiredWhen' => true], $position['conditions']);
        self::assertEqualsCanonicalizing([
            'vision.project-purpose', 'vision.value-proposition', 'scope.functional-scope',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        foreach ([...$position['dependsOn'], 'scope.decision-priorities', 'constraints.technical'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_examples_distinguish_mandatory_rules_recommendations_and_confirmed_absence(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $strengths = [];
        $decisions = [];
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        foreach ($examples as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] !== 'sufficient') {
                continue;
            }
            self::assertSame($answer->hasPrinciples, isset($answer->principles), $example['reason']);
            $decisions[] = $answer->hasPrinciples;
            foreach ($answer->principles ?? [] as $principle) {
                $strengths[] = $principle->strength;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains('required', $strengths);
        self::assertContains('recommended', $strengths);
    }

    public function test_principles_accept_multiple_rules_and_only_exceptions_are_optional_in_a_row(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $rule = [
            'name' => 'Consistência', 'rule' => 'Preservar o total confirmado.', 'strength' => 'required',
            'scope' => 'Pedidos e relatórios', 'rationale' => 'Evitar divergências na cobrança.',
        ];
        $other = [
            'name' => 'Continuidade', 'rule' => 'Preservar o período selecionado.', 'strength' => 'recommended',
            'scope' => 'Relatórios', 'rationale' => 'Facilitar comparações.', 'exceptions' => 'Exercício fechado.',
        ];
        $answer = static fn (array ...$rows): object => (object) [
            'hasPrinciples' => true, 'principles' => array_map(static fn (array $row) => (object) $row, $rows),
        ];
        self::assertTrue($validator->validate($answer($rule, $other), $schema)->isValid());
        $invalid = [
            null, (object) [], (object) ['hasPrinciples' => 'false'], (object) ['hasPrinciples' => null],
            (object) ['hasPrinciples' => false, 'extra' => 1], $answer(), $answer($rule, $rule),
            $answer(['strength' => 'pending'] + $rule), $answer(['extra' => 'x'] + $rule),
        ];
        foreach (array_keys($rule) as $field) {
            $invalid[] = $answer(array_diff_key($rule, [$field => true]));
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
