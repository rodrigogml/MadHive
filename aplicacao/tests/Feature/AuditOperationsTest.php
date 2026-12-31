<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class AuditOperationsTest extends TestCase
{
    private const ID = 'audit.operations';

    public function test_briefing_requires_audit_when_applicable_and_sufficient_examples_match_the_decision_to_the_list(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        $alternatives = $link['conditions']['applicableWhen'];
        self::assertCount(3, $alternatives);
        self::assertStringContainsString('{{card:scope.functional-scope}}', $alternatives[0]);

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
                self::assertSame($answer->needsTraceability, isset($answer->operations), $example['reason']);
                $decisions[] = $answer->needsTraceability;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_requires_a_boolean_and_distinct_operations_with_purpose_and_evidence(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $price = (object) ['operation' => 'Alterar preço', 'purpose' => 'Conferir uma venda.', 'evidence' => 'Preço anterior, valor novo e vigência.'];
        $discount = (object) ['operation' => 'Aplicar desconto', 'purpose' => 'Verificar a aprovação.', 'evidence' => 'Venda, valor e autorizador.'];
        self::assertTrue($validator->validate((object) ['needsTraceability' => false], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['needsTraceability' => true, 'operations' => [$price, $discount]], $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['operations' => [$price]], (object) ['needsTraceability' => false, 'other' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['needsTraceability' => $value];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }

        $invalidLists = [null, [], $price, [null], [$price, $price], [(object) ((array) $price + ['extra' => 'x'])]];
        foreach (['operation', 'purpose', 'evidence'] as $field) {
            $missing = clone $price;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $price;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $answer = (object) ['needsTraceability' => true, 'operations' => $rows];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
