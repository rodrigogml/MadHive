<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ProductOfferingEvolutionTest extends TestCase
{
    private const ID = 'product.offering-evolution';

    public function test_briefing_distinguishes_a_confirmed_unchanged_offer_from_an_unresolved_decision(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['future-outlook'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        self::assertCount(2, $link['conditions']['applicableWhen']);
        self::assertNotContains(self::ID, array_column($catalog->read(NavigationStage::Constitution)['cards'], 'id'));

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $decisions = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            $decisions[$example['evaluation']][] = $answer->expectsOfferingChange;
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->expectsOfferingChange, isset($answer->scenarios), $example['reason']);
            }
        }
        foreach (['sufficient', 'insufficient'] as $evaluation) {
            self::assertContains(true, $decisions[$evaluation]);
            self::assertContains(false, $decisions[$evaluation]);
        }
    }

    public function test_multiple_offerings_need_an_audience_and_a_description_even_without_price_or_date(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $free = (object) ['audience' => 'Alunos', 'proposedOffering' => 'Manter o acesso gratuito.'];
        $paid = (object) ['audience' => 'Escolas', 'proposedOffering' => 'Oferecer assinatura por turma.'];
        $answer = (object) ['expectsOfferingChange' => true, 'scenarios' => [$free, $paid]];
        self::assertTrue($validator->validate($answer, $schema)->isValid());

        $invalid = [null, [], (object) [], (object) ['scenarios' => [$free]], (object) ['expectsOfferingChange' => false, 'extra' => 1]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['expectsOfferingChange' => $value];
        }
        $invalidRows = [null, [], $free, [null], [$free, $free], [(object) ((array) $free + ['extra' => 1])]];
        foreach (['audience', 'proposedOffering'] as $field) {
            $missing = clone $paid;
            unset($missing->$field);
            $invalidRows[] = [$free, $missing];
        }
        foreach (['audience', 'baseline', 'proposedOffering', 'horizon', 'risk'] as $field) {
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $paid;
                $row->$field = $value;
                $invalidRows[] = [$row];
            }
        }
        foreach ($invalidRows as $rows) {
            $invalid[] = (object) ['expectsOfferingChange' => true, 'scenarios' => $rows];
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
