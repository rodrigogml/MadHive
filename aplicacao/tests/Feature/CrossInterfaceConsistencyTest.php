<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class CrossInterfaceConsistencyTest extends TestCase
{
    private const ID = 'interaction.cross-interface-consistency';

    public function test_constitution_requires_consistency_when_interfaces_share_a_concept_even_in_one_channel(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $constitution = $catalog->read(NavigationStage::Constitution);
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['interfaces-channels'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($position['conditions']['requiredWhen']);
        self::assertStringContainsString('mesmo canal', $position['conditions']['applicableWhen'][0]);
        self::assertEqualsCanonicalizing([
            'interaction.channel-interfaces', 'scope.functional-scope', 'vision.product-principles',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        $references = [
            'interaction.channel-actors', 'interaction.channel-coverage', 'interaction.channel-connectivity',
            'access.control', 'interaction.internationalization', 'interaction.essential-capabilities',
        ];
        foreach ($references as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_examples_preserve_distinct_interfaces_and_distinguish_equivalence_from_forced_parity(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $channel = $card['sourceAnswer']['items']['properties']['interfaces']['items']['properties']['channel'];
        self::assertSame('interaction.channels', $channel['openEnum']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $evaluations = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
            foreach ($example['answer'] as $row) {
                $evaluations[$row->concept] = $example['evaluation'];
                if ($example['evaluation'] === 'sufficient') {
                    $pairs = array_map(static fn ($item) => [$item->channel, $item->interface], $row->interfaces);
                    self::assertCount(count($pairs), array_unique($pairs, SORT_REGULAR));
                }
            }
        }
        self::assertSame('sufficient', $evaluations['Pagamento pendente']);
        self::assertSame('sufficient', $evaluations['Taxa mensal de juros']);
        self::assertSame('insufficient', $evaluations['Pedido cancelado']);
        self::assertSame('insufficient', $evaluations['Exclusão de produtos']);
    }

    public function test_rule_requires_two_entries_and_supports_custom_channels_and_optional_representations(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $portal = (object) ['channel' => 'web', 'interface' => 'Portal'];
        $panel = (object) ['channel' => 'web', 'interface' => 'Painel'];
        $custom = (object) ['channel' => (object) ['other' => 'Painel industrial'], 'interface' => 'Coletor'];
        $rule = ['concept' => 'Saldo', 'rule' => 'Descontar reservas.', 'interfaces' => [$portal, $panel]];
        self::assertTrue($validator->validate([(object) $rule], $schema)->isValid());
        self::assertTrue($validator->validate([(object) (['interfaces' => [$portal, $custom]] + $rule)], $schema)->isValid());

        $invalid = [null, [], [null], [(object) $rule, (object) $rule], [(object) (['extra' => 'x'] + $rule)]];
        foreach (array_keys($rule) as $field) {
            $invalid[] = [(object) array_diff_key($rule, [$field => true])];
        }
        foreach (['concept', 'rule', 'variations'] as $field) {
            $invalid[] = [(object) ([$field => ' '] + $rule)];
        }
        foreach ([null, [], [$portal], [$portal, clone $portal], [$portal, null]] as $interfaces) {
            $invalid[] = [(object) (['interfaces' => $interfaces] + $rule)];
        }
        foreach (['channel', 'interface', 'representation'] as $field) {
            $invalidEntry = (object) ([$field => ' '] + (array) $panel);
            $invalid[] = [(object) (['interfaces' => [$portal, $invalidEntry]] + $rule)];
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
