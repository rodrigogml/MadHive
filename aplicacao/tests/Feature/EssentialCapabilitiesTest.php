<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\CardAnswerSchema;
use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use Opis\JsonSchema\Validator;
use Tests\TestCase;

final class EssentialCapabilitiesTest extends TestCase
{
    private const ID = 'interaction.essential-capabilities';

    public function test_essential_capabilities_are_conditional_in_the_constitution_only(): void
    {
        $catalog = new NavigationCatalog;
        $briefing = $catalog->read(NavigationStage::Briefing);
        $constitution = $catalog->read(NavigationStage::Constitution);
        self::assertNotContains(self::ID, array_column($briefing['cards'], 'id'));
        self::assertContains(self::ID, array_column($constitution['cards'], 'id'));
        $root = array_column($constitution['dimensions'], null, 'id')['interfaces-channels'];
        $position = array_column(array_column($root['children'], 'card'), null, 'id')[self::ID];
        self::assertTrue($position['conditions']['requiredWhen']);
        self::assertCount(2, $position['conditions']['applicableWhen']);
        self::assertEqualsCanonicalizing([
            'interaction.channel-interfaces', 'scope.functional-scope', 'constraints.technical', 'interaction.accessibility',
        ], $position['dependsOn']);
        $instructions = implode(' ', $position['instructions']);
        foreach (['interaction.channel-coverage', 'interaction.channel-connectivity', 'access.control', 'vision.product-principles'] as $id) {
            self::assertStringContainsString('{{card:'.$id.'}}', $instructions);
        }
    }

    public function test_examples_distinguish_a_complete_task_a_safe_stop_and_an_unauthorized_alternative(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        self::assertArrayNotHasKey('version', $card);
        self::assertSame('interaction.channels', $card['sourceAnswer']['items']['properties']['channel']['openEnum']);
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $evaluations = [];
        foreach ($card['sufficiency']['examples'] as $example) {
            self::assertTrue($validator->validate($example['answer'], $schema)->isValid(), $example['reason']);
            foreach ($example['answer'] as $row) {
                $evaluations[$row->minimum] = $example['evaluation'];
            }
        }
        self::assertSame('sufficient', $evaluations['Consultar o edital, preencher a inscrição, corrigir erros, enviar e obter o protocolo.']);
        self::assertSame('sufficient', $evaluations['Preservar a conferência concluída e indicar que a remessa ainda aguarda a etiqueta.']);
        self::assertSame('insufficient', $evaluations['O portal deverá abrir.']);
        self::assertSame('insufficient', $evaluations['O usuário poderá acessar diretamente o sistema.']);
    }

    public function test_a_named_interface_can_have_multiple_conditions_and_optional_limitations(): void
    {
        $card = array_column((new NavigationCatalog)->read()['cards'], null, 'id')[self::ID];
        $schema = CardAnswerSchema::forValue($card['answer'], null);
        $validator = new Validator;
        $row = [
            'channel' => 'mobile', 'interface' => 'Coletor', 'condition' => 'Câmera indisponível.',
            'minimum' => 'Identificar o produto pelo código.', 'rationale' => 'Permitir a contagem.',
        ];
        $other = ['condition' => 'Leitor desconectado.', 'limitations' => 'A captura automática pode ser suspensa.'] + $row;
        self::assertTrue($validator->validate([(object) $row, (object) $other], $schema)->isValid());
        $custom = ['channel' => (object) ['other' => 'Coletor industrial']] + $row;
        self::assertTrue($validator->validate([(object) $custom], $schema)->isValid());

        $invalid = [null, [], (object) $row, [null], [(object) $row, (object) $row], [(object) (['extra' => 'x'] + $row)]];
        foreach (array_keys($row) as $field) {
            $invalid[] = [(object) array_diff_key($row, [$field => true])];
        }
        foreach (array_keys($other) as $field) {
            $invalid[] = [(object) ([$field => " \t"] + $other)];
            $invalid[] = [(object) ([$field => null] + $other)];
        }
        foreach ($invalid as $value) {
            self::assertFalse($validator->validate($value, $schema)->isValid(), json_encode($value));
        }
    }
}
