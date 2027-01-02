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
        self::assertStringContainsString('exibição de informações sem entrada do usuário', $condition);
        self::assertEqualsCanonicalizing([
            'interaction.channel-interfaces', 'interaction.channel-coverage', 'scope.functional-scope',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        self::assertStringContainsString('Exclua interfaces destinadas exclusivamente à comunicação entre sistemas', $instructions);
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
        self::assertArrayNotHasKey('version', $card);
        self::assertArrayNotHasKey('version', $methods);
        self::assertSame('interaction.input-methods', $origin['sourceAnswer']['items']['properties']['inputs']['items']['openEnum']);
        self::assertSame($methods['values'], $card['answer']['items']['properties']['inputs']['items']['openEnum']);
        self::assertEqualsCanonicalizing([
            'keyboard', 'pointer', 'touch', 'pen', 'directional', 'gamepad', 'voice', 'physical', 'scanner', 'none',
        ], array_keys($methods['values']));
        self::assertSame('Sem entrada do usuário', $methods['values']['none']);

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

    public function test_examples_distinguish_a_passive_display_from_conflicting_or_unknown_input_methods(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $examples = $card['sufficiency']['examples'];
        $display = array_find($examples, static fn ($example) => $example['answer'][0]->interface === 'Painel de chamadas'
            && $example['answer'][0]->inputs === ['none']);
        self::assertSame('sufficient', $display['evaluation']);
        [$public, $operator] = $display['answer'];
        self::assertSame('web', $public->channel);
        self::assertSame($public->channel, $operator->channel);
        self::assertNotSame($public->interface, $operator->interface);
        self::assertSame(['keyboard', 'pointer'], $operator->inputs);
        self::assertStringContainsString('chamada atual', $public->transition);

        // A suficiência avalia a contradição. Os dois códigos pertencem à enumeração.
        $mixed = array_find($examples, static fn ($example) => $example['answer'][0]->inputs === ['none', 'touch']);
        self::assertSame('insufficient', $mixed['evaluation']);
        $unknown = array_find($examples, static fn ($example) => $example['answer'][0]->interface === 'Agenda do evento');
        self::assertSame(['none'], $unknown['answer'][0]->inputs);
        self::assertSame('insufficient', $unknown['evaluation']);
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
