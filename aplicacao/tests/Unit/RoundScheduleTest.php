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
        '/actors' => ['requirement' => 'required', 'dimension' => 'actors', 'current' => ['status' => 'pending']],
        '/login' => ['requirement' => 'required', 'dimension' => 'actors', 'current' => ['status' => 'pending']],
        '/channels' => ['requirement' => 'required', 'dimension' => 'channels', 'current' => ['status' => 'pending']],
        '/future' => ['requirement' => 'preferred', 'dimension' => 'future', 'current' => ['status' => 'pending']],
        '/future2' => ['requirement' => 'preferred', 'dimension' => 'future', 'current' => ['status' => 'pending']],
        '/reuse' => ['requirement' => 'observe', 'dimension' => 'engineering', 'current' => ['status' => 'pending']],
    ];

    private static function opening(): array
    {
        return InterviewRounds::initial() + [
            'case' => 'iterativo', 'step' => 3, 'next' => 'plan', 'history' => [['role' => 'client', 'text' => self::PHRASE]],
            'cards' => self::CARDS, 'channelCards' => [], 'timeline' => [['delta' => []]],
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
            self::change('/actors', 'open'), self::change('/login'), self::change('/channels', 'exempt'),
        ], 'order' => ['/reuse', '/future']] + self::PLAN);

        self::assertFalse($state['minimum']);
        self::assertSame('/actors', $state['agenda']['target']);
        self::assertSame(self::PHRASE, $state['progress']['/actors']['finding']);
        self::assertSame('Quem aprova?', $state['progress']['/actors']['gap']);
        $result = InterviewRounds::finish($state, 'stopped')['result'];
        self::assertArrayHasKey('/channels', $result['exempt']);
        self::assertSame(['/actors', '/future', '/future2'], $result['pending']);
        self::assertSame(['/login'], array_keys($result['changes']));
    }

    public function test_distribui_antes_de_repetir_e_limita_a_duas_inclusive_quando_os_cartoes_sao_distintos(): void
    {
        $state = self::ask(self::opening(), '/actors');
        $plan = ['order' => ['/login', '/actors', '/channels']] + self::PLAN;
        $state = RoundSchedule::apply($state, self::CARDS, $plan);
        self::assertSame('/channels', $state['agenda']['target']);
        $state = self::ask($state, '/channels');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [self::change('/channels')]] + $plan);
        self::assertSame('/login', $state['agenda']['target']);
        $state = self::ask($state, '/login');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [self::change('/login')], 'clarification' => '/actors'] + $plan);
        self::assertSame(2, $state['round']);
        self::assertSame('/actors', $state['agenda']['target']);
        self::assertSame('discovery', $state['next']);
    }

    public function test_esclarecimento_que_desbloqueia_outros_assuntos_pode_antecipar_a_segunda_pergunta(): void
    {
        $state = RoundSchedule::apply(self::ask(self::opening(), '/actors'), self::CARDS, ['clarification' => '/login'] + self::PLAN);
        self::assertSame('/login', $state['agenda']['target']);
        self::assertSame(1, $state['round']);
    }

    public function test_minimo_oferece_escolha_e_respeita_apenas_os_topicos_escolhidos(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/actors'), self::change('/channels'), self::change('/login'),
        ]] + self::PLAN);
        self::assertTrue($state['minimum']);
        self::assertSame('offer', $state['agenda']['mode']);
        self::assertSame(['/future', '/future2'], $state['offered']);

        $all = RoundSchedule::apply($state, self::CARDS, ['action' => 'all'] + self::PLAN);
        self::assertSame('/future', $all['agenda']['target']);
        $stop = RoundSchedule::apply($state, self::CARDS, ['action' => 'finish'] + self::PLAN);
        self::assertSame('summarize', $stop['agenda']['mode']);
        $unclear = RoundSchedule::apply($state, self::CARDS, self::PLAN);
        self::assertSame('unclear_choice', $unclear['pauseReason']);

        $state = RoundSchedule::apply($state, self::CARDS, ['action' => 'select', 'selected' => ['/future2']] + self::PLAN);
        self::assertSame('/future2', $state['agenda']['target']);
        $state = RoundSchedule::apply(self::ask($state, '/future2'), self::CARDS, ['updates' => [self::change('/future2')]] + self::PLAN);
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertSame(['/future'], InterviewRounds::finish($state, 'completed')['result']['pending']);
    }

    public function test_adiamento_obrigatorio_fica_pendente_sem_insistencia_ou_oferta_de_extras(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/actors', 'deferred'), self::change('/channels'), self::change('/login'),
        ]] + self::PLAN);
        self::assertFalse($state['minimum']);
        self::assertSame('summarize', $state['agenda']['mode']);
        self::assertSame('deferred', $state['progress']['/actors']['status']);
    }

    public function test_promocao_de_preferencial_exige_evidencia_e_passagem_pelo_minimo(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/actors'), self::change('/channels'), self::change('/login'),
            ['promote' => true] + self::change('/future2', 'open'),
        ]] + self::PLAN);
        self::assertFalse($state['minimum']);
        self::assertSame('/future2', $state['agenda']['target']);
    }

    public function test_pausa_por_pedido_ou_falta_de_progresso_e_retomada_da_agenda(): void
    {
        $paused = RoundSchedule::apply(self::opening(), self::CARDS, ['action' => 'pause'] + self::PLAN);
        self::assertSame('client', $paused['pauseReason']);
        self::assertSame('pause', $paused['next']);
        $state = self::ask(self::ask(self::opening(), '/actors'), '/actors');
        $state = RoundSchedule::apply($state, ['/actors' => self::CARDS['/actors']], self::PLAN);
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
        RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [[$field => $value] + self::change('/actors')]] + self::PLAN);
    }

    public function test_resposta_tipificada_nao_pode_ser_substituida_pelo_plano(): void
    {
        $card = self::CARDS['/login'];
        $card['current'] = ['status' => 'confirmed', 'value' => false];
        $input = self::opening();
        unset($input['cards']['/login']);
        $input['channelCards']['/login'] = $card;
        $input['progress']['/login'] = ['status' => 'resolved', 'finding' => false];
        $state = RoundSchedule::apply($input, ['/login' => $card] + self::CARDS, ['updates' => [self::change('/login', 'open')]] + self::PLAN);
        self::assertFalse(InterviewRounds::finish($state, 'completed')['result']['observed']['/login']);
    }

    public function test_nao_encerra_na_decima_pergunta_e_mantem_o_limite_por_dimensao_e_rodada(): void
    {
        $state = self::opening();
        $cards = [];
        foreach (range(1, 12) as $number) {
            $cards['/context'.$number] = self::CARDS[$number % 2 === 0 ? '/channels' : '/actors'];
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
            self::change('/actors'), self::change('/channels', 'exempt'),
        ]] + self::PLAN);
        self::assertSame('exempt', $state['coverage']['channels']['status']);
        self::assertSame('minimum', $state['coverage']['future']['status']);
        $state = self::ask($state, '/login');
        $state['history'][] = ['role' => 'discovery', 'text' => 'Quem entra?'];
        $state['history'][] = ['role' => 'client', 'text' => 'Vamos precisar de uma janela para o supervisor.'];
        $changed = ['quote' => 'uma janela', 'finding' => 'Janela para o supervisor.'] + self::change('/channels', 'open');
        $state = RoundSchedule::apply($state, self::CARDS, ['updates' => [$changed, ['quote' => 'supervisor'] + self::change('/login')]] + self::PLAN);
        self::assertSame('insufficient', $state['coverage']['channels']['status']);
        self::assertSame('/channels', $state['agenda']['target']);
        self::assertSame([1, 3], array_column($state['sources']['/channels'], 'turn'));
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
        $state['offered'] = ['/future'];
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::apply($state, self::CARDS, ['action' => 'select', 'selected' => ['/future2']] + self::PLAN);
    }

    public function test_conferencia_reabre_lacuna_sem_apagar_decisao_ou_inventar_fonte(): void
    {
        $state = RoundSchedule::apply(self::opening(), self::CARDS, ['updates' => [
            self::change('/actors'), self::change('/login'), self::change('/channels'),
        ]] + self::PLAN);
        self::assertTrue($state['minimum']);
        self::assertSame('offer', $state['agenda']['mode']);
        $check = ['quote' => null, 'finding' => null] + self::change('/actors', 'open');
        $state = RoundSchedule::check($state, self::CARDS, [$check]);
        self::assertFalse($state['minimum']);
        self::assertSame([], $state['offered']);
        self::assertSame('/actors', $state['check']['reopened']);
        self::assertSame(['mode' => 'ask', 'target' => '/actors'], $state['agenda']);
        self::assertSame('Quem aprova?', $state['progress']['/actors']['gap']);
        self::assertSame(self::PHRASE, $state['progress']['/actors']['finding']);
        self::assertSame(self::PHRASE, $state['progress']['/actors']['quote']);
        self::assertCount(1, $state['sources']['/actors']);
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
        $state['remaining'] = ['/actors'];
        self::assertSame($expected, RoundSchedule::needsCheck($state, $action));
        $state['check'] = ['turn' => 1, 'reopened' => '/actors'];
        $state['progress']['/actors'] = ['status' => 'resolved', 'turn' => 3];
        self::assertSame($expected, RoundSchedule::needsCheck($state, $action));
    }

    #[TestWith([null, 'resolved', 3, false])]
    #[TestWith(['/actors', 'resolved', 1, false])]
    #[TestWith(['/actors', 'resolved', 3, true])]
    #[TestWith(['/actors', 'open', 3, false])]
    #[TestWith(['/actors', 'deferred', 3, false])]
    #[TestWith(['/actors', 'exempt', 3, false])]
    public function test_segunda_conferencia_exige_nova_evidencia_e_so_ocorre_uma_vez(?string $path, string $status, int $turn, bool $expected): void
    {
        $state = self::opening();
        $state['history'][] = ['role' => 'discovery', 'text' => 'Quem aprova?'];
        $state['history'][] = ['role' => 'client', 'text' => 'A gerência.'];
        $state['check'] = ['turn' => 1, 'reopened' => $path];
        $state['progress']['/actors'] = compact('status', 'turn');
        $state['next'] = 'discovery';
        $state['agenda'] = ['mode' => 'ask', 'target' => '/channels/app/login'];
        $state['remaining'] = ['/channels/app/login'];
        self::assertSame($expected, RoundSchedule::needsCheck($state, 'continue'));
        if ($expected) {
            $state = RoundSchedule::check($state, self::CARDS, []);
            self::assertSame(['turn' => 3, 'reopened' => null], $state['check']['followUp']);
            self::assertSame('/channels/app/login', $state['agenda']['target']);
            self::assertFalse(RoundSchedule::needsCheck($state, 'continue'));
        }
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, []);
    }

    public function test_conferencia_focada_recusa_reabrir_outra_decisao_resolvida(): void
    {
        $state = self::opening();
        $state['check'] = ['turn' => 1, 'reopened' => '/actors'];
        $state['progress']['/actors'] = ['status' => 'resolved', 'turn' => 3];
        $state['progress']['/login'] = ['status' => 'resolved', 'turn' => 3];
        $change = ['quote' => null, 'finding' => null] + self::change('/login', 'open');
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [$change]);
    }

    #[TestWith(['quote', self::PHRASE])]
    #[TestWith(['gap', ' '])]
    #[TestWith(['impact', null])]
    public function test_conferencia_exige_lacuna_e_impacto_sem_nova_fala(string $field, ?string $value): void
    {
        $state = self::opening();
        $state['progress']['/actors'] = self::change('/actors');
        $change = ['quote' => null, 'finding' => null] + self::change('/actors', 'open');
        $change[$field] = $value;
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [$change]);
    }

    #[TestWith(['/future', 'resolved', 'open'])]
    #[TestWith(['/actors', 'deferred', 'open'])]
    #[TestWith(['/actors', 'resolved', 'resolved'])]
    public function test_conferencia_nao_promove_confirma_ou_reabre_adiamento(string $path, string $previous, string $new): void
    {
        $state = self::opening();
        $state['progress'][$path] = self::change($path, $previous);
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::check($state, self::CARDS, [self::change($path, $new)]);
    }
}
