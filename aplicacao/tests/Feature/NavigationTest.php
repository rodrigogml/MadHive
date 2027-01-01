<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\DefinitionFiles;
use App\Knowledge\Service\KnowledgeCatalog;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

final class NavigationTest extends TestCase
{
    public function test_navigation_requires_login_and_reads_the_individual_card(): void
    {
        $this->getJson('/api/knowledge/navigation')->assertUnauthorized();
        $this->actingAs(new User)->getJson('/api/knowledge/navigation')->assertOk()
            ->assertJsonPath('warnings', [])
            ->assertJsonFragment(['card' => ['id' => 'vision.project-purpose', 'conditions' => ['requiredWhen' => true]]])
            ->assertJsonFragment(['title' => 'Função ou propósito do projeto'])
            ->assertJsonMissingPath('modules');
    }

    public function test_the_briefing_requires_a_free_text_value_proposition_after_the_project_purpose(): void
    {
        $data = $this->actingAs(new User)->getJson('/api/knowledge/navigation?stage=briefing')
            ->assertOk()->assertJsonPath('warnings', [])->json();
        $dimension = array_column($data['dimensions'], null, 'id')['vision-purpose'];
        $id = 'vision.value-proposition';
        $positions = array_column($dimension['children'], 'card');
        self::assertSame(['vision.project-purpose', $id], array_slice(array_column($positions, 'id'), 0, 2));
        self::assertSame(['requiredWhen' => true], $positions[1]['conditions']);
        self::assertStringContainsString('{{card:vision.project-purpose}}', implode(' ', $positions[1]['instructions']));

        $card = array_column($data['cards'], null, 'id')[$id];
        self::assertSame('Proposta de valor do produto', $card['title']);
        self::assertSame(1, $card['version']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        foreach ([null, '', " \t\n", true, 1, [], (object) []] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid());
        }

        $examples = $card['sufficiency']['examples'];
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }
        $evaluations = array_column($examples, 'evaluation', 'answer');
        self::assertSame('insufficient', $evaluations['Um sistema de conciliação para pequenos lojistas.']);
        self::assertSame('sufficient', $evaluations['O lojista pode identificar e corrigir diferenças nos recebimentos antes de fechar o caixa.']);
    }

    public function test_primary_actors_require_direct_interaction_but_no_prior_channel_decision(): void
    {
        $data = $this->actingAs(new User)->getJson('/api/knowledge/navigation?stage=briefing')->assertOk()->json();
        $dimension = array_column($data['dimensions'], null, 'id')['users'];
        self::assertSame('Usuários e Responsáveis', $dimension['title']);
        $references = array_column(array_column($dimension['children'], 'card'), null, 'id');
        $position = $references['users.primary-actors'];
        self::assertSame([
            'applicableWhen' => ['O produto possuir interação direta com pessoas ou sistemas externos, independentemente do canal de interação.'],
            'requiredWhen' => true,
        ], $position['conditions']);
        self::assertArrayNotHasKey('dependsOn', $position);
        $instructions = implode(' ', $position['instructions']);
        self::assertStringContainsString('interações automatizadas', $instructions);
        self::assertStringContainsString('confirmada a ausência de interação externa', $instructions);
        self::assertStringContainsString('{{card:interaction.channels}}', $instructions);
        $card = array_column($data['cards'], null, 'id')['users.primary-actors'];
        self::assertSame('Atores principais', $card['title']);
        self::assertSame('array', $card['answer']['type']);
        self::assertSame(1, $card['answer']['minItems']);
    }

    public function test_briefing_cards_declare_their_direct_prerequisites_in_navigation(): void
    {
        $dimensions = array_column((new NavigationCatalog)->read(NavigationStage::Briefing)['dimensions'], null, 'id');
        $expected = [
            'vision-purpose' => [
                'vision.project-purpose' => null,
                'vision.value-proposition' => ['vision.project-purpose'],
            ],
            'users' => ['users.primary-actors' => null],
            'interfaces-channels' => [
                'interaction.channels' => null,
                'interaction.channel-interfaces' => ['users.primary-actors', 'interaction.channels'],
                'interaction.channel-actors' => ['users.primary-actors', 'interaction.channels', 'interaction.channel-interfaces'],
                'interaction.channel-coverage' => ['interaction.channels', 'interaction.channel-actors'],
                'interaction.channel-connectivity' => ['interaction.channels', 'interaction.channel-actors', 'interaction.channel-coverage'],
                'interaction.visual-identity' => ['interaction.channels', 'scope.functional-scope'],
            ],
            'scope-priorities' => [
                'scope.functional-scope' => ['vision.project-purpose', 'users.primary-actors', 'interaction.channel-interfaces'],
                'scope.decision-priorities' => ['vision.project-purpose', 'users.primary-actors', 'scope.functional-scope'],
            ],
            'constraints' => [
                'constraints.operating-cost' => ['vision.project-purpose', 'interaction.channels', 'scope.functional-scope'],
            ],
            'technical-context' => [
                'technology.resources' => ['interaction.channels', 'scope.functional-scope'],
                'technology.integrations' => ['interaction.channels', 'scope.functional-scope'],
            ],
            'quality-standards' => [
                'data.categories' => ['scope.functional-scope'],
                'data.privacy' => ['data.categories'],
                'access.control' => ['scope.functional-scope', 'technology.integrations'],
                'audit.operations' => ['scope.functional-scope'],
                'compliance.requirements' => ['scope.functional-scope'],
                'operation.observability' => ['scope.functional-scope'],
                'operation.performance' => ['scope.functional-scope'],
                'interaction.accessibility' => ['scope.functional-scope'],
                'interaction.internationalization' => ['scope.functional-scope'],
                'product.documentation' => ['scope.functional-scope'],
            ],
            'future-outlook' => [
                'operation.growth' => ['scope.functional-scope'],
                'product.offering-evolution' => ['scope.functional-scope'],
            ],
        ];
        $interfaces = array_column($dimensions['interfaces-channels']['children'], 'card');
        self::assertSame(array_keys($expected['interfaces-channels']), array_column($interfaces, 'id'));
        foreach ($expected as $dimension => $cards) {
            $references = array_column(array_column($dimensions[$dimension]['children'], 'card'), null, 'id');
            foreach ($cards as $id => $dependencies) {
                self::assertArrayHasKey($id, $references);
                self::assertSame($dependencies, $references[$id]['dependsOn'] ?? null, $id);
            }
        }
    }

    public function test_briefing_accepts_a_known_brand_without_originals_and_an_explicit_deferral(): void
    {
        $catalog = new NavigationCatalog;
        $id = 'interaction.visual-identity';
        $briefing = $catalog->read(NavigationStage::Briefing);
        self::assertNotContains($id, array_column($catalog->read(NavigationStage::Constitution)['cards'], 'id'));
        $root = array_column($briefing['dimensions'], null, 'id')['interfaces-channels'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[$id];
        self::assertTrue($position['conditions']['requiredWhen']);
        self::assertCount(3, $position['conditions']['applicableWhen']);

        $card = array_column($briefing['cards'], null, 'id')[$id];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
        }
        $later = array_find($examples, static fn ($item) => str_contains($item['answer']->notes ?? '', 'marketing'));
        self::assertSame('sufficient', $later['evaluation']);
        self::assertTrue($later['answer']->hasIdentity);
        self::assertSame(['logo', 'manual'], array_column($later['answer']->elements, 'type'));
        self::assertSame([], array_column($later['answer']->elements, 'attachments'));
        $deferred = array_find($examples, static fn ($item) => str_contains($item['answer']->notes ?? '', 'preferiu deixar'));
        self::assertSame('sufficient', $deferred['evaluation']);
        $assumed = array_find($examples, static fn ($item) => str_contains($item['answer']->notes ?? '', 'sem os arquivos agora'));
        self::assertSame('insufficient', $assumed['evaluation']);

        $mascot = (object) ['type' => (object) ['other' => 'Mascote'], 'description' => 'Mascote institucional.'];
        self::assertTrue($validator->validate((object) ['hasIdentity' => true, 'elements' => [$mascot]], $schema)->isValid());
        $logo = ['type' => 'logo', 'description' => 'Versão principal.'];
        foreach ([null, (object) [], (object) ['hasIdentity' => 'false'], (object) ['hasIdentity' => true, 'elements' => []]] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid());
        }
        foreach ([['description' => ' '], ['type' => 'unknown'], ['attachments' => [' ']], ['attachments' => ['a.svg', 'a.svg']]] as $invalid) {
            $value = (object) ['hasIdentity' => true, 'elements' => [(object) ($invalid + $logo)]];
            self::assertFalse($validator->validate($value, $schema)->isValid());
        }
    }

    public function test_operating_cost_requires_a_decision_and_supports_a_table_with_exceptions(): void
    {
        $data = (new NavigationCatalog)->read();
        $dimension = array_column($data['dimensions'], null, 'id')['constraints'];
        $id = 'constraints.operating-cost';
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[$id];
        self::assertSame(1, $dimension['version']);
        self::assertSame(['requiredWhen' => true], $link['conditions']);
        $card = array_column($data['cards'], null, 'id')[$id];
        self::assertSame(1, $card['version']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $confirmed = [];
        foreach ($examples as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasRestrictions, isset($answer->restrictions));
                $confirmed[] = $answer->hasRestrictions;
            }
        }
        self::assertContains(true, $confirmed);
        self::assertContains(false, $confirmed);
        foreach ([null, (object) [], (object) ['hasRestrictions' => 'false'], (object) ['hasRestrictions' => null]] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid());
        }
        $row = ['scope' => 'Hospedagem', 'restriction' => 'Até R$ 500 por mês.'];
        foreach ([[], [(object) ['scope' => 'SMS']], [(object) ['restriction' => 'Sem mensalidades']],
            [(object) (['scope' => ' '] + $row)], [(object) (['restriction' => ' '] + $row)],
            [(object) ($row + ['exceptions' => ' '])], [(object) ($row + ['other' => 'x'])]] as $rows) {
            $invalid = (object) ['hasRestrictions' => true, 'restrictions' => $rows];
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($rows));
        }
    }

    public function test_dependencies_belong_to_each_card_reference_and_are_independent_of_textual_links(): void
    {
        $root = [
            'id' => 'root', 'title' => 'Raiz', 'version' => 1,
            'children' => [
                ['card' => ['id' => 'source']],
                ['card' => ['id' => 'target', 'instructions' => ['Considere {{card:source}}.']]],
                ['group' => ['id' => 'inside', 'title' => 'Grupo', 'children' => [
                    ['card' => ['id' => 'target', 'dependsOn' => ['source']]],
                ]]],
            ],
        ];
        $files = new DefinitionFiles(base_path('../definitions'));
        self::assertSame($root, $files->parse('navigation/root.json', 'navigation', json_encode($root)));
    }

    public function test_nested_references_share_a_card_and_keep_all_review_paths_without_the_old_catalog(): void
    {
        $disk = Storage::fake('navigation');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        $disk->put('cards/vision.project-purpose.json', file_get_contents(base_path('../definitions/cards/vision.project-purpose.json')));
        $leaf = ['card' => ['id' => 'vision.project-purpose']];
        $group = ['group' => ['id' => 'inside', 'title' => 'Grupo', 'children' => [$leaf]]];
        $disk->put('navigation/root.json', json_encode([
            'id' => 'root', 'version' => 7, 'title' => 'Raiz', 'stage' => 'briefing',
            'children' => [$leaf, $group, ['card' => ['id' => 'missing']]],
        ]));
        $catalog = (new NavigationCatalog($disk->path('')))->read();
        self::assertCount(1, $catalog['cards']);
        self::assertSame(7, $catalog['dimensions'][0]['version']);
        self::assertIsInt($catalog['cards'][0]['version']);
        self::assertCount(1, $catalog['warnings']);
        self::assertStringContainsString('cards/missing.json', $catalog['warnings'][0]);
        $review = new CardReview(new KnowledgeCatalog($disk->path('')));
        $snapshot = $review->resolve('vision.project-purpose', $catalog['cards'][0]['reviewRevision']);
        $paths = json_decode($snapshot['resources'][1]['content'], true)['paths'];
        self::assertCount(2, $paths);
        self::assertSame(7, $paths[1][0]['version']);
        self::assertSame('inside', $paths[1][1]['id']);
    }

    public function test_example_answers_retain_json_types_in_the_browser_and_review(): void
    {
        $disk = Storage::fake('navigation');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        $card = json_decode(file_get_contents(base_path('../definitions/cards/vision.project-purpose.json')));
        $answer = (object) ['project' => (object) [], 'users' => [], 'paid' => false, 'name' => null];
        $card->sufficiency->examples = [
            ['answer' => $answer, 'evaluation' => 'insufficient', 'reason' => 'Falta identificar o projeto.'],
        ];
        $disk->put('cards/vision.project-purpose.json', json_encode($card));
        $disk->put('navigation/vision-purpose.json', json_encode([
            'id' => 'vision-purpose', 'title' => 'Visão e Propósito', 'version' => 1, 'stage' => 'briefing',
            'children' => [['card' => ['id' => $card->id]]],
        ]));
        $catalog = new NavigationCatalog($disk->path(''));
        $loaded = $catalog->read()['cards'][0];
        self::assertSame(json_encode($answer), json_encode($loaded['sufficiency']['examples'][0]['answer']));
        $review = $catalog->review($card->id);
        self::assertSame($loaded['reviewRevision'], $review['revision']);
        self::assertEquals($answer, json_decode($review['resources'][0]['content'])->sufficiency->examples[0]->answer);
    }

    public function test_conditions_are_preserved_on_each_level_without_evaluating_the_branch(): void
    {
        $disk = Storage::fake('navigation');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        foreach (['vision.project-purpose', 'users.primary-actors'] as $id) {
            $disk->put("cards/$id.json", file_get_contents(base_path("../definitions/cards/$id.json")));
        }
        $rootConditions = ['applicableWhen' => true, 'requiredWhen' => false, 'preferredWhen' => ['Houver interesse no detalhamento.']];
        $groupConditions = [
            'applicableWhen' => ['A resposta de {{card:vision.project-purpose}} identificar usuários.', 'Houver integrações.'],
            'preferredWhen' => true,
        ];
        $cardConditions = [
            'applicableWhen' => false,
            'requiredWhen' => ['O grupo {{group:purpose}} indicar uso coletivo.'],
            'preferredWhen' => false,
        ];
        $root = [
            'id' => 'root', 'title' => 'Raiz', 'version' => 2, 'stage' => 'briefing', 'conditions' => $rootConditions,
            'children' => [
                ['group' => ['id' => 'purpose', 'title' => 'Propósito', 'children' => [
                    ['card' => ['id' => 'vision.project-purpose']],
                ]]],
                ['group' => ['id' => 'actors', 'title' => 'Atores', 'conditions' => $groupConditions, 'children' => [
                    ['card' => ['id' => 'users.primary-actors', 'conditions' => $cardConditions]],
                ]]],
            ],
        ];
        $disk->put('navigation/root.json', json_encode($root));
        $catalog = new NavigationCatalog($disk->path(''));
        $loaded = $catalog->read();
        self::assertSame([], $loaded['warnings']);
        self::assertSame([$root], $loaded['dimensions']);
        $review = $catalog->review('users.primary-actors');
        self::assertSame(array_column($loaded['cards'], 'reviewRevision', 'id')['users.primary-actors'], $review['revision']);
        $path = json_decode($review['resources'][1]['content'], true)['paths'][0];
        self::assertSame($rootConditions, $path[0]['conditions']);
        self::assertSame($groupConditions, $path[1]['conditions']);
        self::assertSame($cardConditions, $path[2]['card']['conditions']);

        $root['children'][1]['group']['conditions']['applicableWhen'][1] = 'Houver integrações externas.';
        $disk->put('navigation/root.json', json_encode($root));
        self::assertNotSame($review['revision'], $catalog->review('users.primary-actors')['revision']);
    }

    public function test_instructions_keep_their_origin_and_order_for_each_review_path(): void
    {
        $disk = Storage::fake('navigation-instructions');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        $id = 'users.primary-actors';
        foreach ([$id, 'vision.project-purpose'] as $cardId) {
            $disk->put("cards/$cardId.json", file_get_contents(base_path("../definitions/cards/$cardId.json")));
        }
        $root = [
            'id' => 'root', 'title' => 'Raiz', 'version' => 1, 'stage' => 'briefing',
            'instructions' => ['Use o público definido em {{card:vision.project-purpose}}.', 'Preserve as denominações.'],
            'children' => [
                ['group' => ['id' => 'purpose', 'title' => 'Propósito', 'children' => [
                    ['card' => ['id' => 'vision.project-purpose']],
                ]]],
                ['card' => ['id' => $id]],
                ['group' => [
                    'id' => 'inside', 'title' => 'Grupo',
                    'instructions' => ['Considere o contexto de {{group:purpose}}.'],
                    'children' => [['card' => [
                        'id' => $id,
                        'instructions' => ['Distinga os papéis.', 'Associe as atividades a cada papel.'],
                    ]]],
                ]],
            ],
        ];
        $disk->put('navigation/root.json', json_encode($root));
        $catalog = new NavigationCatalog($disk->path(''));
        $data = $catalog->read();
        self::assertSame([], $data['warnings']);
        self::assertSame([$root], $data['dimensions']);
        $revision = array_column($data['cards'], 'reviewRevision', 'id')[$id];
        $snapshot = (new CardReview(new KnowledgeCatalog($disk->path(''))))->resolve($id, $revision);
        $resources = array_column($snapshot['resources'], 'content', 'kind');
        self::assertArrayNotHasKey('instructions', json_decode($resources['card'], true));
        $paths = json_decode($resources['dimension'], true)['paths'];
        self::assertSame($root['instructions'], $paths[0][0]['instructions']);
        self::assertArrayNotHasKey('instructions', $paths[0][1]['card']);
        $group = $root['children'][2]['group'];
        self::assertSame($root['instructions'], $paths[1][0]['instructions']);
        self::assertSame($group['instructions'], $paths[1][1]['instructions']);
        self::assertSame($group['children'][0]['card']['instructions'], $paths[1][2]['card']['instructions']);

        $root['children'][2]['group']['instructions'][0] = 'Considere os atores externos de {{group:purpose}}.';
        $disk->put('navigation/root.json', json_encode($root));
        self::assertNotSame($revision, $catalog->review($id)['revision']);
    }

    #[TestWith(['version', null])]
    #[TestWith(['version', '0.1'])]
    #[TestWith(['version', '1'])]
    #[TestWith(['version', 1.0])]
    #[TestWith(['version', 1.5])]
    #[TestWith(['version', 0])]
    #[TestWith(['version', -1])]
    #[TestWith(['children.0.group.version', 1])]
    #[TestWith(['children.0.group.children.0.card.version', 1])]
    #[TestWith(['stage', null])]
    #[TestWith(['stage', 'technical-specification'])]
    #[TestWith(['children.0.group.stage', ['briefing', 'planning']])]
    #[TestWith(['children.0.group.children.0.card.stage', 'unknown'])]
    #[TestWith(['children.0.group.conditions', ['stage' => 'briefing']])]
    #[TestWith(['children.0.card', ['id' => 'test']])]
    #[TestWith(['conditions', new \stdClass])]
    #[TestWith(['conditions', ['applicableWhen' => null]])]
    #[TestWith(['conditions', ['applicableWhen' => 'Houver usuários.']])]
    #[TestWith(['conditions', ['preferredWhen' => 1]])]
    #[TestWith(['children.0.group.conditions', ['required' => true]])]
    #[TestWith(['children.0.group.conditions', ['requiredWhen' => []]])]
    #[TestWith(['children.0.group.conditions', ['requiredWhen' => true, 'phase' => 'briefing']])]
    #[TestWith(['children.0.group.conditions', ['applicableWhen' => ['card' => 'interaction.channels', 'includes' => 'web']]])]
    #[TestWith(['children.0.group.children.0.card.conditions', ['preferredWhen' => ['Primeira opção.', " \t\n"]]])]
    #[TestWith(['children.0.group.children.0.card.conditions', ['requiredWhen' => ['Outra opção.', false]]])]
    #[TestWith(['children.0.group.children.0.card.conditions', ['applicableWhen' => [['and' => []]]]])]
    #[TestWith(['instructions', null])]
    #[TestWith(['instructions', 'Uma instrução.'])]
    #[TestWith(['instructions', []])]
    #[TestWith(['children.0.group.instructions', ['Primeira.', " \n\t"]])]
    #[TestWith(['children.0.group.instructions', ['Ação' => 'Oriente o preenchimento.']])]
    #[TestWith(['children.0.group.children.0.card.instructions', ['Primeira.', false]])]
    #[TestWith(['children.0.group.children.0.card.instructions', [['card' => 'users.primary-actors']]])]
    #[TestWith(['dependsOn', ['source']])]
    #[TestWith(['children.0.group.dependsOn', ['source']])]
    #[TestWith(['children.0.group.children.0.card.conditions', ['dependsOn' => ['source']]])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', null])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', 'source'])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', []])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', ['source', 'source']])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', ['source', false]])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', ['{{card:source}}']])]
    #[TestWith(['children.0.group.children.0.card.dependsOn', ['con.source']])]
    #[TestWith(['children.0.group.children.0.card.bindings', ['role' => ['card' => 'users.primary-actors']]])]
    #[TestWith(['children.0.group.children.0.card.id', 'con.test'])]
    #[TestWith(['id', 'other'])]
    public function test_invalid_navigation_is_rejected(string $path, mixed $value): void
    {
        $root = [
            'id' => 'root', 'title' => 'Raiz', 'version' => 1,
            'children' => [['group' => [
                'id' => 'inside', 'title' => 'Grupo', 'children' => [['card' => ['id' => 'test']]],
            ]]],
        ];
        if ($path === 'version' && $value === null) {
            unset($root[$path]);
        } else {
            data_set($root, $path, $value);
        }
        $files = new DefinitionFiles(base_path('../definitions'));
        $this->expectException(UnexpectedValueException::class);
        $files->parse('navigation/root.json', 'navigation', json_encode($root, JSON_PRESERVE_ZERO_FRACTION));
    }
}
