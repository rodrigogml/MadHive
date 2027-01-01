<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\DefinitionFiles;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class AdaptiveInteractionTest extends TestCase
{
    private const ID = 'interaction.adaptive-interaction';

    public function test_constitution_requires_adaptation_for_human_use_including_a_single_context(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $constitution = $catalog->read(NavigationStage::Constitution);
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['interfaces-channels'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($position['conditions']['requiredWhen']);
        $condition = $position['conditions']['applicableWhen'][0];
        self::assertStringContainsString('uso direto por pessoas', $condition);
        self::assertStringContainsString('único formato', $condition);
        self::assertEqualsCanonicalizing([
            'interaction.channel-interfaces', 'interaction.channel-coverage', 'scope.functional-scope',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        foreach (['interaction.channel-actors', 'constraints.technical', 'interaction.accessibility',
            'interaction.internationalization', 'interaction.essential-capabilities', 'interaction.cross-interface-consistency'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_shared_input_methods_are_resolved_inside_lists_and_examples_preserve_their_meaning(): void
    {
        $files = new DefinitionFiles(base_path('../definitions'));
        $methods = $files->read('enumerations/interaction.input-methods.json', 'enumeration');
        $origin = [];
        $card = $files->read('cards/'.self::ID.'.json', 'card', $origin);
        self::assertSame(1, $card['version']);
        self::assertSame(1, $methods['version']);
        self::assertSame('interaction.input-methods', $origin['sourceAnswer']['items']['properties']['inputs']['items']['openEnum']);
        self::assertSame($methods['values'], $card['answer']['items']['properties']['inputs']['items']['openEnum']);
        self::assertEqualsCanonicalizing([
            'keyboard', 'pointer', 'touch', 'pen', 'directional', 'gamepad', 'voice', 'physical', 'scanner',
        ], array_keys($methods['values']));

        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }
        $sales = array_find($examples, static fn ($example) => count($example['answer']) === 2
            && $example['answer'][0]->interface === 'Portal de vendas');
        self::assertSame('sufficient', $sales['evaluation']);
        self::assertSame([['keyboard', 'pointer'], ['touch', 'keyboard']], array_column($sales['answer'], 'inputs'));
        $hover = array_find($examples, static fn ($example) => str_contains($example['answer'][0]->behavior, 'passar o mouse'));
        self::assertSame(['touch'], $hover['answer'][0]->inputs);
        self::assertSame('insufficient', $hover['evaluation']);
    }

    public function test_custom_inputs_can_complement_known_methods_and_fixed_contexts_need_no_transition(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $pedal = (object) ['other' => 'Pedal industrial'];
        $row = [
            'channel' => 'embedded', 'interface' => 'Estação', 'context' => 'Bancada fixa.',
            'inputs' => ['scanner', $pedal], 'behavior' => 'Ler a peça e confirmar pelo pedal.',
        ];
        self::assertTrue($validator->validate([(object) $row], $schema)->isValid());
        $invalid = [null, [], [(object) $row, (object) $row], [(object) (['extra' => true] + $row)]];
        foreach (array_keys($row) as $field) {
            $invalid[] = [(object) array_diff_key($row, [$field => true])];
        }
        foreach (['interface', 'context', 'behavior', 'transition'] as $field) {
            $invalid[] = [(object) ([$field => " \t"] + $row)];
        }
        foreach ([null, 'keyboard', [], [null], ['touch', 'touch'], ['unknown'], [$pedal, clone $pedal], [(object) ['other' => ' ']]] as $inputs) {
            $invalid[] = [(object) (['inputs' => $inputs] + $row)];
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
