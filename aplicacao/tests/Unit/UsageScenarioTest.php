<?php

declare(strict_types=1);

namespace Tests\Unit;

use MadHive\KnowledgeLab\RoundSchedule;
use MadHive\KnowledgeLab\UsageScenario;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/RoundSchedule.php';

final class UsageScenarioTest extends TestCase
{
    private const PATH = '/cards/users.primary-actors';

    private const GAP = [
        'path' => self::PATH, 'gap' => 'Quem confere a devolução?',
        'impact' => 'Define quando o exemplar volta ao catálogo.',
    ];

    private const EVENT = ['kind' => 'trigger', 'turn' => 1, 'quote' => 'alguém devolve o livro'];

    private const ACTOR = ['kind' => 'actor', 'turn' => 3, 'quote' => 'A bibliotecária'];

    private const SCENARIO = ['steps' => [self::EVENT, self::ACTOR], 'probe' => self::GAP];

    private const TOPIC = ['dimension' => 'actors', 'requirement' => 'required', 'current' => ['status' => 'pending']];

    private const CARDS = [
        self::PATH => self::TOPIC,
        '/cards/scope.functional-scope' => ['dimension' => 'scope'] + self::TOPIC,
        '/cards/operation.growth' => ['requirement' => 'preferred', 'dimension' => 'outlook'] + self::TOPIC,
        '/cards/technology.resources' => ['requirement' => 'preferred'] + self::TOPIC,
    ];

    private const STATE = [
        'history' => [
            ['role' => 'client', 'text' => 'Quando alguém devolve o livro, a gente anota num caderno.'],
            ['role' => 'discovery', 'text' => 'O aluno faz a conferência?'],
            ['role' => 'client', 'text' => 'A bibliotecária registra as devoluções.'],
        ],
        'cards' => self::CARDS, 'progress' => [], 'agenda' => null, 'round' => 1,
        'questions' => [], 'offered' => [], 'selected' => null,
    ];

    private const PLAN = [
        'scenario' => self::SCENARIO, 'updates' => [], 'order' => ['/cards/scope.functional-scope'],
        'action' => 'continue', 'selected' => [], 'clarification' => null,
    ];

    public function test_prioridade_sem_promover_citacoes_a_decisoes(): void
    {
        $state = RoundSchedule::apply(self::STATE, self::CARDS, self::PLAN);
        self::assertSame(self::PATH, $state['agenda']['target']);
        self::assertSame(self::SCENARIO, UsageScenario::forTurn($state));
        self::assertSame([], $state['progress']);
        self::assertFalse($state['minimum']);
        self::assertSame('insufficient', $state['coverage']['actors']['status']);
    }

    #[TestWith([2, 'O aluno'])]
    #[TestWith([1, 'A bibliotecária'])]
    #[TestWith([1, 'Quando o livro'])]
    #[TestWith([3, ' '])]
    #[TestWith([40, 'A bibliotecária'])]
    public function test_rejeita_atribuicao_de_fala_sem_evidencia_no_turno_indicado(int $turn, string $quote): void
    {
        $this->expectException(UnexpectedValueException::class);
        UsageScenario::fromPlan(self::STATE, self::CARDS, ['steps' => [compact('turn', 'quote') + self::EVENT], 'probe' => null]);
    }

    public function test_rejeita_duplicata_da_mesma_evidencia(): void
    {
        $this->expectException(UnexpectedValueException::class);
        UsageScenario::fromPlan(self::STATE, self::CARDS, ['steps' => [self::EVENT, self::EVENT], 'probe' => null]);
    }

    #[TestWith(['/cards/unknown'])]
    #[TestWith(['/cards/technology.resources'])]
    #[TestWith(['/cards/operation.growth'])]
    #[TestWith(['/cards/access.control'])]
    public function test_nao_promove_pontos_fora_do_escopo_obrigatorio(string $path): void
    {
        $this->expectException(UnexpectedValueException::class);
        UsageScenario::fromPlan(self::STATE, self::CARDS, ['steps' => [], 'probe' => ['path' => $path] + self::GAP]);
    }

    #[TestWith(['resolved'])]
    #[TestWith(['exempt'])]
    #[TestWith(['deferred'])]
    public function test_assunto_ja_tratado_fica_fora_da_sondagem(string $status): void
    {
        $state = self::STATE;
        $state['progress'][self::PATH] = compact('status');
        $actual = RoundSchedule::apply($state, self::CARDS, self::PLAN);
        self::assertNull($actual['scenario']['probe']);
        self::assertSame('/cards/scope.functional-scope', $actual['agenda']['target']);
    }

    public function test_teto_da_dimensao_prevalece_e_a_sondagem_nao_vaza_para_outra_pergunta(): void
    {
        $state = self::STATE;
        $question = ['dimension' => 'actors', 'round' => 1, 'path' => self::PATH];
        $state['questions'] = [$question, $question];
        $actual = RoundSchedule::apply($state, self::CARDS, self::PLAN);
        self::assertSame('/cards/scope.functional-scope', $actual['agenda']['target']);
        self::assertNull(UsageScenario::forTurn($actual)['probe']);
        self::assertSame(self::SCENARIO['steps'], UsageScenario::forTurn($actual)['steps']);
    }

    public function test_silencio_preserva_os_trechos_e_correcao_substitui_o_episodio(): void
    {
        $state = ['scenario' => self::SCENARIO] + self::STATE;
        self::assertSame(['steps' => self::SCENARIO['steps'], 'probe' => null], UsageScenario::fromPlan($state, self::CARDS, null));
        $state['history'][] = ['role' => 'client', 'text' => 'Corrigindo, só o diretor registra.'];
        $corrected = ['steps' => [self::EVENT, ['kind' => 'actor', 'turn' => 4, 'quote' => 'só o diretor registra']], 'probe' => null];
        self::assertSame($corrected, UsageScenario::fromPlan($state, self::CARDS, $corrected));
    }

    public function test_permite_pedir_um_exemplo_sem_pressupor_o_episodio_e_nao_prioriza_a_mesma_sondagem_duas_vezes(): void
    {
        $scenario = ['steps' => [], 'probe' => self::GAP];
        self::assertSame($scenario, UsageScenario::fromPlan(self::STATE, self::CARDS, $scenario));
        $state = self::STATE;
        $state['questions'][] = ['path' => self::PATH, 'probe' => self::GAP];
        self::assertNull(UsageScenario::fromPlan($state, self::CARDS, $scenario)['probe']);
        self::assertSame(['steps' => [], 'probe' => null], UsageScenario::forTurn(self::STATE));
    }
}
