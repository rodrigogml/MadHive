<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ProductDocumentationTest extends TestCase
{
    private const ID = 'product.documentation';

    public function test_briefing_requires_a_decision_when_applicable_and_examples_distinguish_waivers_from_omissions(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        self::assertCount(2, $link['conditions']['applicableWhen']);
        self::assertStringContainsString('sem interface própria', $link['conditions']['applicableWhen'][1]);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $decisions = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            $decisions[$example['evaluation']][] = $answer->hasDocumentationNeeds;
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasDocumentationNeeds, isset($answer->needs), $example['reason']);
            }
        }

        // A mesma negativa pode representar uma dispensa confirmada ou ignorar outro público.
        foreach (['sufficient', 'insufficient'] as $evaluation) {
            self::assertContains(true, $decisions[$evaluation]);
            self::assertContains(false, $decisions[$evaluation]);
        }
    }

    public function test_documentation_requires_a_boolean_and_structured_needs_with_audience_activity_and_material(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $need = (object) [
            'audience' => 'Parceiros',
            'activity' => 'Integrar pedidos.',
            'material' => 'Referência da API com exemplos de rejeições.',
        ];

        $invalid = [null, [], (object) [], (object) ['needs' => [$need]], (object) ['hasDocumentationNeeds' => false, 'extra' => true]];
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $invalid[] = (object) ['hasDocumentationNeeds' => $value];
        }
        $invalidLists = [null, [], $need, [null], [$need, $need], [(object) ((array) $need + ['extra' => true])]];
        foreach (['audience', 'activity', 'material'] as $field) {
            $missing = clone $need;
            unset($missing->$field);
            $invalidLists[] = [$missing];
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $need;
                $row->$field = $value;
                $invalidLists[] = [$row];
            }
        }
        foreach ($invalidLists as $rows) {
            $invalid[] = (object) ['hasDocumentationNeeds' => true, 'needs' => $rows];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
