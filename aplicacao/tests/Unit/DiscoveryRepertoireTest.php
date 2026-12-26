<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Briefing\Service\DiscoveryRepertoire;
use InvalidArgumentException;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

final class DiscoveryRepertoireTest extends TestCase
{
    private const DEFINITIONS = __DIR__.'/../../../definitions';

    private const DOCUMENTS = __DIR__.'/../../../mh-docs/discovery';

    private DiscoveryRepertoire $repertoire;

    private array $document;

    private string $revision;

    protected function setUp(): void
    {
        $this->repertoire = new DiscoveryRepertoire;
        $json = file_get_contents(self::DOCUMENTS.'/exemplo-calculadora.json');
        $this->document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $this->revision = hash('sha256', $json);
    }

    public function test_desktop_language_keeps_the_three_decisions_separate_from_suggestions(): void
    {
        $request = "Quero preparar traduções.\nPreserve o terminal.";
        $input = $this->repertoire->inputs($this->document, $this->revision, 'contexts.desktop.humanText', $request);

        self::assertSame(['request', 'project', 'revision', 'reference', 'cards', 'templates', 'scope'], array_keys($input));
        self::assertSame($request, $input['request']);
        self::assertSame('Calculadora de descontos', $input['project']);
        self::assertSame($this->revision, $input['revision']);
        self::assertSame('contexts.desktop.humanText', $input['reference']);
        self::assertStringContainsString($this->document['scope'], $input['scope']);
        self::assertStringContainsString('desktop', $input['scope']);
        self::assertSame(['language.locales', 'language.multilingual', 'language.rtl'], array_column($input['cards'], 'id'));
        self::assertSame([
            '/contexts/desktop/humanText/decisions/languages',
            '/contexts/desktop/humanText/decisions/multilingual',
            '/contexts/desktop/humanText/decisions/rtl',
        ], array_column($input['cards'], 'path'));
        self::assertSame(array_values($this->document['contexts']['desktop']['humanText']['decisions']), array_column($input['cards'], 'current'));
        $rtl = $input['cards'][2];
        self::assertSame([true, false], array_column($rtl['choices'], 'value'));
        self::assertNotEmpty($rtl['sufficiency']['insufficient']);
        self::assertNotEmpty($rtl['question']);
        self::assertNotEmpty($rtl['recommendation']);
        self::assertCount(1, $input['templates']);
        $template = $input['templates'][0];
        self::assertSame(['title', 'context', 'answers'], array_keys($template));
        self::assertSame(array_column($input['cards'], 'id'), array_keys($template['answers']));
        self::assertStringContainsString('pt-BR', $template['answers']['language.locales']);
        self::assertStringContainsString('decidir', $template['answers']['language.rtl']);
    }

    public function test_unfocused_interview_expands_only_applicable_groups_in_each_channel(): void
    {
        $input = $this->repertoire->inputs($this->document, $this->revision, null, 'Rever o Briefing.');
        self::assertNull($input['reference']);
        self::assertCount(19, $input['cards']);
        $cards = array_column($input['cards'], null, 'path');
        self::assertCount(19, $cards);
        self::assertSame('high', $cards['/topics/purpose']['priority']);
        self::assertSame('normal', $cards['/topics/actors']['priority']);
        self::assertSame(['owner', 'approved-document'], $cards['/topics/actors']['sources']);
        self::assertSame(['owner'], $cards['/topics/priorities']['sources']);
        foreach (['desktop', 'console-linux'] as $context) {
            self::assertSame($context, $cards["/contexts/{$context}/humanText/decisions/rtl"]['context']);
            self::assertSame(['product.actors', 'operation.constraints', 'access.authentication'],
                $cards["/contexts/{$context}/humanAccess/decisions/multipleUsers"]['reviewOnChange']);
            self::assertNotEmpty($cards["/contexts/{$context}/humanAccess/decisions/authenticationRequired"]['reviewIf']);
            self::assertArrayNotHasKey("/contexts/{$context}/machineAccess/decisions/authenticationRequired", $cards);
        }
        self::assertCount(1, $input['templates']);
    }

    public function test_global_reference_exposes_only_the_topic_and_preserves_a_pending_hypothesis(): void
    {
        $json = file_get_contents(self::DOCUMENTS.'/madhive.json');
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $revision = strtoupper(hash('sha256', $json));
        $input = $this->repertoire->inputs($document, $revision, 'topics.priorities', 'Quais são as prioridades?');
        self::assertSame($revision, $input['revision']);
        self::assertSame(['product.priorities'], array_column($input['cards'], 'id'));
        self::assertSame('/topics/priorities', $input['cards'][0]['path']);
        self::assertSame($document['topics']['priorities'], $input['cards'][0]['current']);
        self::assertSame([], $input['templates']);
    }

    public function test_desktop_template_requires_the_matching_channel_and_language(): void
    {
        $terminal = $this->repertoire->inputs($this->document, $this->revision, 'contexts.console-linux.humanText', 'Idiomas');
        self::assertSame(['console-linux', 'console-linux', 'console-linux'], array_column($terminal['cards'], 'context'));
        self::assertSame([], $terminal['templates']);

        $this->document['contexts']['desktop']['humanText']['decisions']['languages']['value'] = ['es'];
        $desktop = $this->repertoire->inputs($this->document, $this->revision, 'contexts.desktop.humanText', 'Idiomas');
        self::assertSame(['es'], $desktop['cards'][0]['current']['value']);
        self::assertSame([], $desktop['templates']);
    }

    public function test_an_inactive_group_shows_only_its_justification(): void
    {
        $input = $this->repertoire->inputs($this->document, $this->revision, 'contexts.desktop.machineAccess', 'Integrações');
        self::assertSame([], $input['cards']);
        self::assertSame([], $input['templates']);
        self::assertStringContainsString($this->document['contexts']['desktop']['machineAccess']['basis'], $input['scope']);
    }

    public function test_script_keeps_machine_authentication_and_omits_exempt_topics(): void
    {
        $json = file_get_contents(self::DOCUMENTS.'/exemplo-script.json');
        $document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $revision = hash('sha256', $json);
        $input = $this->repertoire->inputs($document, $revision, null, 'Rever');
        self::assertCount(9, $input['cards']);
        self::assertContains('machine.authentication', array_column($input['cards'], 'id'));
        self::assertSame([], $input['templates']);

        $topic = $this->repertoire->inputs($document, $revision, 'topics.outlook', 'Evolução');
        self::assertSame([], $topic['cards']);
        self::assertStringContainsString($document['topics']['outlook']['reason'], $topic['scope']);
    }

    public function test_unknown_applicability_asks_once_before_any_details(): void
    {
        $this->document['contexts']['desktop']['humanText']['applies'] = null;
        $input = $this->repertoire->inputs($this->document, $this->revision, 'contexts.desktop.humanText', 'Rever');
        self::assertSame([], $input['cards']);
        self::assertSame([], $input['templates']);
        $clarify = 'Este canal apresenta ou envia textos para pessoas?';
        self::assertSame(1, substr_count($input['scope'], $clarify));

        $general = $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
        self::assertCount(16, $general['cards']);
        self::assertSame([], $general['templates']);
        self::assertSame(1, substr_count($general['scope'], $clarify));
    }

    public static function conditions(): iterable
    {
        $yes = ['at' => '/contexts/{context}/humanAccess/applies', 'label' => 'Pessoas'];
        $text = ['at' => '/contexts/{context}/humanText/applies', 'label' => 'Texto'];
        $no = ['not' => $yes];
        $unknown = ['at' => '/contexts/{context}/machineAccess/applies', 'label' => 'Serviços'];
        yield 'todos verdadeiros' => [['all' => [$yes, ['not' => $no]]], true];
        yield 'um falso basta' => [['all' => [$unknown, $no]], false];
        yield 'falta um fato' => [['all' => [$unknown, $yes]], null];
        yield 'todos falsos' => [['any' => [$no, ['not' => $text]]], false];
        yield 'um verdadeiro basta' => [['any' => [$unknown, $yes]], true];
        yield 'negação preserva dúvida' => [['any' => [['not' => $unknown], $no]], null];
    }

    #[DataProvider('conditions')]
    public function test_nested_conditions_keep_three_possible_results(array $rule, ?bool $expected): void
    {
        $this->document['contexts']['console-linux']['machineAccess']['applies'] = null;
        $input = $this->usingBinding(['when' => $rule]);
        self::assertCount($expected === true ? 3 : 0, $input['cards']);
        self::assertSame($expected === null, str_contains($input['scope'], 'Este canal apresenta'));
        self::assertSame($expected === false, str_contains($input['scope'], 'Não se aplica.'));
    }

    public function test_a_reference_outside_the_repertoire_cannot_fall_back_to_the_whole_document(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->repertoire->inputs($this->document, $this->revision, 'contexts.desktop', 'Rever');
    }

    public function test_repertoire_and_selected_modules_match_the_corporate_schema(): void
    {
        $schema = json_decode(file_get_contents(self::DEFINITIONS.'/schemas/repertoire.schema.json'), flags: JSON_THROW_ON_ERROR);
        $work = json_decode(file_get_contents(self::DEFINITIONS.'/repertoires/discovery-briefing.json'), flags: JSON_THROW_ON_ERROR);
        $validator = new Validator;
        self::assertTrue($validator->validate($work, $schema)->isValid());
        foreach ($work->bindings as $binding) {
            $module = json_decode(file_get_contents(self::DEFINITIONS.'/cards/'.$binding->module.'.json'), flags: JSON_THROW_ON_ERROR);
            self::assertTrue($validator->validate($module, $schema)->isValid(), $binding->module);
        }
    }

    public function test_a_template_name_cannot_leave_its_collection(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Identificador de template inválido.');
        $this->usingBinding([], [
            '../human-text' => ['path' => '/contexts/console-linux/humanText/decisions/rtl', 'value' => false],
        ]);
    }

    public function test_a_malformed_revision_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->repertoire->inputs($this->document, 'abc', null, 'Rever');
    }

    public function test_a_different_document_version_is_rejected(): void
    {
        $this->document['schemaVersion'] = '0.0';
        $this->expectException(UnexpectedValueException::class);
        $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
    }

    public function test_a_missing_fact_is_distinct_from_an_unknown_fact(): void
    {
        unset($this->document['contexts']['desktop']['humanText']['applies']);
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('/contexts/desktop/humanText/applies');
        $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
    }

    public function test_a_string_cannot_activate_a_group(): void
    {
        $this->document['contexts']['desktop']['humanText']['applies'] = 'true';
        $this->expectException(UnexpectedValueException::class);
        $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
    }

    public function test_a_decision_must_be_a_record(): void
    {
        $this->document['topics']['purpose'] = null;
        $this->expectException(UnexpectedValueException::class);
        $this->repertoire->inputs($this->document, $this->revision, 'topics.purpose', 'Rever');
    }

    public static function incompatibleModules(): iterable
    {
        yield 'ausente' => [['module' => 'missing-module']];
        yield 'caminho' => [['module' => '../human-text']];
        yield 'versão' => [['moduleVersion' => '0.1']];
        yield 'destinos' => [['targets' => ['other' => ['path' => '/topics/purpose']]]];
    }

    #[DataProvider('incompatibleModules')]
    public function test_incompatible_modules_are_rejected(array $changes): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->usingBinding($changes);
    }

    /** Varia um único vínculo em cópia temporária para exercitar o contrato sem tocar nas definições em uso. */
    private function usingBinding(array $changes, ?array $suggestions = null): array
    {
        $work = json_decode(file_get_contents(self::DEFINITIONS.'/repertoires/discovery-briefing.json'), true, flags: JSON_THROW_ON_ERROR);
        $binding = array_column($work['bindings'], null, 'module')['human-text'];
        $work['bindings'] = [array_replace($binding, $changes)];
        $work['suggestions'] = $suggestions ?? $work['suggestions'];
        unset($work['reviewOnChange']);
        $root = sys_get_temp_dir().'/repertoire-'.bin2hex(random_bytes(8));
        mkdir($root.'/repertoires', 0700, true);
        mkdir($root.'/cards', 0700);
        copy(self::DEFINITIONS.'/cards/human-text.json', $root.'/cards/human-text.json');
        file_put_contents($root.'/repertoires/discovery-briefing.json', json_encode($work, JSON_THROW_ON_ERROR));
        try {
            return (new DiscoveryRepertoire($root))->inputs($this->document, $this->revision, 'contexts.console-linux.humanText', 'Rever');
        } finally {
            unlink($root.'/cards/human-text.json');
            unlink($root.'/repertoires/discovery-briefing.json');
            rmdir($root.'/cards');
            rmdir($root.'/repertoires');
            rmdir($root);
        }
    }
}
