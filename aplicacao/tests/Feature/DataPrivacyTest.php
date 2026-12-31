<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class DataPrivacyTest extends TestCase
{
    private const ID = 'data.privacy';

    public function test_briefing_requires_privacy_and_examples_of_both_evaluations_follow_the_answer_format(): void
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

    public function test_privacy_concerns_cover_whole_categories_or_distinct_scopes_within_one_category(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        self::assertEqualsCanonicalizing(['privacy', 'confidentiality', 'both', 'none'], $schema->items->properties->concern->enum);

        $whole = (object) ['category' => 'Propostas', 'concern' => 'confidentiality', 'expectation' => 'Uso interno da equipe comercial.'];
        $office = (object) ['category' => 'Contatos', 'scope' => 'Telefone comercial', 'concern' => 'none', 'expectation' => 'Divulgação pública.'];
        $personal = (object) ['category' => 'Contatos', 'scope' => 'Celular pessoal', 'concern' => 'privacy', 'expectation' => 'Somente para emergências.'];
        self::assertTrue($validator->validate([$whole], $schema)->isValid());
        self::assertTrue($validator->validate([$office, $personal], $schema)->isValid());

        $invalid = [null, [], $whole, [null], [$whole, $whole], [(object) ((array) $whole + ['extra' => 'x'])]];
        foreach (['category', 'concern', 'expectation'] as $field) {
            $missing = clone $whole;
            unset($missing->$field);
            $invalid[] = [$missing];
        }
        foreach (['category', 'concern', 'expectation', 'scope'] as $field) {
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $whole;
                $row->$field = $value;
                $invalid[] = [$row];
            }
        }
        $unknown = clone $whole;
        $unknown->concern = 'unknown';
        $invalid[] = [$unknown];
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
