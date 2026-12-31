<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class TechnologyResourcesTest extends TestCase
{
    private const ID = 'technology.resources';

    public function test_briefing_examples_distinguish_confirmed_absence_of_indications_from_pending_confirmation(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['technical-context'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertSame(['requiredWhen' => true], $link['conditions']);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $withoutResources = [];
        $withResources = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasIndicatedResources, isset($answer->resources), $example['reason']);
            }
            if ($answer->hasIndicatedResources && isset($answer->resources)) {
                $withResources[] = $example['evaluation'];
            } elseif (! $answer->hasIndicatedResources && ! isset($answer->resources)) {
                $withoutResources[] = $example['evaluation'];
            }
        }

        // A ausência de indicações precisa estar confirmada, mesmo quando há uma proibição.
        self::assertContains('sufficient', $withoutResources);
        self::assertContains('insufficient', $withoutResources);
        self::assertContains('sufficient', $withResources);
        self::assertContains('insufficient', $withResources);
    }

    public function test_a_ban_on_public_cloud_does_not_imply_a_choice_of_infrastructure(): void
    {
        $cards = array_column((new NavigationCatalog)->read()['cards'], null, 'id');
        $examples = $cards[self::ID]['sufficiency']['examples'];
        $situations = array_filter($examples, static fn (array $example) => str_contains($example['reason'], 'nuvem pública'));
        $negative = array_filter($situations, static fn (array $example) => ! $example['answer']->hasIndicatedResources);
        self::assertContains('sufficient', array_column($negative, 'evaluation'));
        self::assertContains('insufficient', array_column($negative, 'evaluation'));

        $mixed = array_find($situations, static fn (array $example) => $example['evaluation'] === 'sufficient'
            && $example['answer']->hasIndicatedResources);
        self::assertNotNull($mixed);
        self::assertSame(['PostgreSQL'], array_column($mixed['answer']->resources, 'resource'));

        $rules = $cards['constraints.technical']['sufficiency']['examples'];
        $hosting = array_find($rules, static fn (array $example) => $example['evaluation'] === 'sufficient'
            && in_array('Hospedagem do sistema', array_column($example['answer']->restrictions ?? [], 'scope'), true));
        self::assertNotNull($hosting);
        self::assertCount(1, $hosting['answer']->restrictions);
        self::assertSame('forbidden', $hosting['answer']->restrictions[0]->nature);
        self::assertStringContainsString('nuvem pública', $hosting['answer']->restrictions[0]->restriction);
    }

    public function test_resources_require_a_boolean_and_distinct_rows_with_a_resource_and_its_purpose(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $portal = (object) ['resource' => 'TypeScript', 'purpose' => 'Implementar o portal do cliente.'];
        $admin = (object) ['resource' => 'TypeScript', 'purpose' => 'Implementar o painel administrativo.'];
        $answer = (object) ['hasIndicatedResources' => true, 'resources' => [$portal, $admin]];
        self::assertTrue($validator->validate($answer, $schema)->isValid());

        foreach ([
            null, (object) [], (object) ['resources' => [$portal]],
            (object) ['hasIndicatedResources' => null], (object) ['hasIndicatedResources' => 'false'],
            (object) ['hasIndicatedResources' => false, 'other' => true],
        ] as $invalid) {
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }

        foreach ([
            null, [], [null], [$portal, $portal],
            [(object) ['resource' => 'PHP']], [(object) ['purpose' => 'Gerar relatórios.']],
            [(object) ['resource' => ' ', 'purpose' => 'Gerar relatórios.']],
            [(object) ['resource' => 'PHP', 'purpose' => ' ']],
            [(object) ['resource' => 'PHP', 'purpose' => 'Gerar relatórios.', 'existing' => true]],
        ] as $rows) {
            $invalid = (object) ['hasIndicatedResources' => true, 'resources' => $rows];
            self::assertFalse($validator->validate($invalid, $schema)->isValid(), json_encode($invalid));
        }
    }
}
