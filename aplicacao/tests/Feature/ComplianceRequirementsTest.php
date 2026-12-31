<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ComplianceRequirementsTest extends TestCase
{
    private const ID = 'compliance.requirements';

    public function test_briefing_requires_an_explicit_decision_even_when_no_specific_requirements_are_known(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertSame(['requiredWhen' => true], $link['conditions']);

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
                self::assertSame($answer->hasKnownRequirements, isset($answer->requirements), $example['reason']);
                $decisions[] = $answer->hasKnownRequirements;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_requires_a_boolean_and_distinct_requirements_with_source_scope_and_expected_effect(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $approval = (object) ['source' => 'Política interna', 'scope' => 'Pagamentos', 'requirement' => 'Separar solicitação e aprovação.'];
        $limit = (object) ['source' => 'Política interna', 'scope' => 'Pagamentos', 'requirement' => 'Respeitar o limite diário da filial.'];
        self::assertTrue($validator->validate((object) ['hasKnownRequirements' => false], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasKnownRequirements' => true, 'requirements' => [$approval, $limit]], $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['requirements' => [$approval]], (object) ['hasKnownRequirements' => false, 'other' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['hasKnownRequirements' => $value];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }

        $invalidLists = [null, [], $approval, [null], [$approval, $approval], [(object) ((array) $approval + ['extra' => 'x'])]];
        foreach (['source', 'scope', 'requirement'] as $field) {
            $missing = clone $approval;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $approval;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $answer = (object) ['hasKnownRequirements' => true, 'requirements' => $rows];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
