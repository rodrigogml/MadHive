<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class NavigationDependencyTest extends TestCase
{
    private FilesystemAdapter $disk;

    private NavigationCatalog $catalog;

    protected function setUp(): void
    {
        parent::setUp();
        $this->disk = Storage::fake('knowledge-dependencies');
        File::copyDirectory(base_path('../definitions/schemas'), $this->disk->path('schemas'));
        $card = json_decode(file_get_contents(base_path('../definitions/cards/vision.project-purpose.json')), true);
        foreach (['a', 'b', 'c', 'd', 'unused'] as $id) {
            $this->disk->put("cards/$id.json", json_encode(['id' => $id] + $card, JSON_THROW_ON_ERROR));
        }
        $this->catalog = new NavigationCatalog($this->disk->path(''));
        $this->app->instance(NavigationCatalog::class, $this->catalog);
    }

    public function test_links_in_both_directions_do_not_create_dependencies(): void
    {
        $this->dimension('first', [['card' => ['id' => 'a', 'instructions' => ['Considere {{card:b}}.']]]]);
        $this->dimension('second', [
            ['card' => ['id' => 'b', 'conditions' => ['applicableWhen' => ['Se {{card:a}} for pertinente.']]]],
            ['card' => ['id' => 'c', 'dependsOn' => ['b', 'a']]],
            ['card' => ['id' => 'd', 'dependsOn' => ['a', 'c']]],
        ]);

        self::assertSame(0, Artisan::call('knowledge:validate', ['--json' => true]));
        self::assertSame(['valid' => true, 'dimensions' => 2, 'cards' => 4, 'issues' => []],
            json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_a_dependency_needs_a_valid_card_and_a_position_in_the_tree(): void
    {
        $this->dimension('first', [
            ['group' => ['id' => 'nested', 'title' => 'Grupo', 'children' => [
                ['card' => ['id' => 'a', 'dependsOn' => ['a', 'unused', 'missing', 'b']]],
            ]]],
            ['card' => ['id' => 'b']],
        ]);
        $this->disk->put('cards/b.json', '{');
        $report = $this->catalog->validate();

        self::assertFalse($report['valid']);
        self::assertSame(['definition.invalid', 'dependency.self', 'dependency.missing', 'dependency.missing', 'dependency.missing'],
            array_column($report['issues'], 'code'));
        self::assertStringContainsString('first › nested › a', $report['issues'][1]['message']);
        self::assertStringContainsString('unused', $report['issues'][2]['message']);
        self::assertStringContainsString('missing', $report['issues'][3]['message']);
        self::assertStringContainsString('dependência b', $report['issues'][4]['message']);
        self::assertSame(array_column($report['issues'], 'message'), $this->catalog->read()['warnings']);
        self::assertSame('{', $this->disk->get('cards/b.json'));
    }

    public function test_cycle_across_dimensions_reports_only_the_chain_and_fails_the_command(): void
    {
        $this->dimension('first', [
            ['card' => ['id' => 'd', 'dependsOn' => ['a']]],
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
        ]);
        $this->dimension('second', [
            ['card' => ['id' => 'b', 'dependsOn' => ['c']]],
            ['card' => ['id' => 'c', 'dependsOn' => ['a']]],
        ]);

        self::assertSame(1, Artisan::call('knowledge:validate', ['--json' => true]));
        $report = json_decode(Artisan::output(), true, flags: JSON_THROW_ON_ERROR);
        self::assertFalse($report['valid']);
        self::assertCount(1, $report['issues']);
        self::assertSame('dependency.cycle', $report['issues'][0]['code']);
        self::assertStringEndsWith('a → b → c → a', $report['issues'][0]['message']);
        self::assertCount(4, $this->catalog->read()['cards']);
        $this->artisan('knowledge:validate')->expectsOutputToContain('a → b → c → a')->assertFailed();
    }

    public function test_a_shared_card_can_be_reached_via_another_position_after_all_its_dependencies(): void
    {
        $this->dimension('first', [
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'dependsOn' => ['a']]],
        ]);
        $this->dimension('second', [
            ['card' => ['id' => 'a', 'dependsOn' => ['c', 'd']]],
            ['card' => ['id' => 'c', 'dependsOn' => ['d']]],
            ['card' => ['id' => 'd']],
        ]);

        $report = $this->catalog->validate();
        self::assertTrue($report['valid']);
        self::assertSame(4, $report['cards']);
        self::assertSame(['dependency.alternative'], array_column($report['issues'], 'code'));
        self::assertSame('warning', $report['issues'][0]['severity']);
        $this->artisan('knowledge:validate')->expectsOutputToContain('a → b → a')->assertSuccessful();
    }

    public function test_a_partially_resolved_alternative_cannot_hide_a_blocking_cycle(): void
    {
        $this->dimension('root', [
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'dependsOn' => ['a']]],
            ['card' => ['id' => 'a', 'dependsOn' => ['c', 'b']]],
            ['card' => ['id' => 'c']],
        ]);

        $report = $this->catalog->validate();
        self::assertFalse($report['valid']);
        self::assertSame(['dependency.cycle'], array_column($report['issues'], 'code'));
    }

    public function test_missing_or_empty_navigation_cannot_be_certified(): void
    {
        foreach ([$this->catalog, new NavigationCatalog($this->disk->path('absent'))] as $catalog) {
            $report = $catalog->validate();
            self::assertFalse($report['valid']);
            self::assertSame(['definition.invalid'], array_column($report['issues'], 'code'));
        }
    }

    public function test_an_excluded_branch_cannot_be_used_as_an_escape_from_a_cycle(): void
    {
        $this->dimension('root', [
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'dependsOn' => ['a']]],
            ['group' => ['id' => 'disabled', 'title' => 'Excluído', 'conditions' => ['applicableWhen' => false],
                'children' => [['card' => ['id' => 'a']]]]],
        ]);
        self::assertSame(['dependency.cycle'], array_column($this->catalog->validate()['issues'], 'code'));
    }

    public function test_a_prerequisite_excluded_everywhere_does_not_block_its_dependents(): void
    {
        $this->dimension('root', [
            ['card' => ['id' => 'a', 'dependsOn' => ['b']]],
            ['card' => ['id' => 'b', 'dependsOn' => ['a'], 'conditions' => ['applicableWhen' => false]]],
        ]);
        self::assertSame([], $this->catalog->validate()['issues']);
    }

    private function dimension(string $id, array $children): void
    {
        $this->disk->put("navigation/$id.json", json_encode([
            'id' => $id, 'title' => 'Dimensão', 'version' => 1, 'stage' => 'briefing', 'children' => $children,
        ], JSON_THROW_ON_ERROR));
    }
}
