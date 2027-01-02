<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class NavigationStageTest extends TestCase
{
    public function test_stages_in_the_navigation_schema_match_the_workflow_order(): void
    {
        $schema = json_decode(file_get_contents(base_path('../definitions/schemas/navigation.schema.json')), true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(array_column(NavigationStage::cases(), 'value'), $schema['$defs']['stage']['enum']);
    }

    public function test_the_filtered_endpoint_keeps_the_original_paths_and_dependencies_in_the_catalog(): void
    {
        $url = '/api/knowledge/navigation';
        $this->getJson("$url?stage=briefing")->assertUnauthorized();
        $this->actingAs(new User);
        $catalog = $this->getJson($url)->assertOk()->json();
        $briefing = $this->getJson("$url?stage=briefing")->assertOk()->assertJsonPath('warnings', [])->json();
        $constitution = $this->getJson("$url?stage=constitution")->assertOk()->assertJsonPath('warnings', [])->json();

        self::assertContains('constraints.operating-cost', array_column($briefing['cards'], 'id'));
        self::assertNotContains('constraints.technical', array_column($briefing['cards'], 'id'));
        $original = array_column($catalog['dimensions'], null, 'id')['constraints'];
        $originalRefs = array_column(array_column($original['children'], 'card'), null, 'id');
        $ref = $originalRefs['constraints.technical'];
        $filtered = array_column($constitution['dimensions'], null, 'id')['constraints'];
        $filteredRefs = array_column(array_column($filtered['children'], 'card'), null, 'id');
        self::assertContains('constraints.operating-cost', $ref['dependsOn']);
        self::assertSame($ref, $filteredRefs['constraints.technical']);
        self::assertArrayHasKey('constraints.operating-cost', $originalRefs);
        self::assertArrayNotHasKey('constraints.operating-cost', $filteredRefs);
        self::assertNotContains('constraints.operating-cost', array_column($constitution['cards'], 'id'));
        self::assertContains('constraints.technical', array_column($constitution['cards'], 'id'));
        foreach (['stage=unknown', 'stage=', 'stage[]=briefing'] as $query) {
            $this->getJson("$url?$query")->assertUnprocessable()->assertJsonValidationErrors('stage');
        }
    }

    public function test_a_nested_override_preserves_ancestors_and_removes_unrelated_positions_and_empty_groups(): void
    {
        $shared = ['card' => ['id' => 'a']];
        $nested = ['group' => ['id' => 'nested', 'title' => 'Dentro', 'children' => [$shared]]];
        $branch = ['group' => [
            'id' => 'work', 'title' => 'Trabalho', 'stage' => 'specification',
            'instructions' => ['Conserve esta instrução.'],
            'children' => [$nested, ['card' => ['id' => 'b', 'stage' => 'planning']]],
        ]];
        $catalog = $this->catalog([$shared, $branch, ['card' => ['id' => 'c']]]);
        $all = $catalog->read();
        $briefing = $catalog->read(NavigationStage::Briefing);
        $spec = $catalog->read(NavigationStage::Specification);
        $plan = $catalog->read(NavigationStage::Planning);
        $empty = $catalog->read(NavigationStage::Constitution);

        self::assertSame([], $all['warnings']);
        self::assertCount(3, $all['cards']);
        self::assertSame(['a', 'c'], array_column($briefing['cards'], 'id'));
        self::assertSame([$shared, ['card' => ['id' => 'c']]], $briefing['dimensions'][0]['children']);
        self::assertSame(['a'], array_column($spec['cards'], 'id'));
        self::assertSame($briefing['cards'][0]['reviewRevision'], $spec['cards'][0]['reviewRevision']);
        self::assertSame($catalog->review('a')['revision'], $spec['cards'][0]['reviewRevision']);
        $work = $spec['dimensions'][0]['children'][0]['group'];
        self::assertSame([$nested], $work['children']);
        self::assertSame($branch['group']['instructions'], $work['instructions']);
        self::assertSame(['b'], array_column($plan['cards'], 'id'));
        self::assertSame([$branch['group']['children'][1]], $plan['dimensions'][0]['children'][0]['group']['children']);
        self::assertSame(['dimensions' => [], 'cards' => [], 'warnings' => []], $empty);
    }

    public function test_a_position_without_stage_is_reported_and_never_silently_assigned_to_the_briefing(): void
    {
        $catalog = $this->catalog([
            ['card' => ['id' => 'a']],
            ['card' => ['id' => 'b', 'stage' => 'constitution']],
        ], null);
        $report = $catalog->validate();
        self::assertFalse($report['valid']);
        self::assertSame(['stage.missing'], array_column($report['issues'], 'code'));
        self::assertStringContainsString('root › a', $report['issues'][0]['message']);
        self::assertCount(2, $catalog->read()['cards']);
        self::assertSame([], $catalog->read(NavigationStage::Briefing)['cards']);
        self::assertSame(['b'], array_column($catalog->read(NavigationStage::Constitution)['cards'], 'id'));
    }

    public function test_a_future_stage_cannot_satisfy_an_earlier_dependency_even_without_a_cycle(): void
    {
        $catalog = $this->catalog([
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'stage' => 'planning']],
            ['group' => ['id' => 'alternative', 'title' => 'Alternativa', 'children' => [
                ['card' => ['id' => 'b', 'conditions' => ['applicableWhen' => false]]],
            ]]],
        ]);
        $report = $catalog->validate();
        self::assertFalse($report['valid']);
        self::assertSame(['dependency.future'], array_column($report['issues'], 'code'));
        self::assertStringContainsString('root › a (briefing)', $report['issues'][0]['message']);
        self::assertStringContainsString('planning', $report['issues'][0]['message']);
        $this->app->instance(NavigationCatalog::class, $catalog);
        $this->artisan('knowledge:validate')->expectsOutputToContain('planning')->assertFailed();
    }

    public function test_a_reachable_same_stage_position_or_an_earlier_answer_satisfies_a_dependency(): void
    {
        $catalog = $this->catalog([
            ['card' => ['id' => 'a', 'stage' => 'constitution', 'dependsOn' => ['b', 'c']]],
            ['card' => ['id' => 'b', 'stage' => 'planning']],
            ['group' => ['id' => 'alternative', 'title' => 'Alternativa', 'children' => [
                ['card' => ['id' => 'b', 'stage' => 'constitution', 'dependsOn' => ['c']]],
            ]]],
            ['card' => ['id' => 'c']],
        ]);
        self::assertSame([], $catalog->validate()['issues']);
    }

    public function test_a_cycle_with_an_exit_only_in_planning_cannot_unlock_the_briefing(): void
    {
        $catalog = $this->catalog([
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'dependsOn' => ['a']]],
            ['group' => ['id' => 'alternative', 'title' => 'Alternativa', 'children' => [
                ['card' => ['id' => 'a', 'stage' => 'planning']],
            ]]],
        ]);
        $report = $catalog->validate();
        self::assertFalse($report['valid']);
        self::assertContains('dependency.future', array_column($report['issues'], 'code'));
    }

    private function catalog(array $children, ?string $stage = 'briefing'): NavigationCatalog
    {
        $disk = Storage::fake('navigation-stages');
        File::copyDirectory(base_path('../definitions/schemas'), $disk->path('schemas'));
        $source = json_decode(file_get_contents(base_path('../definitions/cards/vision.project-purpose.json')), true, flags: JSON_THROW_ON_ERROR);
        foreach (['a', 'b', 'c'] as $id) {
            $disk->put("cards/$id.json", json_encode(['id' => $id] + $source, JSON_THROW_ON_ERROR));
        }
        $root = ['id' => 'root', 'title' => 'Raiz', 'version' => 1, 'children' => $children];
        if ($stage !== null) {
            $root['stage'] = $stage;
        }
        $disk->put('navigation/root.json', json_encode($root, JSON_THROW_ON_ERROR));

        return new NavigationCatalog($disk->path(''));
    }
}
