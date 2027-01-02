<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class ProductSecurityGuaranteesTest extends TestCase
{
    private const ID = 'security.product-guarantees';

    public function test_security_guarantees_belong_to_the_constitution_when_a_product_risk_or_requirement_applies(): void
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
            'scope.functional-scope', 'data.privacy', 'access.control', 'compliance.requirements',
        ], $position['dependsOn']);
        [$validity, $isolation, $requirement] = $position['conditions']['applicableWhen'];
        self::assertStringContainsString('{{card:scope.functional-scope}}', $validity);
        self::assertStringContainsString('ambientes', $isolation);
        self::assertStringContainsString('{{card:compliance.requirements}}', $requirement);
        $guidance = implode(' ', $position['instructions']);
        foreach (['audit.operations', 'operation.diagnostic-guarantees', 'technology.integrations', 'constraints.technical'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $guidance);
        }
    }

    public function test_examples_distinguish_protection_from_permissions_auditing_and_unexamined_absence(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        $validator = new Validator;
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $withoutGuarantees = $evaluations = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            $answer = $example['answer'];
            self::assertTrue($validator->validate($answer, $schema)->isValid(), $example['reason']);
            if ($example['evaluation'] === 'sufficient') {
                self::assertSame($answer->hasSpecificGuarantees, isset($answer->guarantees));
            }
            if (! $answer->hasSpecificGuarantees) {
                $withoutGuarantees[] = $example['evaluation'];

                continue;
            }
            foreach ($answer->guarantees as $item) {
                $evaluations[$item->guarantee] = $example['evaluation'];
            }
        }
        self::assertContains('sufficient', $withoutGuarantees);
        self::assertContains('insufficient', $withoutGuarantees);
        self::assertSame('insufficient', $evaluations['Apenas o gerente pode editar um pagamento.']);
        self::assertSame('insufficient', $evaluations['Registrar todas as alterações para conferência.']);
        self::assertSame('insufficient', $evaluations['Seguir OWASP.']);
    }

    public function test_payment_examples_distinguish_a_limited_exception_from_an_undefined_waiver(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $cases = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            foreach ($example['answer']->guarantees ?? [] as $item) {
                if (str_contains($item->guarantee, 'Qualquer edição de um pagamento aprovado')) {
                    self::assertStringContainsString('após nova aprovação', $item->guarantee);
                    $cases[$example['evaluation']] = $item->exceptions;
                }
            }
        }
        self::assertStringContainsString('apenas o texto de uma observação interna', $cases['sufficient']);
        self::assertStringContainsString('valor ou o favorecido exige nova aprovação', $cases['sufficient']);
        self::assertStringContainsString('Correções administrativas', $cases['insufficient']);
    }

    public function test_a_security_guarantee_requires_scope_risk_and_rule_and_accepts_references_and_exceptions(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = [
            'scope' => 'Pagamentos', 'risk' => 'Pagar a outro favorecido.',
            'guarantee' => 'A troca do favorecido exige nova aprovação.',
        ];
        $other = [
            'scope' => 'Demonstração', 'risk' => 'Contato com clientes reais.',
            'guarantee' => 'Restringir o envio de mensagens aos destinatários de teste.',
            'reference' => 'Manual de demonstração, seção 3.',
            'exceptions' => 'A equipe de treinamento também pode receber mensagens para validação interna.',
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
