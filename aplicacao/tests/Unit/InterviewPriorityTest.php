<?php

declare(strict_types=1);

namespace Tests\Unit;

use MadHive\KnowledgeLab\InterviewRounds;
use MadHive\KnowledgeLab\RoundSchedule;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/InterviewRounds.php';

final class InterviewPriorityTest extends TestCase
{
    private const ACTORS = '/topics/actors';

    private const QUALITY = '/topics/quality';

    private const READER = '/contexts/leitor/humanText/decisions/rtl';

    private const PANEL = '/contexts/painel/humanText/decisions/rtl';

    private const TRANSLATIONS = '/contexts/painel/humanText/decisions/multilingual';

    private const REQUIRED = ['requirement' => 'required', 'priority' => 'normal', 'current' => ['status' => 'pending']];

    private const DETAIL = ['priority' => 'low', 'dimension' => 'operation.channels'] + self::REQUIRED;

    private const TOPICS = [
        self::ACTORS => ['dimension' => 'product.actors'] + self::REQUIRED,
        self::QUALITY => ['dimension' => 'engineering.quality'] + self::REQUIRED,
    ];

    private const CHANNELS = [self::PANEL => self::DETAIL, self::TRANSLATIONS => self::DETAIL, self::READER => self::DETAIL];

    private const PLAN = [
        'order' => [self::PANEL, self::TRANSLATIONS, self::QUALITY, self::ACTORS, self::READER],
        'urgency' => null, 'scenario' => null, 'updates' => [], 'clarification' => null, 'selected' => [], 'action' => 'continue',
    ];

    private const URGENT = [
        'path' => self::READER, 'turn' => 1, 'quote' => 'comparar os anúncios em árabe',
        'impact' => 'A orientação do trecho pode impedir a comparação dos originais no leitor.',
    ];

    private static function opening(): array
    {
        return InterviewRounds::initial() + [
            'history' => [
                ['role' => 'client', 'text' => 'Preciso comparar os anúncios em árabe no leitor. O painel é em português.'],
                ['role' => 'discovery', 'text' => 'Quem vai comparar os anúncios em árabe?'],
                ['role' => 'client', 'text' => 'Uma dupla de pesquisadores.'],
            ],
            'cards' => self::TOPICS, 'channelCards' => self::CHANNELS, 'timeline' => [['delta' => []]],
        ];
    }

    public function test_detalhe_obrigatorio_espera_a_segunda_pergunta_de_impacto_normal_e_continua_na_rodada(): void
    {
        $state = self::opening();
        $state['questions'][] = ['round' => 1, 'dimension' => 'product.actors', 'path' => self::ACTORS];
        $state['questions'][] = ['round' => 1, 'dimension' => 'engineering.quality', 'path' => self::QUALITY];
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, self::PLAN);
        self::assertSame(self::QUALITY, $state['agenda']['target']);

        $state['progress'][self::QUALITY] = ['status' => 'resolved'];
        $state['progress'][self::ACTORS] = ['status' => 'resolved'];
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, self::PLAN);
        self::assertSame(1, $state['round']);
        self::assertSame(self::PANEL, $state['agenda']['target']);
        self::assertFalse($state['minimum']);
    }

    public function test_evidencia_antecipa_so_o_canal_indicado_sem_deduzir_rtl_ou_manter_prioridade_no_proximo_plano(): void
    {
        $cards = self::TOPICS + self::CHANNELS;
        $state = self::opening();
        $state['questions'][] = ['round' => 1, 'dimension' => 'product.actors', 'path' => self::ACTORS];
        $state['questions'][] = ['round' => 1, 'dimension' => 'engineering.quality', 'path' => self::QUALITY];
        $state = RoundSchedule::apply($state, $cards, ['urgency' => self::URGENT] + self::PLAN);
        self::assertSame(self::READER, $state['agenda']['target']);
        self::assertSame([], $state['progress']);

        $state['questions'][] = ['round' => 1, 'dimension' => 'operation.channels', 'path' => self::READER];
        $state['history'][] = ['role' => 'discovery', 'text' => 'Como precisa ler esses trechos?'];
        $state['history'][] = ['role' => 'client', 'text' => 'Vou consultar um exemplo.'];
        $state = RoundSchedule::apply($state, $cards, self::PLAN);
        self::assertSame(self::QUALITY, $state['agenda']['target']);
        self::assertFalse($state['minimum']);
    }

    public function test_esclarecimento_de_baixa_prioridade_exige_evidencia_para_interromper_o_fluxo(): void
    {
        $state = self::opening();
        $state['questions'][] = ['round' => 1, 'dimension' => 'operation.channels', 'path' => self::PANEL];
        $state['agenda'] = ['mode' => 'ask', 'target' => self::PANEL];
        $plan = ['clarification' => self::READER] + self::PLAN;
        $cards = self::TOPICS + self::CHANNELS;

        $regular = RoundSchedule::apply($state, $cards, $plan);
        self::assertSame(self::QUALITY, $regular['agenda']['target']);
        $urgent = RoundSchedule::apply($state, $cards, ['urgency' => self::URGENT] + $plan);
        self::assertSame(self::READER, $urgent['agenda']['target']);
    }

    public function test_antecipacao_tambem_pode_priorizar_um_topico_global_omitido_da_ordem(): void
    {
        $urgency = [
            'path' => self::ACTORS, 'turn' => 3, 'quote' => 'Uma dupla de pesquisadores.',
            'impact' => 'É preciso esclarecer se cada pessoa altera os dados ou só consulta.',
        ];
        $state = RoundSchedule::apply(self::opening(), self::TOPICS + self::CHANNELS, [
            'order' => [self::QUALITY], 'urgency' => $urgency,
        ] + self::PLAN);
        self::assertSame(self::ACTORS, $state['agenda']['target']);
    }

    public function test_urgencia_nao_excede_duas_perguntas_na_dimensao_compartilhada_por_dois_canais(): void
    {
        $state = self::opening();
        foreach ([self::PANEL, self::TRANSLATIONS] as $path) {
            $state['questions'][] = ['round' => 1, 'dimension' => 'operation.channels', 'path' => $path];
        }
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, ['urgency' => self::URGENT] + self::PLAN);
        self::assertSame(self::QUALITY, $state['agenda']['target']);
        self::assertSame(1, $state['round']);
    }

    public function test_nova_rodada_prioriza_antecipacao_fundamentada_entre_os_cartoes_que_restam(): void
    {
        $state = self::opening();
        foreach (self::TOPICS as $path => $card) {
            $state['progress'][$path] = ['status' => 'resolved'];
        }
        foreach ([self::PANEL, self::TRANSLATIONS] as $path) {
            $state['questions'][] = ['round' => 1, 'dimension' => 'operation.channels', 'path' => $path, 'advanced' => true];
        }
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, ['urgency' => self::URGENT] + self::PLAN);
        self::assertSame(2, $state['round']);
        self::assertSame('discovery', $state['next']);
        self::assertSame(self::READER, $state['agenda']['target']);
    }

    #[TestWith(['deferred'])]
    #[TestWith(['resolved'])]
    #[TestWith(['exempt'])]
    public function test_urgencia_nao_reabre_assunto_tratado(string $status): void
    {
        $state = self::opening();
        $state['progress'][self::READER] = compact('status');
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, ['urgency' => self::URGENT] + self::PLAN);
        self::assertSame(self::QUALITY, $state['agenda']['target']);
        self::assertSame($status, $state['progress'][self::READER]['status']);
    }

    #[TestWith(['/topics/outlook', 'preferred'])]
    #[TestWith(['/topics/reuse', 'observe'])]
    public function test_urgencia_sozinha_nao_torna_um_cartao_obrigatorio(string $path, string $requirement): void
    {
        $state = self::opening();
        $state['cards'][$path] = compact('requirement') + ['dimension' => 'product.outlook'] + self::REQUIRED;
        $plan = ['urgency' => ['path' => $path] + self::URGENT] + self::PLAN;
        $state = RoundSchedule::apply($state, $state['cards'] + self::CHANNELS, $plan);
        self::assertSame(self::QUALITY, $state['agenda']['target']);
        self::assertNotContains($path, $state['remaining']);
    }

    #[TestWith(['path', '/contexts/inativo/humanText/decisions/rtl'])]
    #[TestWith(['turn', 2])]
    #[TestWith(['turn', 3])]
    #[TestWith(['turn', 4])]
    #[TestWith(['quote', 'Quero ler da direita para a esquerda.'])]
    #[TestWith(['quote', ' '])]
    public function test_recusa_antecipacao_sem_alvo_ativo_ou_citacao_literal_do_cliente(string $field, int|string $value): void
    {
        $plan = ['urgency' => [$field => $value] + self::URGENT] + self::PLAN;
        $this->expectException(UnexpectedValueException::class);
        RoundSchedule::apply(self::opening(), self::TOPICS + self::CHANNELS, $plan);
    }

    public function test_sondagem_do_cenario_mantem_precedencia_sem_repetir_uma_dimensao_antes_das_demais(): void
    {
        $probe = ['path' => self::ACTORS, 'gap' => 'Quem valida as correspondências?', 'impact' => 'Define quem encerra a comparação.'];
        $plan = ['scenario' => ['steps' => [], 'probe' => $probe]] + self::PLAN;
        $state = RoundSchedule::apply(self::opening(), self::TOPICS + self::CHANNELS, $plan);
        self::assertSame(self::ACTORS, $state['agenda']['target']);
        $state['questions'][] = ['round' => 1, 'dimension' => 'product.actors', 'path' => self::ACTORS];
        $state = RoundSchedule::apply($state, self::TOPICS + self::CHANNELS, $plan);
        self::assertSame(self::QUALITY, $state['agenda']['target']);
    }
}
