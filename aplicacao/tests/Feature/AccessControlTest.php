<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class AccessControlTest extends TestCase
{
    private const ID = 'access.control';

    public function test_briefing_requires_access_rules_for_functional_scope_or_integrations(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        $alternatives = $link['conditions']['applicableWhen'];
        self::assertCount(2, $alternatives);
        self::assertStringContainsString('{{card:scope.functional-scope}}', $alternatives[0]);
        self::assertStringContainsString('{{card:technology.integrations}}', $alternatives[1]);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $confirmed = [];
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                foreach ($example['answer'] as $rule) {
                    $confirmed[] = $rule->authenticationRequired;
                }
            }
        }
        self::assertContains(false, $confirmed);
        self::assertContains(true, $confirmed);
    }

    public function test_access_rules_allow_distinct_limits_in_one_interface_and_require_explicit_boolean_authentication(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $catalog = (object) ['actor' => 'Cliente', 'context' => 'Web · Loja', 'access' => 'Consultar preços.', 'authenticationRequired' => false];
        $orders = (object) ['actor' => 'Cliente', 'context' => 'Web · Loja', 'access' => 'Consultar os próprios pedidos.', 'authenticationRequired' => true];
        self::assertTrue($validator->validate([$catalog], $schema)->isValid());
        self::assertTrue($validator->validate([$catalog, $orders], $schema)->isValid());

        $invalid = [null, [], $catalog, [null], [$catalog, $catalog], [(object) ((array) $catalog + ['extra' => 'x'])]];
        foreach (['actor', 'context', 'access', 'authenticationRequired'] as $field) {
            $missing = clone $catalog;
            unset($missing->$field);
            $invalid[] = [$missing];
        }
        foreach (['actor', 'context', 'access'] as $field) {
            foreach ([null, false, 1, " \t\n"] as $value) {
                $row = clone $catalog;
                $row->$field = $value;
                $invalid[] = [$row];
            }
        }
        foreach ([null, 0, 1, 'true', 'false'] as $value) {
            $row = clone $catalog;
            $row->authenticationRequired = $value;
            $invalid[] = [$row];
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
