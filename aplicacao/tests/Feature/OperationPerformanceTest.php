<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class OperationPerformanceTest extends TestCase
{
    private const ID = 'operation.performance';

    public function test_briefing_requires_performance_when_applicable_and_sufficient_examples_match_the_decision_to_the_scenarios(): void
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
                self::assertSame($answer->hasPerformanceNeeds, isset($answer->scenarios), $example['reason']);
                $decisions[] = $answer->hasPerformanceNeeds;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_accepts_distinct_workloads_for_one_operation_and_requires_an_explicit_performance_decision(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $usual = (object) ['operation' => 'Busca no catálogo', 'workload' => 'Dois caixas em uso.', 'expectation' => 'Exibir o preço antes da próxima leitura.'];
        $peak = (object) ['operation' => 'Busca no catálogo', 'workload' => 'Oito caixas em uso no pico.', 'expectation' => 'Exibir o preço antes da próxima leitura.'];
        self::assertTrue($validator->validate((object) ['hasPerformanceNeeds' => false], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasPerformanceNeeds' => true, 'scenarios' => [$usual]], $schema)->isValid());
        self::assertTrue($validator->validate((object) ['hasPerformanceNeeds' => true, 'scenarios' => [$usual, $peak]], $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['scenarios' => [$usual]], (object) ['hasPerformanceNeeds' => false, 'other' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['hasPerformanceNeeds' => $value];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }

        $invalidLists = [null, [], $usual, [null], [$usual, $usual], [(object) ((array) $usual + ['extra' => 'x'])]];
        foreach (['operation', 'workload', 'expectation'] as $field) {
            $missing = clone $usual;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $usual;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $answer = (object) ['hasPerformanceNeeds' => true, 'scenarios' => $rows];
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
