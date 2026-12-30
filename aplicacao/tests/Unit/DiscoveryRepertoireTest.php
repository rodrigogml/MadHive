<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Briefing\Service\DiscoveryRepertoire;
use InvalidArgumentException;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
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

    public function test_opening_only_exposes_the_selected_objectives_even_in_a_shared_module(): void
    {
        $opening = $this->repertoire->opening('Preciso conferir as entradas do estoque.', ['product.purpose', 'product.priorities']);
        self::assertSame(['product.purpose', 'product.priorities'], array_column($opening['cards'], 'id'));
        self::assertSame(['/topics/purpose', '/topics/priorities'], array_column($opening['cards'], 'path'));
        self::assertSame([], $opening['templates']);
        self::assertNull($opening['reference']);
        foreach ($opening['cards'] as $card) {
            self::assertNull($card['context']);
            self::assertSame('pending', $card['current']['status']);
        }
        $smaller = $this->repertoire->opening($opening['request'], ['product.purpose']);
        self::assertNotSame($opening['revision'], $smaller['revision']);
    }

    public function test_funcao_do_projeto_tem_resposta_obrigatoria_propria_e_preserva_briefings_anteriores(): void
    {
        $opening = $this->repertoire->opening('Gestão de fotos.', ['product.purpose', 'vision.project-purpose']);
        $cards = array_column($opening['cards'], null, 'id');
        self::assertSame('/topics/purpose', $cards['product.purpose']['path']);
        $card = $cards['vision.project-purpose'];
        self::assertSame('required', $card['requirement']);
        self::assertSame('required', $card['coverage']);
        self::assertSame($cards['product.purpose']['dimension'], $card['dimension']);
        self::assertSame('/topics/projectPurpose', $card['path']);

        $old = $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
        self::assertNotContains($card['id'], array_column($old['cards'], 'id'));
        $this->document['topics']['projectPurpose'] = ['status' => 'pending', 'question' => $card['question']];
        $new = $this->repertoire->inputs($this->document, $this->revision, null, 'Rever');
        self::assertSame($this->document['topics']['projectPurpose'],
            array_column($new['cards'], 'current', 'id')[$card['id']]);
    }

    public function test_briefing_tracks_eight_dimensions_and_distinguishes_required_records_from_required_answers(): void
    {
        $dimensions = [
            'product.purpose', 'product.actors', 'product.priorities', 'product.outlook',
            'operation.channels', 'operation.constraints', 'engineering.context', 'engineering.quality',
        ];
        $opening = $this->repertoire->opening('Quero uma calculadora.', $dimensions, ['engineering.reuse']);
        $cards = array_column($opening['cards'], null, 'id');
        foreach ($dimensions as $id) {
            self::assertSame($id, $cards[$id]['dimension']);
            self::assertSame('required', $cards[$id]['coverage']);
            self::assertSame($id === 'product.outlook' ? 'preferred' : 'required', $cards[$id]['requirement']);
        }
        self::assertSame('low', $cards['product.outlook']['priority']);
        self::assertSame('engineering.context', $cards['engineering.reuse']['dimension']);
        self::assertSame('observe', $cards['engineering.reuse']['requirement']);
        self::assertSame('observe', $cards['engineering.reuse']['investigationRole']);
    }

    public function test_multiple_channels_share_the_interview_dimension_for_each_kind_of_decision(): void
    {
        $facts = [
            ['branch' => 'humanAccess', 'applies' => true],
            ['branch' => 'humanText', 'applies' => true],
            ['branch' => 'machineAccess', 'applies' => true],
        ];
        $cards = $this->repertoire->channelCards([
            ['id' => 'desktop', 'facts' => $facts, 'answers' => []],
            ['id' => 'console', 'facts' => $facts, 'answers' => []],
        ]);
        $expected = [
            'access.multiple-users' => 'product.actors',
            'access.authentication' => 'product.actors',
            'language.locales' => 'operation.channels',
            'language.multilingual' => 'operation.channels',
            'language.rtl' => 'operation.channels',
            'machine.authentication' => 'engineering.context',
        ];
        self::assertCount(2 * count($expected), $cards);
        foreach ($cards as $card) {
            self::assertSame($expected[$card['id']], $card['dimension']);
            self::assertSame('required', $card['requirement']);
            if (in_array($card['id'], ['language.multilingual', 'language.rtl'], true)) {
                self::assertSame('low', $card['priority']);
            } elseif ($card['id'] === 'language.locales') {
                self::assertSame('normal', $card['priority']);
            }
        }
    }

    public function test_opening_cannot_assign_two_roles_to_one_card(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->repertoire->opening('Avaliar um ERP.', ['product.purpose'], ['product.purpose']);
    }

    #[TestWith([[]])]
    #[TestWith([['product.purpose', 'product.purpose']])]
    #[TestWith([['language.rtl']])]
    #[TestWith([['product.purpose', 'machine.authentication']])]
    #[TestWith([['product.purpose', 'feature.inventory']])]
    public function test_opening_requires_known_unconditional_global_objectives(array $ids): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->repertoire->opening('Avaliar um ERP.', $ids);
    }

    public function test_branch_index_and_unknown_or_inactive_facts_need_no_module(): void
    {
        $work = $this->work();
        $work['bindings'][] = [
            'forEach' => '/contexts', 'module' => 'missing-module', 'moduleVersion' => '0.2',
            'when' => ['at' => '/contexts/{context}/notifications/applies', 'label' => 'Notificações'],
            'clarify' => 'Há avisos?', 'targets' => ['notice.send' => ['path' => '/contexts/{context}/notifications/decisions/send']],
        ];
        $this->withWork($work, function (DiscoveryRepertoire $repertoire): void {
            $branches = $repertoire->branches();
            self::assertSame(['humanAccess', 'humanText', 'machineAccess', 'notifications'], array_column($branches, 'id'));
            self::assertSame([
                'id' => 'humanText', 'clarify' => 'Este canal apresenta ou envia textos para pessoas?',
                'cards' => ['language.locales', 'language.multilingual', 'language.rtl'],
            ], $branches[1]);
            self::assertSame([], $repertoire->channelCards([]));
            $known = [[
                'id' => 'desktop',
                'facts' => [['branch' => 'humanAccess', 'applies' => false], ['branch' => 'machineAccess', 'applies' => null]],
                'answers' => [['card' => 'access.authentication', 'value' => true]],
            ]];
            self::assertSame([], $repertoire->channelCards($known));
            $known[0]['facts'][] = ['branch' => 'humanText', 'applies' => true];
            self::assertSame($branches[1]['cards'], array_column($repertoire->channelCards($known), 'id'));
            $known[0]['facts'][] = ['branch' => 'notifications', 'applies' => true];
            $this->expectException(UnexpectedValueException::class);
            $this->expectExceptionMessage('cards/missing-module.json');
            $repertoire->channelCards($known);
        });
    }

    public function test_answers_belong_to_one_channel_and_only_an_active_branch_can_reuse_them(): void
    {
        $known = [
            ['id' => 'desktop', 'facts' => [['branch' => 'humanText', 'applies' => true]], 'answers' => [
                ['card' => 'language.locales', 'value' => ['pt-BR', 'es-AR']],
                ['card' => 'language.multilingual', 'value' => true],
                ['card' => 'language.rtl', 'value' => false],
            ]],
            ['id' => 'console-linux', 'facts' => [['branch' => 'humanText', 'applies' => true]],
                'answers' => [['card' => 'language.rtl', 'value' => null]]],
            ['id' => 'api', 'facts' => [['branch' => 'machineAccess', 'applies' => true]], 'answers' => []],
        ];
        $cards = $this->repertoire->channelCards($known);
        self::assertCount(7, $cards);
        self::assertSame(['pt-BR', 'es-AR'], $cards[0]['current']['value']);
        self::assertTrue($cards[1]['current']['value']);
        self::assertSame(['status' => 'confirmed', 'value' => false, 'source' => 'Declaração do cliente na entrevista.'], $cards[2]['current']);
        self::assertSame('/contexts/desktop/humanText/decisions/rtl', $cards[2]['path']);
        self::assertSame('/contexts/console-linux/humanText/decisions/rtl', $cards[5]['path']);
        self::assertSame('console-linux', $cards[5]['context']);
        self::assertSame(['status' => 'pending', 'question' => $cards[5]['question']], $cards[5]['current']);
        self::assertSame([true, false], array_column($cards[5]['choices'], 'value'));
        self::assertSame('machine.authentication', $cards[6]['id']);
        self::assertSame('pending', $cards[6]['current']['status']);
        $known[0]['facts'][0]['applies'] = false;
        self::assertSame(array_slice($cards, 3), $this->repertoire->channelCards($known));
    }

    #[TestWith(['list', 'access.authentication'])]
    #[TestWith(['card', 'language.locales'])]
    #[TestWith(['card', 'unknown.card'])]
    #[TestWith(['equals', 'false'])]
    #[TestWith(['minItems', 0])]
    #[TestWith(['minItems', null])]
    #[TestWith(['message', '  '])]
    public function test_conflitos_so_podem_reabrir_outra_decisao_do_mesmo_ramo(string $field, mixed $value): void
    {
        $work = self::work();
        $binding = array_column($work['bindings'], null, 'module')['human-text'];
        $binding['conflicts'][0][$field] = $value;
        $work['bindings'] = [$binding];
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('Regra de conflito inválida');
        $this->withWork($work, fn (DiscoveryRepertoire $repertoire) => $repertoire->channelIndex());
    }

    public function test_pistas_privadas_nao_entram_na_revisao(): void
    {
        $binding = array_column(self::work()['bindings'], null, 'module')['human-text'];
        $binding['evidenceHint'] = 'Exclusivo da extração';
        $binding['conflicts'][0]['message'] = 'Somente se houver conflito';
        $input = $this->usingBinding($binding);
        self::assertCount(3, $input['cards']);
        $serialized = json_encode($input, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        self::assertStringNotContainsString($binding['evidenceHint'], $serialized);
        self::assertStringNotContainsString($binding['conflicts'][0]['message'], $serialized);
    }

    public static function invalidBranches(): iterable
    {
        $bindings = array_column(self::work()['bindings'], null, 'module');
        $text = $bindings['human-text'];
        $access = $bindings['human-access'];
        yield 'ramo repetido' => [[$text, $text]];
        yield 'esclarecimento vazio' => [[['clarify' => ' '] + $text]];
        yield 'condição composta' => [[['when' => ['not' => $text['when']]] + $text]];
        yield 'alvo em outro ramo' => [[['when' => $access['when']] + $text]];
        $access['targets']['language.rtl'] = ['path' => '/contexts/{context}/humanAccess/decisions/rtl'];
        yield 'cartão em dois ramos' => [[$text, $access]];
        $text['targets']['language.rtl'] = $text['targets']['language.locales'];
        yield 'destino repetido' => [[$text]];
    }

    #[DataProvider('invalidBranches')]
    public function test_branch_bindings_must_identify_each_decision_unambiguously(array $bindings): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->withWork(['bindings' => $bindings] + self::work(), fn (DiscoveryRepertoire $repertoire) => $repertoire->branches());
    }

    public static function invalidChannels(): iterable
    {
        $channel = ['id' => 'web', 'facts' => [], 'answers' => []];
        $fact = ['branch' => 'humanText', 'applies' => null];
        $answer = ['card' => 'language.rtl', 'value' => false];
        yield 'canal repetido' => [[$channel, $channel]];
        yield 'fato repetido' => [[['facts' => [$fact, $fact]] + $channel]];
        yield 'decisão repetida' => [[['answers' => [$answer, $answer]] + $channel]];
        yield 'ramo ausente' => [[['facts' => [['branch' => 'outro', 'applies' => true]]] + $channel]];
    }

    #[DataProvider('invalidChannels')]
    public function test_channel_evidence_cannot_overwrite_other_answers_or_activate_unknown_branches(array $known): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->repertoire->channelCards($known);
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
            $contract = isset($module->kind) ? $schema : json_decode(file_get_contents(self::DEFINITIONS.'/schemas/card.schema.json'), flags: JSON_THROW_ON_ERROR);
            self::assertTrue($validator->validate($module, $contract)->isValid(), $binding->module);
        }
    }

    #[TestWith(['evidenceHint', '  '])]
    #[TestWith(['conflicts', []])]
    #[TestWith(['conflicts', [['list' => 'language.locales']]])]
    public function test_schema_recusa_pistas_vazias_e_conflitos_incompletos(string $field, mixed $value): void
    {
        $schema = json_decode(file_get_contents(self::DEFINITIONS.'/schemas/repertoire.schema.json'), flags: JSON_THROW_ON_ERROR);
        $work = json_decode(file_get_contents(self::DEFINITIONS.'/repertoires/discovery-briefing.json'), flags: JSON_THROW_ON_ERROR);
        $binding = array_column($work->bindings, null, 'module')['human-text'];
        $binding->$field = json_decode(json_encode($value, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        self::assertFalse((new Validator)->validate($work, $schema)->isValid());
    }

    #[TestWith(['dimension', null])]
    #[TestWith(['dimension', 'Visão de futuro'])]
    #[TestWith(['requirement', null])]
    #[TestWith(['requirement', 'optional'])]
    #[TestWith(['requirement', 'high'])]
    public function test_round_metadata_has_its_own_vocabulary(string $field, ?string $value): void
    {
        $schema = json_decode(file_get_contents(self::DEFINITIONS.'/schemas/repertoire.schema.json'), flags: JSON_THROW_ON_ERROR);
        $work = json_decode(file_get_contents(self::DEFINITIONS.'/repertoires/discovery-briefing.json'), flags: JSON_THROW_ON_ERROR);
        $work->bindings[0]->targets->{'product.outlook'}->{$field} = $value;
        self::assertFalse((new Validator)->validate($work, $schema)->isValid());
    }

    #[TestWith(['dimension', 'product.actors'])]
    #[TestWith(['requirement', 'required'])]
    public function test_round_metadata_does_not_belong_to_the_corporate_card(string $field, string $value): void
    {
        $schema = json_decode(file_get_contents(self::DEFINITIONS.'/schemas/repertoire.schema.json'), flags: JSON_THROW_ON_ERROR);
        $module = json_decode(file_get_contents(self::DEFINITIONS.'/cards/product.json'), flags: JSON_THROW_ON_ERROR);
        $module->cards[0]->{$field} = $value;
        self::assertFalse((new Validator)->validate($module, $schema)->isValid());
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

    private static function work(): array
    {
        return json_decode(file_get_contents(self::DEFINITIONS.'/repertoires/discovery-briefing.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    private function usingBinding(array $changes, ?array $suggestions = null): array
    {
        $work = self::work();
        $binding = array_column($work['bindings'], null, 'module')['human-text'];
        $work['bindings'] = [array_replace($binding, $changes)];
        $work['suggestions'] = $suggestions ?? $work['suggestions'];
        unset($work['reviewOnChange']);

        return $this->withWork($work, fn (DiscoveryRepertoire $repertoire) => $repertoire->inputs(
            $this->document, $this->revision, 'contexts.console-linux.humanText', 'Rever',
        ));
    }

    /** Só o módulo de idiomas está disponível na cópia de teste. */
    private function withWork(array $work, callable $run): mixed
    {
        $root = sys_get_temp_dir().'/repertoire-'.bin2hex(random_bytes(8));
        mkdir($root.'/repertoires', 0700, true);
        mkdir($root.'/cards', 0700);
        copy(self::DEFINITIONS.'/cards/human-text.json', $root.'/cards/human-text.json');
        file_put_contents($root.'/repertoires/discovery-briefing.json', json_encode($work, JSON_THROW_ON_ERROR));
        try {
            return $run(new DiscoveryRepertoire($root));
        } finally {
            unlink($root.'/cards/human-text.json');
            unlink($root.'/repertoires/discovery-briefing.json');
            rmdir($root.'/cards');
            rmdir($root.'/repertoires');
            rmdir($root);
        }
    }
}
