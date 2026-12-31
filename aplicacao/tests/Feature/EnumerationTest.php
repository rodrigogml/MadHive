<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\DefinitionFiles;
use App\Knowledge\Service\KnowledgeCatalog;
use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class EnumerationTest extends TestCase
{
    public function test_channel_examples_use_only_the_labels_of_the_selected_values(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $dimension = array_column($catalog['dimensions'], null, 'id')['interfaces-channels'];
        $references = array_column(array_column($dimension['children'], 'card'), null, 'id');
        self::assertTrue($references['interaction.channels']['conditions']['requiredWhen']);
        $card = array_column($catalog['cards'], null, 'id')['interaction.channels'];
        self::assertSame(['interaction.channels', 'interaction.devices', 'interaction.platforms'],
            array_column($card['sourceAnswer']['dimensions'], 'openEnum'));
        self::assertSame('Sem interação externa', $card['answer']['dimensions'][0]['openEnum']['none']);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertNotEmpty($examples);
        foreach ($examples as $example) {
            $value = $example['answer'];
            $schema = CardAnswerSchema::forValue($card['answer'], $value);
            self::assertTrue($validator->validate($value, $schema)->isValid(), $example['reason']);
        }
        $modules = (new KnowledgeCatalog)->read()['modules'];
        self::assertNotContains('interaction.channels', array_column($modules, 'id'));
    }

    public function test_actors_use_the_roles_and_interfaces_of_the_project_in_a_boolean_matrix(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $dimension = array_column($catalog['dimensions'], null, 'id')['interfaces-channels'];
        $id = 'interaction.channel-actors';
        $reference = array_column(array_column($dimension['children'], 'card'), null, 'id')[$id];
        self::assertTrue($reference['conditions']['requiredWhen']);
        self::assertStringContainsString('{{card:interaction.channels}}', implode(' ', $reference['conditions']['applicableWhen']));
        $instructions = implode(' ', $reference['instructions']);
        self::assertStringContainsString('{{card:users.primary-actors}}', $instructions);
        self::assertStringContainsString('{{card:interaction.channels}}', $instructions);
        self::assertStringContainsString('{{card:interaction.channel-interfaces}}', $instructions);

        $card = array_column($catalog['cards'], null, 'id')[$id];
        self::assertSame(1, $card['version']);
        self::assertSame('Atores por interface', $card['title']);
        self::assertSame('matrix', $card['answer']['type']);
        self::assertSame(['role', 'interface'], array_column($card['answer']['dimensions'], 'id'));
        self::assertSame('boolean', $card['answer']['cell']['type']);

        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('sufficient', array_column($examples, 'evaluation'));
        $hasPendingCell = false;
        foreach ($examples as $example) {
            $value = $example['answer'];
            $schema = CardAnswerSchema::forValue($card['answer'], $value);
            self::assertTrue($validator->validate($value, $schema)->isValid(), $example['reason']);
            if (in_array(null, array_merge(...$value->cells), true)) {
                self::assertSame('insufficient', $example['evaluation']);
                $hasPendingCell = true;
            }
        }
        self::assertTrue($hasPendingCell, 'Um exemplo deve distinguir uma relação pendente de uma relação descartada.');
    }

    public function test_interface_coverage_retains_device_and_platform_axes_and_only_upcoming_delivery_states(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $cards = array_column($catalog['cards'], null, 'id');
        $id = 'interaction.channel-coverage';
        $card = $cards[$id];
        $root = array_column($catalog['dimensions'], null, 'id')['interfaces-channels'];
        $refs = array_column(array_column($root['children'], 'card'), null, 'id');
        self::assertTrue($refs[$id]['conditions']['requiredWhen']);
        self::assertStringContainsString('{{card:interaction.channels}}', implode(' ', $refs[$id]['conditions']['applicableWhen']));
        self::assertStringContainsString('{{card:interaction.channel-actors}}', implode(' ', $refs[$id]['instructions']));
        self::assertSame(1, $card['version']);
        self::assertSame('Cobertura das interfaces', $card['title']);
        self::assertSame('delivery.coverage', $card['sourceAnswer']['cell']['enum']);
        $answer = $card['answer'];
        self::assertSame('matrix', $answer['type']);
        self::assertSame(['interface', 'device', 'platform'], array_column($answer['dimensions'], 'id'));
        $channelAxes = array_slice($cards['interaction.channels']['answer']['dimensions'], 1);
        $coverageAxes = array_slice($answer['dimensions'], 1);
        foreach (['id', 'title', 'openEnum'] as $field) {
            self::assertSame(array_column($channelAxes, $field), array_column($coverageAxes, $field));
        }
        self::assertEquals([
            'next' => 'Próxima entrega', 'future' => 'Entrega futura', 'out-of-scope' => 'Fora do escopo',
        ], $answer['cell']['enum']);

        $validator = new Validator;
        $values = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $value = $example['answer'];
            $schema = CardAnswerSchema::forValue($answer, $value);
            self::assertTrue($validator->validate($value, $schema)->isValid(), $example['reason']);
            foreach ($value->cells as $devices) {
                foreach ($devices as $platforms) {
                    array_push($values, ...$platforms);
                    if ($example['evaluation'] === 'sufficient') {
                        self::assertNotContains(null, $platforms);
                    }
                }
            }
        }
        foreach (['next', 'future', 'out-of-scope', null] as $state) {
            self::assertContains($state, $values);
        }

        $example = clone $card['sufficiency']['examples'][0]['answer'];
        $schema = CardAnswerSchema::forValue($answer, $example);
        foreach (['initial', 'mvp', 'previous', 'delivered', 'Próxima entrega', (object) ['other' => 'Entregue']] as $invalid) {
            $example->cells[0][0][0] = $invalid;
            self::assertFalse($validator->validate($example, $schema)->isValid());
        }
    }

    public function test_interface_connectivity_distinguishes_pending_and_inapplicable_combinations(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $id = 'interaction.channel-connectivity';
        $root = array_column($catalog['dimensions'], null, 'id')['interfaces-channels'];
        $references = array_column(array_column($root['children'], 'card'), null, 'id');
        $reference = $references[$id];
        self::assertStringContainsString('{{card:interaction.channels}}', implode(' ', $reference['conditions']['applicableWhen']));
        self::assertStringContainsString('{{card:interaction.channel-coverage}}', implode(' ', $reference['conditions']['requiredWhen']));
        self::assertStringContainsString('{{card:interaction.channel-actors}}', implode(' ', $reference['instructions']));
        self::assertStringContainsString('{{card:interaction.channel-coverage}}', implode(' ', $reference['instructions']));

        $cards = array_column($catalog['cards'], null, 'id');
        $card = $cards[$id];
        $answer = $card['answer'];
        self::assertSame(1, $card['version']);
        self::assertSame('Conectividade das interfaces', $card['title']);
        self::assertSame('matrix', $answer['type']);
        $coverageAxes = $cards['interaction.channel-coverage']['answer']['dimensions'];
        foreach (['id', 'title', 'openEnum'] as $field) {
            self::assertSame(array_column($coverageAxes, $field), array_column($answer['dimensions'], $field));
        }
        self::assertSame('interaction.connectivity', $card['sourceAnswer']['cell']['enum']);
        self::assertEquals([
            'online' => 'Online', 'offline' => 'Offline', 'intermittent' => 'Intermitente', 'not-applicable' => 'Não aplicável',
        ], $answer['cell']['enum']);

        $validator = new Validator;
        $rows = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $value = $example['answer'];
            $schema = CardAnswerSchema::forValue($answer, $value);
            self::assertTrue($validator->validate($value, $schema)->isValid(), $example['reason']);
            foreach ($value->cells as $devices) {
                foreach ($devices as $platforms) {
                    $rows[$example['evaluation']][] = $platforms;
                }
            }
        }
        self::assertContains(['not-applicable', 'offline'], $rows['sufficient']);
        self::assertContains(['not-applicable', 'intermittent', 'intermittent', 'not-applicable'], $rows['sufficient']);
        self::assertContains(['online'], $rows['sufficient']);
        self::assertContains([null], $rows['insufficient']);
        self::assertContains(['intermittent', null], $rows['insufficient']);
    }

    public function test_two_web_interfaces_keep_distinct_actors_delivery_and_connectivity_on_the_same_platform(): void
    {
        $cards = array_column((new NavigationCatalog)->read()['cards'], null, 'id');
        $interfaces = ['Web · Portal do cliente', 'Web · Painel administrativo'];
        $answers = [];
        $validator = new Validator;
        foreach (['interaction.channel-actors', 'interaction.channel-coverage', 'interaction.channel-connectivity'] as $id) {
            $card = $cards[$id];
            $axisIndex = array_search('interface', array_column($card['answer']['dimensions'], 'id'), true);
            self::assertNotFalse($axisIndex, $id);
            $axis = $card['answer']['dimensions'][$axisIndex];
            self::assertSame('Interface', $axis['title']);
            self::assertSame('string', $axis['type']);
            self::assertArrayNotHasKey('openEnum', $axis);
            $example = array_find($card['sufficiency']['examples'], static fn (array $example) => $example['evaluation'] === 'sufficient'
                && $example['answer']->dimensions[$axisIndex]->values === $interfaces);
            self::assertNotNull($example, $id);
            $value = $example['answer'];
            $answers[$id] = $value;
            self::assertObjectNotHasProperty('labels', $value->dimensions[$axisIndex]);

            $schema = CardAnswerSchema::forValue($card['answer'], $value);
            self::assertTrue($validator->validate($value, $schema)->isValid(), $id);
            $invalidValue = clone $value;
            $invalidValue->dimensions[$axisIndex] = clone $value->dimensions[$axisIndex];
            foreach ([null, ' ', $interfaces[0]] as $invalid) {
                $invalidValue->dimensions[$axisIndex]->values[1] = $invalid;
                self::assertFalse($validator->validate($invalidValue, $schema)->isValid(), $id);
            }
        }

        $actors = $answers['interaction.channel-actors'];
        self::assertSame(['Cliente', 'Administrador'], $actors->dimensions[0]->values);
        self::assertSame([[true, false], [false, true]], $actors->cells);
        $coverage = $answers['interaction.channel-coverage'];
        $connectivity = $answers['interaction.channel-connectivity'];
        self::assertEquals($coverage->dimensions, $connectivity->dimensions);
        self::assertSame(['computer', 'tablet', 'smartphone'], $coverage->dimensions[1]->values);
        self::assertSame(['browser'], $coverage->dimensions[2]->values);
        self::assertSame([[['next'], ['next'], ['next']], [['future'], ['future'], ['out-of-scope']]], $coverage->cells);
        self::assertSame([
            [['intermittent'], ['intermittent'], ['intermittent']],
            [['online'], ['online'], ['not-applicable']],
        ], $connectivity->cells);
    }

    public function test_each_channel_interface_requires_a_name_even_if_it_is_the_only_one(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $id = 'interaction.channel-interfaces';
        $root = array_column($catalog['dimensions'], null, 'id')['interfaces-channels'];
        $references = array_column(array_column($root['children'], 'card'), null, 'id');
        $reference = $references[$id];
        self::assertTrue($reference['conditions']['requiredWhen']);
        self::assertStringContainsString('{{card:interaction.channels}}', implode(' ', $reference['conditions']['applicableWhen']));
        self::assertStringContainsString('{{card:users.primary-actors}}', implode(' ', $reference['instructions']));

        $card = array_column($catalog['cards'], null, 'id')[$id];
        self::assertSame(1, $card['version']);
        self::assertSame('interaction.channels', $card['sourceAnswer']['items']['properties']['channel']['openEnum']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        self::assertSame('Interfaces do produto', $schema->title);
        self::assertSame(['Canal', 'Interface', 'Descrição funcional'], array_column((array) $schema->items->properties, 'title'));

        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $portals = array_find($examples, static fn (array $example) => $example['evaluation'] === 'sufficient'
            && array_column($example['answer'], 'channel') === ['web', 'web']);
        self::assertNotNull($portals);
        $web = $portals['answer'];
        self::assertSame(['Portal do cliente', 'Painel administrativo'], array_column($web, 'interface'));
        self::assertStringContainsString('smartphones', $web[0]->description);
        self::assertStringContainsString('exclusivamente em computadores e tablets', $web[1]->description);
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }

        $row = ['channel' => 'web', 'interface' => 'Portal principal', 'description' => 'Completa.'];
        self::assertTrue($validator->validate([(object) $row], $schema)->isValid());
        self::assertFalse($validator->validate([], $schema)->isValid());
        foreach (array_keys($row) as $key) {
            $missing = $row;
            unset($missing[$key]);
            self::assertFalse($validator->validate([(object) $missing], $schema)->isValid(), $key);
            self::assertFalse($validator->validate([(object) ([$key => ' '] + $row)], $schema)->isValid(), $key);
        }
        $row['channel'] = (object) ['other' => 'Painel de bordo'];
        self::assertTrue($validator->validate([(object) $row], $schema)->isValid());
    }

    public function test_functional_scope_distinguishes_future_possibilities_from_delivery_commitments(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $id = 'scope.functional-scope';
        $root = array_column($catalog['dimensions'], null, 'id')['scope-priorities'];
        $reference = array_column(array_column($root['children'], 'card'), null, 'id')[$id];
        self::assertSame(['requiredWhen' => true], $reference['conditions']);

        $cards = array_column($catalog['cards'], null, 'id');
        $card = $cards[$id];
        $classifications = [
            'essential' => 'Essencial', 'desirable' => 'Desejável',
            'committed-later' => 'Entrega posterior confirmada',
            'future' => 'Previsão futura', 'out-of-scope' => 'Fora do escopo',
        ];
        self::assertEquals($classifications, $card['answer']['items']['properties']['classification']['enum']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        self::assertEqualsCanonicalizing(['functionality', 'classification'], $schema->items->required);

        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('sufficient', array_column($examples, 'evaluation'));
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }

        $finance = array_find($examples, static fn (array $example) => $example['evaluation'] === 'sufficient'
            && in_array('Gestão multiempresa', array_column($example['answer'], 'functionality'), true));
        self::assertNotNull($finance);
        $scope = array_column($finance['answer'], 'classification', 'functionality');
        self::assertSame('committed-later', $scope['Emissão de NF-e']);
        self::assertSame('future', $scope['Gestão multiempresa']);
        $coverage = $cards['interaction.channel-coverage']['answer']['cell']['enum'];
        self::assertSame('Entrega futura', $coverage['future']);
        self::assertArrayNotHasKey('committed-later', $coverage);

        foreach (array_keys($classifications) as $code) {
            $item = (object) ['functionality' => 'Gestão multiempresa', 'classification' => $code];
            self::assertTrue($validator->validate([$item], $schema)->isValid(), $code);
            $item->description = 'Isolar dados e usuários de cada empresa.';
            self::assertTrue($validator->validate([$item], $schema)->isValid(), $code);
        }

        $row = ['functionality' => 'Controle de estoque', 'classification' => 'future'];
        foreach ([
            null, [], [(object) ['functionality' => 'Controle de estoque']], [(object) ['classification' => 'future']],
        ] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }
        foreach ([
            ['functionality' => ' '], ['classification' => null], ['classification' => 'next'],
            ['classification' => 'Previsão futura'], ['classification' => 'Entrega posterior confirmada'],
            ['classification' => (object) ['other' => 'Talvez']],
            ['description' => ' '], ['coverage' => 'future'],
        ] as $change) {
            self::assertFalse($validator->validate([(object) ($change + $row)], $schema)->isValid(), json_encode($change));
        }
    }

    public function test_decision_priorities_allow_one_to_five_ordered_criteria_including_custom_values(): void
    {
        $catalog = (new NavigationCatalog)->read();
        self::assertSame([], $catalog['warnings']);
        $id = 'scope.decision-priorities';
        $dimension = array_column($catalog['dimensions'], null, 'id')['scope-priorities'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[$id];
        self::assertTrue($link['conditions']['requiredWhen']);
        self::assertNotEmpty($link['conditions']['applicableWhen']);
        $card = array_column($catalog['cards'], null, 'id')[$id];
        self::assertSame(1, $card['version']);
        self::assertSame('product.priorities', $card['sourceAnswer']['items']['properties']['priority']['openEnum']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $rows = [
            (object) ['priority' => 'security'],
            (object) ['priority' => 'quality', 'description' => 'Preservar a precisão dos cálculos.'],
            (object) ['priority' => 'usability'],
            (object) ['priority' => 'performance'],
            (object) ['priority' => (object) ['other' => 'Reprodutibilidade dos resultados']],
            (object) ['priority' => 'maintainability'],
        ];
        foreach (range(1, 5) as $size) {
            self::assertTrue($validator->validate(array_slice($rows, 0, $size), $schema)->isValid());
        }
        foreach ([
            null, [], $rows, [(object) []], [(object) ['priority' => 'inexistente']],
            [(object) ['priority' => (object) ['other' => ' ']]],
            [(object) ['priority' => 'quality', 'description' => ' ']],
        ] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }
        $examples = $card['sufficiency']['examples'];
        self::assertContains('sufficient', array_column($examples, 'evaluation'));
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }
    }

    public function test_inline_and_shared_enumerations_resolve_identically_inside_nested_schemas(): void
    {
        $files = new DefinitionFiles(base_path('../definitions'));
        $path = 'cards/users.primary-actors.json';
        $card = $files->read($path, 'card');
        $map = $files->read('enumerations/interaction.channels.json', 'enumeration');
        $choice = ['type' => 'string', 'openEnum' => $map['values']];
        $card['answer'] = [
            'type' => 'array', 'items' => [
                'type' => 'object', 'additionalProperties' => false,
                'properties' => ['openEnum' => ['oneOf' => [$choice, ['type' => 'boolean']]]],
            ],
        ];
        $origin = [];
        $inline = $files->parse($path, 'card', json_encode($card), $origin);
        self::assertSame([], $origin);
        $card['answer']['items']['properties']['openEnum']['oneOf'][0]['openEnum'] = $map['id'];
        $shared = $files->parse($path, 'card', json_encode($card), $origin);
        self::assertSame($inline['answer'], $shared['answer']);
        self::assertSame($card['answer'], $origin['sourceAnswer']);
        self::assertSame([$map['id'] => $map['version']], $origin['enumerations']);
    }

    public function test_missing_or_mismatched_file_rejects_only_the_dependent_card(): void
    {
        $disk = Storage::fake('enumerations');
        File::copyDirectory(base_path('../definitions'), $disk->path(''));
        $catalog = new NavigationCatalog($disk->path(''));
        $path = 'enumerations/interaction.devices.json';
        $disk->delete($path);
        $result = $catalog->read();
        self::assertNotContains('interaction.channels', array_column($result['cards'], 'id'));
        self::assertContains('users.primary-actors', array_column($result['cards'], 'id'));
        self::assertStringContainsString('cards/interaction.channels.json', $result['warnings'][0]);
        self::assertStringContainsString($path, $result['warnings'][0]);
        $disk->copy('enumerations/interaction.platforms.json', $path);
        self::assertStringContainsString('diverge do nome', $catalog->read()['warnings'][0]);
    }

    public function test_shared_content_and_version_changes_invalidate_the_card_review(): void
    {
        $disk = Storage::fake('enumerations');
        File::copyDirectory(base_path('../definitions'), $disk->path(''));
        $catalog = new NavigationCatalog($disk->path(''));
        $review = new CardReview(new KnowledgeCatalog($disk->path('')));
        $id = 'interaction.channels';
        $revision = array_column($catalog->read()['cards'], 'reviewRevision', 'id')[$id];
        $snapshot = $review->resolve($id, $revision);
        $card = json_decode($snapshot['resources'][0]['content'], true);
        self::assertSame('Interface web', $card['answer']['dimensions'][0]['openEnum']['web']);
        self::assertArrayNotHasKey('sourceAnswer', $card);

        $path = 'enumerations/interaction.channels.json';
        $enum = $disk->json($path);
        $enum['version']++;
        $disk->put($path, json_encode($enum));
        $next = $catalog->review($id)['revision'];
        self::assertNotSame($revision, $next);
        $enum['values']['web'] = 'Web';
        $disk->put($path, json_encode($enum));
        self::assertNotSame($next, $catalog->review($id)['revision']);
        $this->expectException(CardReviewChanged::class);
        $review->resolve($id, $revision);
    }
}
