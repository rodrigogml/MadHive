<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class InteractionAccessibilityTest extends TestCase
{
    private const ID = 'interaction.accessibility';

    public function test_briefing_requires_accessibility_when_applicable_and_sufficient_examples_match_the_decision_to_the_needs(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        $alternatives = $link['conditions']['applicableWhen'];
        self::assertCount(3, $alternatives);
        self::assertStringContainsString('{{card:interaction.channels}}', $alternatives[0]);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $decisions = [];
        foreach ($examples as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasKnownAccessibilityNeeds, isset($answer->needs), $example['reason']);
                $decisions[] = $answer->hasKnownAccessibilityNeeds;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_accepts_distinct_needs_for_one_interface_and_requires_an_explicit_accessibility_decision(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $keyboard = (object) ['context' => 'Web · Portal de inscrições', 'barrier' => 'Uso exclusivo do teclado.', 'outcome' => 'Enviar a inscrição sem mouse.'];
        $zoom = (object) ['context' => 'Web · Portal de inscrições', 'barrier' => 'Texto ampliado.', 'outcome' => 'Alcançar todos os campos com a ampliação.'];
        self::assertTrue($validator->validate((object) ['hasKnownAccessibilityNeeds' => false], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasKnownAccessibilityNeeds' => true, 'needs' => [$keyboard]], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasKnownAccessibilityNeeds' => true, 'needs' => [$keyboard, $zoom]], $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['needs' => [$keyboard]], (object) ['hasKnownAccessibilityNeeds' => false, 'other' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['hasKnownAccessibilityNeeds' => $value];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }

        $invalidLists = [null, [], $keyboard, [null], [$keyboard, $keyboard], [(object) ((array) $keyboard + ['extra' => 'x'])]];
        foreach (['context', 'barrier', 'outcome'] as $field) {
            $missing = clone $keyboard;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $keyboard;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $answer = (object) ['hasKnownAccessibilityNeeds' => true, 'needs' => $rows];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
