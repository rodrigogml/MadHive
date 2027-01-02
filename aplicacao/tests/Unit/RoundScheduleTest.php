<?php

declare(strict_types=1);

namespace Tests\Unit;

use MadHive\KnowledgeLab\InterviewRounds;
use MadHive\KnowledgeLab\RoundSchedule;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/InterviewRounds.php';

final class RoundScheduleTest extends TestCase
{
    private const PHRASE = 'O vendedor lança o pedido.';

    private const PLAN = ['order' => [], 'updates' => [], 'action' => 'continue', 'selected' => [], 'clarification' => null];

    private const CARDS = [
        '/cards/users.primary-actors' => ['requirement' => 'required', 'dimension' => 'actors', 'current' => ['status' => 'pending']],
        '/cards/access.control' => ['requirement' => 'required', 'dimension' => 'actors', 'current' => ['status' => 'pending']],
        '/cards/interaction.channels' => ['requirement' => 'required', 'dimension' => 'channels', 'current' => ['status' => 'pending']],
        '/cards/operation.growth' => ['requirement' => 'preferred', 'dimension' => 'future', 'current' => ['status' => 'pending']],
        '/cards/product.offering-evolution' => ['requirement' => 'preferred', 'dimension' => 'future', 'current' => ['status' => 'pending']],
    ];

    private static function opening(): array
    {
        return InterviewRounds::initial() + [
            'case' => 'iterativo', 'step' => 3, 'next' => 'plan', 'history' => [['role' => 'client', 'text' => self::PHRASE]],
            'cards' => self::CARDS,
        ];
    }

    private static function change(string $path, string $status = 'resolved'): array
    {
        $pending = in_array($status, ['open', 'deferred'], true);

        return compact('path', 'status') + ['finding' => self::PHRASE, 'quote' => self::PHRASE,
            'gap' => $pending ? 'Quem aprova?' : null, 'impact' => $pending ? 'Definir o aceite.' : null, 'promote' => false];
    }

    private static function ask(array $state, string $path): array
    {
        $state['questions'][] = ['round' => $state['round'], 'dimension' => self::CARDS[$path]['dimension'], 'path' => $path];
        $state['agenda'] = ['mode' => 'ask', 'target' => $path];

        return $state;
    }

    public function test_resposta_parcial_preserva_achado_e_lacuna_mesmo_quando_o_plano_omite_o_cartao(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors', 'open'), self::change('/cards/access.control'), self::change('/cards/interaction.channels', 'exempt'),
        ], 'order' => ['/cards/operation.growth']] + self::PLAN);

        self::assertFalse($state['minimum']);
        self::assertSame('/cards/users.primary-actors', $state['agenda']['target']);
        self::assertSame(self::PHRASE, $state['progress']['/cards/users.primary-actors']['finding']);
        self::assertSame('Quem aprova?', $state['progress']['/cards/users.primary-actors']['gap']);
        $result = InterviewRounds::finish($state, 'stopped')['result'];
        self::assertArrayHasKey('/cards/interaction.channels', $result['exempt']);
        self::assertSame(['/cards/users.primary-actors', '/cards/operation.growth', '/cards/product.offering-evolution'], $result['pending']);
        self::assertSame(['/cards/access.control'], array_keys($result['changes']));
    }

    public function test_distribui_antes_de_repetir_e_limita_a_duas_inclusive_quando_os_cartoes_sao_distintos(): void
    {
        $state = self::ask(self::opening(), '/cards/users.primary-actors');
        $plan = ['order' => ['/cards/access.control', '/cards/users.primary-actors', '/cards/interaction.channels']] + self::PLAN;
        $state = RoundSchedule::apply($state, self::CARDS, $plan);
        self::assertSame('/cards/interaction.channels', $state['agenda']['target']);
        $state = self::ask($state, '/cards/interaction.channels');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [self::change('/cards/interaction.channels')]] + $plan);
        self::assertSame('/cards/access.control', $state['agenda']['target']);
        $state = self::ask($state, '/cards/access.control');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [self::change('/cards/access.control')], 'clarification' => '/cards/users.primary-actors'] + $plan);
        self::assertSame(2, $state['round']);
        self::assertSame('/cards/users.primary-actors', $state['agenda']['target']);
        self::assertSame('discovery', $state['next']);
    }

    public function test_esclarecimento_que_desbloqueia_outros_assuntos_pode_antecipar_a_segunda_pergunta(): void
    {
        $state = RoundSchedule::apply(self::ask(self::opening(), '/cards/users.primary-actors'), self::CARDS, ['clarification' => '/cards/access.control'] + self::PLAN);
        self::assertSame('/cards/access.control', $state['agenda']['target']);
        self::assertSame(1, $state['round']);
    }

    public function test_minimo_oferece_escolha_e_respeita_apenas_os_topicos_escolhidos(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors'), self::change('/cards/interaction.channels'), self::change('/cards/access.control'),
        ]] + self::PLAN);
        self::assertTrue($state['minimum']);
        self::assertSame('offer', $state['agenda']['mode']);
        self::assertSame(['/cards/operation.growth', '/cards/product.offering-evolution'], $state['offered']);

        $all = RoundSchedule::apply($state, self::CARDS, ['action' => 'all'] + self::PLAN);
        self::assertSame('/cards/operation.growth', $all['agenda']['target']);
        $stop = RoundSchedule::apply($state, self::CARDS, ['action' => 'finish'] + self::PLAN);
        self::assertSame('summarize', $stop['agenda']['mode']);
        $unclear = RoundSchedule::apply($state, self::CARDS, self::PLAN);
        self::assertSame('unclear_choice', $unclear['pauseReason']);

        $state = RoundSchedule::apply($state, self::CARDS, ['action' => 'select', 'selected' => ['/cards/product.offering-evolution']] + self::PLAN);
        self::assertSame('/cards/product.offering-evolution', $state['agenda']['target']);
        $state = RoundSchedule::apply(self::ask($state, '/cards/product.offering-evolution'), self::CARDS, ['updates' => [self::change('/cards/product.offering-evolution')]] + self::PLAN);
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertSame(['/cards/operation.growth'], InterviewRounds::finish($state, 'completed')['result']['pending']);
    }

    public function test_adiamento_obrigatorio_fica_pendente_sem_insistencia_ou_oferta_de_extras(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors', 'deferred'), self::change('/cards/interaction.channels'), self::change('/cards/access.control'),
        ]] + self::PLAN);
        self::assertFalse($state['minimum']);
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertSame('deferred', $state['progress']['/cards/users.primary-actors']['status']);
    }

    public function test_promocao_de_preferencial_exige_evidencia_e_passagem_pelo_minimo(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors'), self::change('/cards/interaction.channels'), self::change('/cards/access.control'),
            ['promote' => true] + self::change('/cards/product.offering-evolution', 'open'),
        ]] + self::PLAN);
        self::assertFalse($state['minimum']);
        self::assertSame('/cards/product.offering-evolution', $state['agenda']['target']);
    }

    public function test_pausa_por_pedido_ou_falta_de_progresso_e_retomada_da_agenda(): void
    {
        $paused = RoundSchedule::apply(self::opening(), self::CARDS, ['action' => 'pause'] + self::PLAN);
        self::assertSame('client', $paused['pauseReason']);
        self::assertSame('pause', $paused['next']);
        $state = self::ask(self::ask(self::opening(), '/cards/users.primary-actors'), '/cards/users.primary-actors');
        $state = RoundSchedule::apply($state, ['/cards/users.primary-actors' => self::CARDS['/cards/users.primary-actors']], self::PLAN);
        self::assertSame('no_progress', $state['pauseReason']);
        $resumed = RoundSchedule::resume($state);
        self::assertSame('discovery', $resumed['next']);
        self::assertSame(4, $resumed['step']);
        self::assertSame($state['agenda'], $resumed['agenda']);
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::resume($resumed);
    }

    #[TestWith(['quote', 'Fala não fornecida.'])]
    #[TestWith(['quote', null])]
    #[TestWith(['path', '/outside'])]
    #[TestWith(['finding', null])]
    #[TestWith(['promote', true])]
    public function test_rejeita_conclusoes_sem_base_ou_fora_do_recorte(string $field, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [[$field => $value] + self::change('/cards/users.primary-actors')]] + self::PLAN);
    }

    public function test_nao_encerra_na_decima_pergunta_e_mantem_o_limite_por_dimensao_e_rodada(): void
    {
        $state = self::opening();
        $cards = [];
        foreach (range(1, 12) as $number) {
            $cards['/cards/example.scenario-'.$number] = self::CARDS[$number % 2 === 0 ? '/cards/interaction.channels' : '/cards/users.primary-actors'];
        }
        $state = RoundSchedule::apply($state, $cards, self::PLAN);
        foreach (range(1, 12) as $count) {
            $path = $state['agenda']['target'];
            self::assertSame('ask', $state['agenda']['mode']);
            self::assertSame((int) ceil($count / 4), $state['round']);
            self::assertSame('insufficient', $state['coverage'][$cards[$path]['dimension']]['status']);
            $state['questions'][] = ['path' => $path, 'round' => $state['round'], 'dimension' => $cards[$path]['dimension']];
            $state = RoundSchedule::apply($state, $cards, ['updates' => [self::change($path)]] + self::PLAN);
        }
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertTrue($state['minimum']);
        self::assertSame(['sufficient', 'sufficient'], array_column($state['coverage'], 'status'));
    }

    public function test_correcao_reabre_a_decisao_e_preserva_as_duas_fontes(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors'), self::change('/cards/interaction.channels', 'exempt'),
        ]] + self::PLAN);
        self::assertSame('exempt', $state['coverage']['channels']['status']);
        self::assertSame('minimum', $state['coverage']['future']['status']);
        $state = self::ask($state, '/cards/access.control');
        $state['history'][] = ['role' => 'discovery', 'text' => 'Quem entra?'];
        $state['history'][] = ['role' => 'client', 'text' => 'Vamos precisar de uma janela para o supervisor.'];
        $changed = ['quote' => 'uma janela', 'finding' => 'Janela para o supervisor.'] + self::change('/cards/interaction.channels', 'open');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [$changed, ['quote' => 'supervisor'] + self::change('/cards/access.control')]] + self::PLAN);
        self::assertSame('insufficient', $state['coverage']['channels']['status']);
        self::assertSame('/cards/interaction.channels', $state['agenda']['target']);
        self::assertSame([1, 3], array_column($state['sources']['/cards/interaction.channels'], 'turn'));
    }

    #[TestWith(['order', ['/outside']])]
    #[TestWith(['action', 'all'])]
    public function test_plano_nao_seleciona_cartao_fora_da_oferta(string $key, mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::apply(self::opening(), self::CARDS, [$key => $value] + self::PLAN);
    }

    public function test_nao_considera_um_sim_uma_escolha_de_cartao_inexistente(): void
    {
        $state = self::opening();
        $state['agenda'] = ['mode' => 'offer', 'target' => '@offer'];
        $state['offered'] = ['/cards/operation.growth'];
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::apply($state, self::CARDS, ['action' => 'select', 'selected' => ['/cards/product.offering-evolution']] + self::PLAN);
    }

    public function test_conferencia_reabre_lacuna_sem_apagar_decisao_ou_inventar_fonte(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/cards/users.primary-actors'), self::change('/cards/access.control'), self::change('/cards/interaction.channels'),
        ]] + self::PLAN);
        self::assertTrue($state['minimum']);
        self::assertSame('offer', $state['agenda']['mode']);
        $check = ['quote' => null, 'finding' => null] + self::change('/cards/users.primary-actors', 'open');
        $state = RoundSchedule::check($state, self::CARDS, [$check]);
        self::assertFalse($state['minimum']);
        self::assertSame([], $state['offered']);
        self::assertSame('/cards/users.primary-actors', $state['check']['reopened']);
        self::assertSame(['mode' => 'ask', 'target' => '/cards/users.primary-actors'], $state['agenda']);
        self::assertSame('Quem aprova?', $state['progress']['/cards/users.primary-actors']['gap']);
        self::assertSame(self::PHRASE, $state['progress']['/cards/users.primary-actors']['finding']);
        self::assertSame(self::PHRASE, $state['progress']['/cards/users.primary-actors']['quote']);
        self::assertCount(1, $state['sources']['/cards/users.primary-actors']);
    }

    #[TestWith(['continue', 'discovery', 'summarize', true])]
    #[TestWith(['continue', 'discovery', 'offer', true])]
    #[TestWith(['continue', 'discovery', 'ask', false])]
    #[TestWith(['continue', 'pause', 'summarize', false])]
    #[TestWith(['finish', 'discovery', 'summarize', false])]
    #[TestWith(['pause', 'pause', 'ask', false])]
    #[TestWith(['select', 'discovery', 'ask', false])]
    public function test_conferencia_respeita_a_fila_e_a_vontade_do_cliente(string $action, string $next, string $mode, bool $expected): void
    {
        $state = self::opening();
        $state['agenda'] = ['mode' => $mode];
        $state['next'] = $next;
        $state['remaining'] = ['/cards/users.primary-actors'];
        self::assertSame($expected, RoundSchedule::needsCheck($state, $action));
        $state['check'] = ['turn' => 1, 'reopened' => '/cards/users.primary-actors'];
        $state['progress']['/cards/users.primary-actors'] = ['status' => 'resolved', 'turn' => 3];
        self::assertSame($expected, RoundSchedule::needsCheck($state, $action));
    }

    #[TestWith([null, 'resolved', 3, false])]
    #[TestWith(['/cards/users.primary-actors', 'resolved', 1, false])]
    #[TestWith(['/cards/users.primary-actors', 'resolved', 3, true])]
    #[TestWith(['/cards/users.primary-actors', 'open', 3, false])]
    #[TestWith(['/cards/users.primary-actors', 'deferred', 3, false])]
    #[TestWith(['/cards/users.primary-actors', 'exempt', 3, false])]
    public function test_segunda_conferencia_exige_nova_evidencia_e_so_ocorre_uma_vez(?string $path, string $status, int $turn, bool $expected): void
    {
        $state = self::opening();
        $state['history'][] = ['role' => 'discovery', 'text' => 'Quem aprova?'];
        $state['history'][] = ['role' => 'client', 'text' => 'A gerência.'];
        $state['check'] = ['turn' => 1, 'reopened' => $path];
        $state['progress']['/cards/users.primary-actors'] = compact('status', 'turn');
        $state['next'] = 'discovery';
        $state['agenda'] = ['mode' => 'summarize'];
        $state['remaining'] = [];
        self::assertSame($expected, RoundSchedule::needsCheck($state, 'continue'));
        if ($expected) {
            $state = RoundSchedule::check($state, self::CARDS, []);
            self::assertSame(['turn' => 3, 'reopened' => null], $state['check']['followUp']);
            self::assertSame('summarize', $state['agenda']['mode']);
            self::assertFalse(RoundSchedule::needsCheck($state, 'continue'));
        }
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, []);
    }

    public function test_conferencia_focada_recusa_reabrir_outra_decisao_resolvida(): void
    {
        $state = self::opening();
        $state['check'] = ['turn' => 1, 'reopened' => '/cards/users.primary-actors'];
        $state['progress']['/cards/users.primary-actors'] = ['status' => 'resolved', 'turn' => 3];
        $state['progress']['/cards/access.control'] = ['status' => 'resolved', 'turn' => 3];
        $change = ['quote' => null, 'finding' => null] + self::change('/cards/access.control', 'open');
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [$change]);
    }

    #[TestWith(['quote', self::PHRASE])]
    #[TestWith(['gap', ' '])]
    #[TestWith(['impact', null])]
    public function test_conferencia_exige_lacuna_e_impacto_sem_nova_fala(string $field, ?string $value): void
    {
        $state = self::opening();
        $state['progress']['/cards/users.primary-actors'] = self::change('/cards/users.primary-actors');
        $change = ['quote' => null, 'finding' => null] + self::change('/cards/users.primary-actors', 'open');
        $change[$field] = $value;
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [$change]);
    }

    #[TestWith(['/cards/operation.growth', 'resolved', 'open'])]
    #[TestWith(['/cards/users.primary-actors', 'deferred', 'open'])]
    #[TestWith(['/cards/users.primary-actors', 'resolved', 'resolved'])]
    public function test_conferencia_nao_promove_confirma_ou_reabre_adiamento(string $path, string $previous, string $new): void
    {
        $state = self::opening();
        $state['progress'][$path] = self::change($path, $previous);
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [self::change($path, $new)]);
    }
}
