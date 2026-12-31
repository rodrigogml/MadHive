<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class OperationsObservabilityTest extends TestCase
{
    private const ID = 'operation.observability';

    public function test_briefing_requires_observability_when_applicable_and_sufficient_examples_match_the_decision_to_the_list(): void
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
                self::assertSame($answer->hasMonitoringNeeds, isset($answer->needs), $example['reason']);
                $decisions[] = $answer->hasMonitoringNeeds;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_allows_distinct_needs_for_the_same_situation_and_requires_explicit_monitoring_decision(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $query = (object) ['situation' => 'Atualização de preços', 'audience' => 'Gerência', 'expectation' => 'Consultar o resultado antes de abrir a loja.'];
        $alert = (object) ['situation' => 'Atualização de preços', 'audience' => 'Suporte', 'expectation' => 'Receber aviso de falha para corrigir os preços antes da abertura.'];
        self::assertTrue($validator->validate((object) ['hasMonitoringNeeds' => false], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasMonitoringNeeds' => true, 'needs' => [$query]], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasMonitoringNeeds' => true, 'needs' => [$query, $alert]], $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['needs' => [$query]], (object) ['hasMonitoringNeeds' => false, 'other' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['hasMonitoringNeeds' => $value];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }

        $invalidLists = [null, [], $query, [null], [$query, $query], [(object) ((array) $query + ['extra' => 'x'])]];
        foreach (['situation', 'audience', 'expectation'] as $field) {
            $missing = clone $query;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $query;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $answer = (object) ['hasMonitoringNeeds' => true, 'needs' => $rows];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
