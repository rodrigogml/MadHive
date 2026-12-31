<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class DataCategoriesTest extends TestCase
{
    private const ID = 'data.categories';

    public function test_briefing_requires_data_categories_and_includes_examples_of_both_evaluations(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertSame(['requiredWhen' => true], $link['conditions']);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('sufficient', array_column($examples, 'evaluation'));
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }
    }

    public function test_answers_require_distinct_rows_identifying_category_content_and_purpose(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $input = (object) ['category' => 'Medições', 'content' => 'Temperatura', 'purpose' => 'Detectar superaquecimento.'];
        $output = (object) ['category' => 'Alertas', 'content' => 'Sensor e horário', 'purpose' => 'Avisar a equipe de plantão.'];
        self::assertTrue($validator->validate([$input], $schema)->isValid());
        self::assertTrue($validator->validate([$input, $output], $schema)->isValid());

        $invalid = [null, [], $input, [null], [$input, $input], [(object) ((array) $input + ['extra' => 'x'])]];
        foreach (['category', 'content', 'purpose'] as $field) {
            $missing = clone $input;
            unset($missing->$field);
            $invalid[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $input;
                $row->$field = $value;
                $invalid[] = [$row];
            }
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
