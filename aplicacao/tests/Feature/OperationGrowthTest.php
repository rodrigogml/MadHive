<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class OperationGrowthTest extends TestCase
{
    private const ID = 'operation.growth';

    public function test_growth_is_conditional_in_briefing_and_examples_cover_confirmed_stability_and_unresolved_forecasts(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['future-outlook'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        self::assertCount(3, $link['conditions']['applicableWhen']);
        self::assertNotContains(self::ID, array_column($catalog->read(NavigationStage::Constitution)['cards'], 'id'));

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $decisions = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            $decisions[$example['evaluation']][] = $answer->expectsScaleChange;
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->expectsScaleChange, isset($answer->scenarios), $example['reason']);
            }
        }
        foreach (['sufficient', 'insufficient'] as $evaluation) {
            self::assertContains(true, $decisions[$evaluation]);
            self::assertContains(false, $decisions[$evaluation]);
        }
    }

    public function test_qualitative_growth_needs_no_dates_or_figures_and_each_scenario_must_identify_what_changes(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $forecast = (object) ['indicator' => 'Escolas atendidas', 'projection' => 'Da escola piloto para toda a rede.'];
        $answer = (object) ['expectsScaleChange' => true, 'scenarios' => [$forecast]];
        self::assertTrue($validator->validate($answer, $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['scenarios' => [$forecast]], (object) ['expectsScaleChange' => false, 'extra' => 1]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['expectsScaleChange' => $value];
        }
        $invalidRows = [null, [], $forecast, [null], [$forecast, $forecast], [(object) ((array) $forecast + ['extra' => 1])]];
        foreach (['indicator', 'projection'] as $field) {
            $missing = clone $forecast;
            unset($missing->$field);
            $invalidRows[] = [$missing];
        }
        foreach (['indicator', 'baseline', 'projection', 'horizon', 'risk'] as $field) {
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $forecast;
                $row->$field = $value;
                $invalidRows[] = [$row];
            }
        }
        foreach ($invalidRows as $rows) {
            $invalid[] = (object) ['expectsScaleChange' => true, 'scenarios' => $rows];
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
