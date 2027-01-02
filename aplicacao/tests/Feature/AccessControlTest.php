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

    public function test_default_policy_is_a_constitution_decision_after_access_and_compliance(): void
    {
        $id = 'access.default-policy';
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        self::assertNotContains($id, array_column($briefing['cards'], 'id'));
        $constitution = $catalog->read(NavigationStage::Constitution);
        $dimension = array_column($constitution['dimensions'], null, 'id')['quality-standards'];
        $position = array_column(array_column($dimension['children'], 'card'), null, 'id')[$id];
        self::assertSame([self::ID, 'compliance.requirements'], $position['dependsOn']);
        self::assertTrue($position['conditions']['requiredWhen']);
        [$access, $compliance] = $position['conditions']['applicableWhen'];
        self::assertStringContainsString('{{card:access.control}}', $access);
        self::assertStringContainsString('{{card:compliance.requirements}}', $compliance);

        $card = array_column($constitution['cards'], null, 'id')[$id];
        self::assertArrayNotHasKey('version', $card);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $accepted = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                $accepted[] = array_column($example['answer'], 'policy');
            }
        }
        self::assertContains(['deny'], $accepted);
        self::assertContains(['allow'], $accepted);
        self::assertContains(['allow', 'deny'], $accepted);
    }

    public function test_each_scope_requires_an_explicit_policy_and_origin_belongs_outside_the_answer(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')['access.default-policy'];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = (object) ['scope' => 'Leitura', 'policy' => 'allow'];
        self::assertTrue($validator->validate([$row], $schema)->isValid());
        $invalid = [
            null, [], $row, [null], [$row, clone $row],
            [(object) ['scope' => 'Leitura']], [(object) ['policy' => 'deny']],
            [(object) ['scope' => '  ', 'policy' => 'deny']],
            [(object) ['scope' => 'Leitura', 'policy' => 'mixed']],
            [(object) ['scope' => 'Leitura', 'policy' => null]],
            [(object) ['scope' => 'Leitura', 'policy' => 'allow', 'origin' => 'template']],
        ];
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }

    public function test_briefing_requires_access_rules_for_functional_scope_or_integrations(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        $alternatives = $link['conditions']['applicableWhen'];
        self::assertCount(3, $alternatives);
        self::assertStringContainsString('{{card:scope.functional-scope}}', $alternatives[0]);
        self::assertStringContainsString('{{card:technology.integrations}}', $alternatives[1]);
        foreach ([$alternatives[0], $alternatives[1]] as $condition) {
            self::assertStringContainsString('próxima entrega', $condition);
            self::assertStringContainsString('entrega posterior confirmada', $condition);
        }
        self::assertStringContainsString('previsão futura', $alternatives[2]);
        self::assertStringContainsString('regras de acesso e autenticação já definidas', $alternatives[2]);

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

    public function test_the_same_portal_rules_suffice_for_a_possible_api_but_omit_a_confirmed_delivery(): void
    {
        $cards = array_column((new NavigationCatalog)->read(NavigationStage::Briefing)['cards'], null, 'id');
        $examples = $cards[self::ID]['sufficiency']['examples'];
        $portalOnly = array_filter($examples, static fn (array $example) => array_column($example['answer'], 'context') === ['Web · Portal de resultados']);
        $possible = array_find($portalOnly, static fn (array $example) => $example['evaluation'] === 'sufficient');
        $confirmed = array_find($portalOnly, static fn (array $example) => $example['evaluation'] === 'insufficient');
        self::assertNotNull($possible);
        self::assertNotNull($confirmed);
        self::assertEquals($possible['answer'], $confirmed['answer']);
        self::assertStringContainsString('previsão futura', $possible['reason']);
        self::assertStringContainsString('entrega posterior confirmada', $confirmed['reason']);

        $apiOnly = array_filter($examples, static fn (array $example) => array_column($example['answer'], 'context') === ['API · Consulta de resultados']);
        $known = array_find($apiOnly, static fn (array $example) => $example['evaluation'] === 'sufficient');
        $assumed = array_find($apiOnly, static fn (array $example) => $example['evaluation'] === 'insufficient');
        self::assertNotNull($known);
        self::assertNotNull($assumed);
        self::assertTrue($known['answer'][0]->authenticationRequired);
        self::assertStringContainsString('Previsão futura', $known['answer'][0]->access);
        self::assertFalse($assumed['answer'][0]->authenticationRequired);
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
