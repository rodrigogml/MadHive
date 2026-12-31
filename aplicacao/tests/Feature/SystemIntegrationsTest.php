<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class SystemIntegrationsTest extends TestCase
{
    private const ID = 'technology.integrations';

    public function test_briefing_requires_an_explicit_decision_even_when_no_integration_is_planned(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['technical-context'];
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
                self::assertSame($answer->hasIntegrations, isset($answer->integrations), $example['reason']);
                $decisions[] = $answer->hasIntegrations;
            }
        }
        self::assertContains(false, $decisions);
        self::assertContains(true, $decisions);
    }

    public function test_answer_requires_a_boolean_and_distinct_rows_identifying_the_external_party_and_interaction(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $query = (object) ['external' => 'ERP', 'interaction' => 'Consultar o saldo do estoque.'];
        $sale = (object) ['external' => 'ERP', 'interaction' => 'Enviar as vendas para baixa.'];
        $answer = (object) ['hasIntegrations' => true, 'integrations' => [$query, $sale]];
        self::assertTrue($validator->validate($answer, $schema)->isValid());

        foreach ([
            null, (object) [], (object) ['hasIntegrations' => null], (object) ['hasIntegrations' => 'false'],
            (object) ['hasIntegrations' => false, 'other' => true],
            (object) ['integrations' => [$query]],
        ] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }

        foreach ([
            null, [], [null], [$query, $query],
            [(object) ['external' => 'ERP']], [(object) ['interaction' => 'Consultar o saldo.']],
            [(object) ['external' => ' ', 'interaction' => 'Consultar o saldo.']],
            [(object) ['external' => 'ERP', 'interaction' => ' ']],
            [(object) ['external' => 'ERP', 'interaction' => 'Consultar o saldo.', 'other' => 'x']],
        ] as $rows) {
            $invalid = (object) ['hasIntegrations' => true, 'integrations' => $rows];
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }
    }
}
