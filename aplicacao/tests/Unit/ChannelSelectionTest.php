<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Briefing\Service\DiscoveryRepertoire;
use InvalidArgumentException;
use MadHive\KnowledgeLab\ChannelSelection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Investigation.php';
require_once __DIR__.'/../../../tools/knowledge-lab/ChannelSelection.php';

final class ChannelSelectionTest extends TestCase
{
    private const LANGUAGES = '/contexts/desktop/humanText/decisions/languages';

    private const MULTILINGUAL = '/contexts/desktop/humanText/decisions/multilingual';

    private const RTL = '/contexts/desktop/humanText/decisions/rtl';

    private const API_AUTH = '/contexts/api/machineAccess/decisions/authenticationRequired';

    private ChannelSelection $selector;

    protected function setUp(): void
    {
        $this->selector = new ChannelSelection;
    }

    private static function channel(string $id, string $evidence, array $facts = [], array $answers = [], bool $active = true): array
    {
        return [
            'id' => $id, 'active' => $active, 'evidence' => $evidence,
            'facts' => array_map(static fn ($branch, $applies) => compact('branch', 'applies'), array_keys($facts), $facts),
            'answers' => array_map(static fn ($card, $value) => compact('card', 'value'), array_keys($answers), $answers),
        ];
    }

    private function apply(array $delta, string $statement, ?array $previous = null): array
    {
        return $this->selector->apply($previous['known'] ?? [], $delta, $statement, $previous['cards'] ?? []);
    }

    public function test_silencio_sobre_canais_nao_cria_canais_nem_perguntas(): void
    {
        $result = $this->apply([], 'Quero organizar as fotos do bairro.');
        self::assertSame([], $result['known']);
        self::assertSame([], $result['cards']);
        self::assertSame([], $result['trace']['selection']);
        self::assertSame([], $result['trace']['clarify']);
    }

    public function test_relatorio_sem_acesso_humano_abre_idiomas_e_nao_presume_integracao(): void
    {
        $statement = 'O script gera relatórios em português do Brasil. Ninguém acessa o script.';
        $delta = [self::channel('script', $statement, ['humanAccess' => false, 'humanText' => true],
            ['language.locales' => ['pt-BR']])];
        $result = $this->apply($delta, $statement);
        $selection = $result['trace']['selection']['script'];
        self::assertSame(['access.multiple-users', 'access.authentication'], $selection['skip']);
        self::assertSame(['language.locales'], $selection['use']);
        self::assertSame(['language.multilingual', 'language.rtl'], $selection['ask']);
        self::assertSame(['machine.authentication'], $selection['wait']);
        self::assertSame(['machineAccess'], array_keys($result['trace']['clarify']['script']));
        self::assertSame($delta, $result['trace']['delta']);
        self::assertSame(array_keys($result['cards']), $result['trace']['sent']);
        self::assertCount(3, $result['cards']);
    }

    public function test_o_mesmo_cartao_em_dois_canais_preserva_negativas_e_envia_so_mudancas(): void
    {
        $desktop = self::channel('desktop', 'janela sem RTL', ['humanText' => true], ['language.rtl' => false]);
        $console = self::channel('console-linux', 'terminal com RTL', ['humanText' => true], ['language.rtl' => true]);
        $first = $this->apply([$desktop, $console], 'Preciso de janela sem RTL e terminal com RTL.');
        $terminal = '/contexts/console-linux/humanText/decisions/rtl';
        self::assertFalse($first['cards'][self::RTL]['current']['value']);
        self::assertSame('consume', $first['cards'][self::RTL]['investigationRole']);
        self::assertTrue($first['cards'][$terminal]['current']['value']);

        $same = $this->apply([], 'A entrega é em janeiro.', $first);
        self::assertSame($first['known'], $same['known']);
        self::assertSame($first['cards'], $same['cards']);
        self::assertSame([], $same['trace']['sent']);
        self::assertSame([], $same['trace']['removed']);

        $correction = self::channel('desktop', 'agora com RTL', answers: ['language.rtl' => true]);
        $updated = $this->apply([$correction], 'A janela também, agora com RTL.', $same);
        self::assertSame([self::RTL], $updated['trace']['sent']);
        self::assertTrue($updated['cards'][self::RTL]['current']['value']);
        self::assertSame($first['cards'][$terminal], $updated['cards'][$terminal]);

        $undo = self::channel('desktop', 'ainda não sei', answers: ['language.rtl' => null]);
        $pending = $this->apply([$undo], 'Quanto à janela, ainda não sei.', $updated);
        self::assertSame([self::RTL], $pending['trace']['sent']);
        self::assertSame('pending', $pending['cards'][self::RTL]['current']['status']);
        self::assertSame('decide', $pending['cards'][self::RTL]['investigationRole']);
        self::assertSame([], $pending['known'][0]['answers']);
        self::assertSame(['language.rtl'], $pending['trace']['selection']['console-linux']['use']);
    }

    #[TestWith([null, 'wait'])]
    #[TestWith([false, 'skip'])]
    public function test_fechamento_ou_duvida_retira_respostas_e_reabertura_exige_nova_evidencia(?bool $applies, string $bucket): void
    {
        $start = self::channel('desktop', 'textos com login', ['humanText' => true, 'humanAccess' => true],
            ['language.locales' => ['pt-BR'], 'access.authentication' => true]);
        $initial = $this->apply([$start], 'A janela traz textos com login em português do Brasil.');
        $statement = $applies === null ? 'Não sei mais se haverá textos.' : 'Não haverá textos.';
        $closed = $this->apply([self::channel('desktop', $statement, ['humanText' => $applies])], $statement, $initial);
        self::assertSame([self::LANGUAGES, self::MULTILINGUAL, self::RTL], $closed['trace']['removed']);
        self::assertSame([], $closed['trace']['sent']);
        self::assertContains('language.locales', $closed['trace']['selection']['desktop'][$bucket]);
        self::assertSame($applies === null, isset($closed['trace']['clarify']['desktop']['humanText']));
        self::assertSame([['card' => 'access.authentication', 'value' => true]], $closed['known'][0]['answers']);

        $reopened = $this->apply([self::channel('desktop', 'Vai ter texto', ['humanText' => true])], 'Vai ter texto.', $closed);
        self::assertSame([self::LANGUAGES, self::MULTILINGUAL, self::RTL], $reopened['trace']['sent']);
        self::assertSame('pending', $reopened['cards'][self::LANGUAGES]['current']['status']);
        self::assertSame(['access.authentication'], $reopened['trace']['selection']['desktop']['use']);
        self::assertContains('access.multiple-users', $reopened['trace']['selection']['desktop']['ask']);
    }

    public function test_retirar_uma_integracao_preserva_a_autenticacao_da_outra(): void
    {
        $api = self::channel('api', 'API autenticada', ['machineAccess' => true], ['machine.authentication' => true]);
        $read = self::channel('leitura', 'leitura direta sem identidade', ['machineAccess' => true], ['machine.authentication' => false]);
        $initial = $this->apply([$api, $read], 'API autenticada e leitura direta sem identidade.');
        $remove = self::channel('leitura', 'Retire a leitura direta', active: false);
        $updated = $this->apply([$remove], 'Retire a leitura direta.', $initial);
        self::assertSame(['api'], array_column($updated['known'], 'id'));
        self::assertSame([self::API_AUTH], array_keys($updated['cards']));
        self::assertTrue($updated['cards'][self::API_AUTH]['current']['value']);
        self::assertSame([], $updated['trace']['sent']);
        self::assertSame(['/contexts/leitura/machineAccess/decisions/authenticationRequired'], $updated['trace']['removed']);
        self::assertArrayNotHasKey('leitura', $updated['trace']['selection']);
        self::assertArrayNotHasKey('leitura', $updated['trace']['clarify']);
    }

    public function test_contradicao_na_primeira_fala_preserva_a_decisao_de_outro_canal(): void
    {
        $desktop = self::channel('desktop', 'janela com português e espanhol, sem traduções', ['humanText' => true],
            ['language.locales' => ['pt-BR', 'es-AR'], 'language.multilingual' => false]);
        $terminal = self::channel('console-linux', 'terminal apenas em português', ['humanText' => true],
            ['language.locales' => ['pt-BR'], 'language.multilingual' => false]);
        $result = $this->apply([$desktop, $terminal], 'Quero janela com português e espanhol, sem traduções, e terminal apenas em português.');
        self::assertSame([self::MULTILINGUAL], array_keys($result['trace']['conflicts']));
        self::assertSame(['language.multilingual', 'language.rtl'], $result['trace']['selection']['desktop']['ask']);
        self::assertSame(['language.rtl'], $result['trace']['selection']['console-linux']['ask']);
        self::assertFalse($result['cards']['/contexts/console-linux/humanText/decisions/multilingual']['current']['value']);
    }

    public function test_segundo_idioma_contradiz_negativa_anterior_e_reabre_somente_o_suporte_a_traducoes(): void
    {
        $first = self::channel('desktop', 'só português do Brasil, sem traduções nem RTL', ['humanText' => true],
            ['language.locales' => ['pt-BR'], 'language.multilingual' => false, 'language.rtl' => false]);
        $initial = $this->apply([$first], $first['evidence']);
        $second = self::channel('desktop', 'inclua espanhol da Argentina', answers: ['language.locales' => ['pt-BR', 'es-AR']]);
        $conflict = $this->apply([$second], 'Também inclua espanhol da Argentina.', $initial);
        self::assertSame([self::MULTILINGUAL], array_keys($conflict['trace']['conflicts']));
        self::assertNotEmpty(trim($conflict['trace']['conflicts'][self::MULTILINGUAL]));
        self::assertSame(['language.multilingual'], $conflict['trace']['selection']['desktop']['ask']);
        self::assertSame('decide', $conflict['cards'][self::MULTILINGUAL]['investigationRole']);
        self::assertSame('pending', $conflict['cards'][self::MULTILINGUAL]['current']['status']);
        self::assertNotContains('language.multilingual', array_column($conflict['known'][0]['answers'], 'card'));
        self::assertSame(['pt-BR', 'es-AR'], $conflict['cards'][self::LANGUAGES]['current']['value']);
        self::assertSame($initial['cards'][self::RTL], $conflict['cards'][self::RTL]);

        $confirm = self::channel('desktop', 'Sim, teremos traduções', answers: ['language.multilingual' => true]);
        $resolved = $this->apply([$confirm], $confirm['evidence'], $conflict);
        self::assertSame([], $resolved['trace']['conflicts']);
        self::assertSame([self::MULTILINGUAL], $resolved['trace']['sent']);
        self::assertSame('consume', $resolved['cards'][self::MULTILINGUAL]['investigationRole']);
    }

    public function test_dicas_do_extrator_nao_sao_perguntas_ao_cliente(): void
    {
        $branches = array_column($this->selector->branches, null, 'id');
        self::assertSame(['id', 'clarify', 'cards'], array_keys($branches['humanText']));
        self::assertStringContainsString('language.locales', $branches['humanText']['clarify']);
        $result = $this->apply([self::channel('desktop', 'Janela')], 'Janela');
        self::assertSame('Este canal apresenta ou envia textos para pessoas?', $result['trace']['clarify']['desktop']['humanText']);
    }

    public function test_o_repertorio_controla_identificadores_limiar_mensagem_e_dicas_sem_mudar_o_extrator(): void
    {
        $root = sys_get_temp_dir().'/madhive-conflicts-'.bin2hex(random_bytes(8));
        mkdir($root.'/repertoires', 0700, true);
        mkdir($root.'/cards', 0700);
        $filename = '/repertoires/discovery-briefing.json';
        $module = '/cards/human-text.json';
        $read = static fn ($path) => strtr(file_get_contents(__DIR__.'/../../../definitions'.$path), [
            'language.locales' => 'display.formats', 'language.multilingual' => 'display.multiple',
        ]);
        $work = json_decode($read($filename), true, flags: JSON_THROW_ON_ERROR);
        $binding = array_column($work['bindings'], null, 'module')['human-text'];
        $binding['evidenceHint'] = 'Pista experimental';
        $binding['conflicts'][0]['minItems'] = 3;
        $binding['conflicts'][0]['message'] = 'Confirme a combinação.';
        $work['bindings'] = [$binding];
        file_put_contents($root.$filename, json_encode($work, JSON_THROW_ON_ERROR));
        file_put_contents($root.$module, $read($module));
        try {
            $this->selector = new ChannelSelection(new DiscoveryRepertoire($root));
            self::assertStringEndsWith('Pista experimental', $this->selector->branches[0]['clarify']);
            $facts = ['humanText' => true];
            $answers = ['display.formats' => ['pt', 'de'], 'display.multiple' => false];
            $result = $this->apply([self::channel('desktop', 'Dois', $facts, $answers)], 'Dois');
            self::assertSame([], $result['trace']['conflicts']);
            $new = self::channel('desktop', 'Três', answers: ['display.formats' => ['pt', 'de', 'it']]);
            $conflict = $this->apply([$new], 'Três', $result);
            self::assertSame([self::MULTILINGUAL => 'Confirme a combinação.'], $conflict['trace']['conflicts']);
            self::assertSame('pending', $conflict['cards'][self::MULTILINGUAL]['current']['status']);
        } finally {
            unlink($root.$filename);
            unlink($root.$module);
            rmdir($root.'/repertoires');
            rmdir($root.'/cards');
            rmdir($root);
        }
    }

    public function test_conflito_nao_encobre_lista_invalida(): void
    {
        $answers = ['language.locales' => ['pt', 'pt'], 'language.multilingual' => false];
        $this->expectException(UnexpectedValueException::class);
        $this->apply([self::channel('desktop', 'Dois', ['humanText' => true], $answers)], 'Dois');
    }

    public static function invalidEvidence(): iterable
    {
        $entry = self::channel('api', 'API', ['machineAccess' => true], ['machine.authentication' => false]);
        yield 'id inválido' => [[['id' => '../api'] + $entry]];
        yield 'dois registros para um canal' => [[$entry, $entry]];
        yield 'citação vazia' => [[['evidence' => ' '] + $entry]];
        yield 'citação não literal' => [[['evidence' => 'interface'] + $entry]];
        yield 'retirada de canal inexistente' => [[self::channel('api', 'API', active: false)]];
        yield 'fato repetido' => [[['facts' => [...$entry['facts'], ...$entry['facts']]] + $entry]];
        yield 'resposta repetida' => [[['answers' => [...$entry['answers'], ...$entry['answers']]] + $entry]];
        yield 'ramo desconhecido' => [[self::channel('api', 'API', ['api' => true])]];
        yield 'cartão desconhecido' => [[self::channel('api', 'API', ['machineAccess' => true], ['machine.unknown' => true])]];
        yield 'resposta de outro ramo' => [[self::channel('api', 'API', ['machineAccess' => true], ['access.authentication' => true])]];
        yield 'resposta em ramo desconhecido' => [[self::channel('api', 'API', [], ['machine.authentication' => true])]];
        yield 'resposta em ramo dispensado' => [[self::channel('api', 'API', ['machineAccess' => false], ['machine.authentication' => false])]];
    }

    #[DataProvider('invalidEvidence')]
    public function test_evidencia_invalida_nao_alimenta_a_selecao(array $delta): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->apply($delta, 'Quero uma API.');
    }

    public function test_retirada_nao_aceita_novas_decisoes_no_mesmo_canal(): void
    {
        $initial = $this->apply([self::channel('api', 'API', ['machineAccess' => true])], 'Inclua API.');
        $this->expectException(UnexpectedValueException::class);
        $this->apply([self::channel('api', 'Retire API', answers: ['machine.authentication' => true], active: false)], 'Retire API.', $initial);
    }

    public function test_fato_textual_nao_e_booleano(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->apply([self::channel('web', 'Site', ['humanAccess' => 'false'])], 'Site.');
    }

    #[TestWith(['language.multilingual', 'false'])]
    #[TestWith(['language.rtl', ['pt-BR']])]
    #[TestWith(['language.locales', true])]
    #[TestWith(['language.locales', []])]
    #[TestWith(['language.locales', ['pt-BR', 'pt-BR']])]
    #[TestWith(['language.locales', ['Brasil']])]
    public function test_valores_incompativeis_com_a_decisao_do_briefing_sao_rejeitados(string $card, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->apply([self::channel('desktop', 'Idiomas', ['humanText' => true], [$card => $value])], 'Idiomas.');
    }

    public function test_destino_ausente_do_esquema_nao_pode_receber_decisao(): void
    {
        $this->expectException(UnexpectedValueException::class);
        ChannelSelection::validateDecision('/contexts/api/machineAccess/decisions/inexistente', ['status' => 'pending', 'question' => 'Qual?']);
    }
}
