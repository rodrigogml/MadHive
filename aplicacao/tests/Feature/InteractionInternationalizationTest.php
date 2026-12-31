<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class InteractionInternationalizationTest extends TestCase
{
    private const ID = 'interaction.internationalization';

    public function test_briefing_covers_languages_and_regional_formats_even_without_a_visual_interface(): void
    {
        $briefing = (new NavigationCatalog)->read(NavigationStage::Briefing);
        $dimension = array_column($briefing['dimensions'], null, 'id')['quality-standards'];
        $link = array_column(array_column($dimension['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($link['conditions']['requiredWhen']);
        $alternatives = $link['conditions']['applicableWhen'];
        self::assertCount(3, $alternatives);
        self::assertStringContainsString('{{card:interaction.channels}}', $alternatives[0]);

        $card = array_column($briefing['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $examples = $card['sufficiency']['examples'];
        self::assertContains('insufficient', array_column($examples, 'evaluation'));
        $directions = [];
        foreach ($examples as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                foreach ($example['answer'] as $context) {
                    $directions[] = is_string($context->direction) ? $context->direction : 'other';
                }
            }
        }
        self::assertEqualsCanonicalizing(['ltr', 'rtl', 'by-language', 'not-applicable', 'other'], array_values(array_unique($directions)));
    }

    public function test_answer_distinguishes_an_absent_language_from_a_missing_decision_and_accepts_mixed_directions(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $panel = (object) [
            'context' => 'Atendimento',
            'languages' => ['pt-BR'],
            'direction' => (object) ['other' => 'Painel LTR com mensagens em RTL.'],
            'regionalFormats' => 'Brasil',
            'preparation' => 'Preparar a tradução para espanhol.',
        ];
        $display = (object) [
            'context' => 'Mostrador numérico',
            'languages' => 'not-applicable',
            'direction' => 'not-applicable',
            'regionalFormats' => 'Brasil',
            'preparation' => 'Nenhuma adicional.',
        ];
        self::assertTrue($validator->validate([$panel, $display], $schema)->isValid());

        $invalid = [null, [], $panel, [null], [$panel, $panel], [(object) ((array) $panel + ['extra' => true])]];
        foreach ($panel as $field => $value) {
            $missing = clone $panel;
            unset($missing->$field);
            $invalid[] = [$missing];
            $invalidValues = match ($field) {
                'languages' => ['pt-BR', [], ['pt-BR', 'pt-BR'], [' '], [null]],
                'direction' => ['mixed', (object) ['other' => ' '], (object) ['other' => 'Texto', 'extra' => true]],
                default => [],
            };
            foreach ([null, false, 1, " \t\n", ...$invalidValues] as $invalidValue) {
                $context = clone $panel;
                $context->$field = $invalidValue;
                $invalid[] = [$context];
            }
        }
        foreach ($invalid as $answer) {
            self::assertFalse($validator->validate($answer, $schema)->isValid(), json_encode($answer));
        }
    }
}
