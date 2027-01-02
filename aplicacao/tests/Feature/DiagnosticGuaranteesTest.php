<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class DiagnosticGuaranteesTest extends TestCase
{
    private const ID = 'operation.diagnostic-guarantees';

    public function test_diagnosis_is_conditional_in_the_constitution_and_can_be_needed_without_monitoring(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $constitution = $catalog->read(NavigationStage::Constitution);
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['quality-standards'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($position['conditions']['requiredWhen']);
        self::assertEqualsCanonicalizing([
            'scope.functional-scope', 'data.privacy', 'operation.observability',
        ], $position['dependsOn']);
        [$uncertainty, $monitoring] = $position['conditions']['applicableWhen'];
        self::assertStringContainsString('{{card:scope.functional-scope}}', $uncertainty);
        self::assertStringNotContainsString('{{card:operation.observability}}', $uncertainty);
        self::assertStringContainsString('{{card:operation.observability}}', $monitoring);
        $instructions = implode(' ', $position['instructions']);
        foreach (['technology.integrations', 'technology.architectural-boundaries', 'access.control', 'audit.operations', 'compliance.requirements'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_examples_distinguish_uncertain_payments_from_refusals_and_allow_confirmed_absence(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $evaluations = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasSpecificGuarantees, isset($answer->guarantees), $example['reason']);
            }
            $evaluations[$answer->guarantees[0]->scope ?? 'absence'] = $example['evaluation'];
        }
        self::assertSame('sufficient', $evaluations['Cobranças por cartão']);
        self::assertSame('insufficient', $evaluations['Cobranças']);
        self::assertSame('insufficient', $evaluations['Importação noturna']);
        self::assertSame('sufficient', $evaluations['absence']);
    }

    public function test_a_guarantee_requires_scope_evidence_and_rationale_and_allows_optional_correlation_and_limits(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = [
            'scope' => 'Importação', 'evidence' => 'Distinguir interrupção de conclusão parcial.',
            'rationale' => 'Determinar se a importação precisa ser retomada.',
        ];
        $other = [
            'scope' => 'Pagamento', 'evidence' => 'Distinguir recusa de ausência de confirmação.',
            'correlation' => 'Associar as respostas à tentativa original.', 'limits' => 'Omitir o cartão completo.',
            'rationale' => 'Evitar duplicidade.',
        ];
        $answer = static fn (array ...$rows): object => (object) [
            'hasSpecificGuarantees' => true, 'guarantees' => array_map(static fn (array $row) => (object) $row, $rows),
        ];
        self::assertTrue($validator->validate($answer($row, $other), $schema)->isValid());
        $invalid = [
            null, (object) [], (object) ['hasSpecificGuarantees' => 'false'], (object) ['hasSpecificGuarantees' => null],
            (object) ['hasSpecificGuarantees' => false, 'extra' => 1], $answer(), $answer($row, $row),
            $answer(['extra' => 'x'] + $row),
        ];
        foreach (array_keys($row) as $field) {
            $invalid[] = $answer(array_diff_key($row, [$field => true]));
        }
        foreach (array_keys($other) as $field) {
            $invalid[] = $answer([$field => " \t"] + $other);
            $invalid[] = $answer([$field => null] + $other);
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
