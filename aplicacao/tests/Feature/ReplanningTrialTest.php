<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use InvalidArgumentException;
use MadHive\KnowledgeLab\Exploration;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\ReplanningTrial;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';
require_once __DIR__.'/../../../tools/knowledge-lab/ReplanningTrial.php';

/** Verifica o isolamento dos ensaios, sem atribuir uma avaliação semântica às respostas simuladas. */
final class ReplanningTrialTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90];

    private const PLAN = [
        'summary' => 'Planejamento.',
        'result' => [
            'status' => 'completed', 'outcome' => 'round_planned',
            'outputs' => [
                'updates' => [], 'order' => [], 'action' => 'continue', 'selected' => [],
                'clarification' => null, 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ],
        ],
    ];

    /** @var list<PreparedCall> */
    private array $calls = [];

    private function lab(array ...$responses): Interview
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call) use (&$responses): BackendResult {
                $this->calls[] = $call;

                return new BackendResult(json_encode(array_shift($responses), JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            }
        );

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private static function opening(): array
    {
        $state = (new Exploration)->start(self::CONFIG, 10, '123456789abcdef0', iterative: true);
        $state['step'] = 2;
        $state['next'] = 'plan';
        $state['history'][] = ['role' => 'client', 'text' => 'Preciso controlar as reservas do salão.'];
        $state['memory'][] = 'Nota privada sobre contratos não assinados.';
        $state['timeline'][] = ['turn' => 1, 'delta' => [], 'sent' => [], 'removed' => [], 'clarify' => [], 'conflicts' => []];

        return $state;
    }

    public function test_pareamento_preserva_a_abertura_e_separa_o_historico_de_cada_entrevista(): void
    {
        $opening = self::opening();
        $pair = ReplanningTrial::pair($opening);
        self::assertSame(['vigente', 'candidata'], array_keys($pair));
        self::assertNotEmpty($pair['vigente']['pairId']);
        self::assertNotSame($pair['vigente']['pairId'], ReplanningTrial::pair($opening)['vigente']['pairId']);
        self::assertSame('vigente', $pair['vigente']['variant']);
        self::assertSame(array_replace($pair['vigente'], ['variant' => 'candidata']), $pair['candidata']);
        foreach ($opening as $key => $value) {
            if ($key !== 'cards') {
                self::assertSame($value, $pair['vigente'][$key], $key);
            }
        }
        self::assertNotEmpty($pair['vigente']['cards']);
        $pair['vigente']['history'][] = ['role' => 'discovery', 'text' => 'Quem confirma a reserva?'];
        $pair['vigente']['memory'][] = 'Nova nota de Melvin.';
        self::assertSame($opening['history'], $pair['candidata']['history']);
        self::assertSame($opening['memory'], $pair['candidata']['memory']);
    }

    public function test_apenas_os_planos_da_candidata_recebem_a_orientacao_nas_duas_rodadas(): void
    {
        $opening = self::opening();
        $pair = ReplanningTrial::pair($opening);
        $lab = $this->lab(...array_fill(0, 8, self::PLAN));
        $instructions = null;
        foreach ([1, 2] as $round) {
            foreach (['livre' => $opening] + $pair as $variant => $state) {
                $state['round'] = $round;
                $state['step'] = $round === 1 ? 2 : 10;
                $lab->advance($state);
                $call = end($this->calls);
                $context = json_decode($call->request->inputs()->context, true, flags: JSON_THROW_ON_ERROR);
                self::assertSame('plan', $context['signal']);
                self::assertSame($round, $context['round']);
                if ($variant === 'livre') {
                    $reference = $call->request->inputs();
                } else {
                    self::assertEquals($reference, $call->request->inputs());
                }
                if ($variant === 'candidata') {
                    $instructions ??= $call->request->developerInstructions;
                    self::assertNotEmpty($instructions);
                    self::assertSame($instructions, $call->request->developerInstructions);
                } else {
                    self::assertSame([], $call->request->developerInstructions);
                }
            }
        }
        foreach ($pair as $state) {
            $state['next'] = 'check';
            $lab->advance($state);
            $call = end($this->calls);
            self::assertSame('check', json_decode($call->request->inputs()->context, true, flags: JSON_THROW_ON_ERROR)['signal']);
            self::assertSame([], array_intersect($instructions, $call->request->developerInstructions));
        }
        self::assertNotEmpty($this->calls[6]->request->developerInstructions);
        self::assertSame($this->calls[6]->request->developerInstructions, $this->calls[7]->request->developerInstructions);
        foreach ($this->calls as $call) {
            self::assertSame('plan-briefing-round', $call->workId);
            $payload = $call->prompt.$call->developerInstructions.json_encode($call->request->inputs(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            foreach ([$opening['memory'][0], $opening['seed'], $pair['vigente']['pairId'], 'entrevista-pareada', '"variant"', '"pairId"'] as $private) {
                self::assertStringNotContainsString($private, $payload);
            }
        }
    }

    #[TestWith([['case' => 'progressivo']])]
    #[TestWith([['step' => 3]])]
    #[TestWith([['next' => 'evidence']])]
    #[TestWith([['trial' => 'retomada']])]
    #[TestWith([['continuation' => 'sessao-existente']])]
    #[TestWith([['history' => []]])]
    #[TestWith([['history' => [['role' => 'discovery', 'text' => 'Olá!']]]])]
    #[TestWith([['memory' => []]])]
    #[TestWith([['timeline' => [['turn' => 3]]]])]
    public function test_pareamento_recusa_aberturas_incompativeis(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReplanningTrial::pair(array_replace(self::opening(), $changes));
    }

    #[TestWith(['expedicao-a'])]
    #[TestWith(['expedicao-b'])]
    #[TestWith(['expedicao-c'])]
    #[TestWith(['festival'])]
    #[TestWith(['grafica'])]
    #[TestWith(['acervo'])]
    #[TestWith(['partituras'])]
    #[TestWith(['museu'])]
    #[TestWith(['reservas'])]
    public function test_cada_par_compara_a_mesma_pausa_antes_do_replanejamento(string $case): void
    {
        $lab = $this->lab(self::PLAN, self::PLAN);
        foreach (['vigente', 'candidata'] as $variant) {
            $state = ReplanningTrial::start($case, $variant, self::CONFIG);
            self::assertSame('iterativo', $state['case']);
            self::assertSame(6, $state['step']);
            self::assertSame('plan', $state['next']);
            self::assertSame('ask', $state['agenda']['mode']);
            self::assertNull($state['continuation']);
            self::assertSame(['client', 'discovery', 'client'], array_column($state['history'], 'role'));
            self::assertSame(3, end($state['timeline'])['turn']);
            self::assertNotEmpty($state['progress']);
            self::assertNotEmpty($state['sources']);
            foreach ($state['sources'] as $sources) {
                foreach ($sources as $source) {
                    self::assertSame(1, $source['turn']);
                    self::assertStringContainsString($source['quote'], $state['history'][0]['text']);
                }
            }
            $lab->advance($state);
            $input = end($this->calls)->request->inputs();
            self::assertSame($state['agenda']['target'], $input->focus);
            self::assertSame($state['history'], array_map(static fn ($turn) => (array) $turn, $input->history));
        }

        [$current, $candidate] = $this->calls;
        self::assertSame('plan-briefing-round', $current->workId);
        self::assertSame($current->workId, $candidate->workId);
        self::assertEquals($current->request->inputs(), $candidate->request->inputs());
        self::assertSame([], $current->request->developerInstructions);
        self::assertNotEmpty($candidate->request->developerInstructions);
        foreach ($candidate->request->developerInstructions as $instruction) {
            self::assertStringContainsString($instruction, $candidate->developerInstructions);
            self::assertStringNotContainsString($instruction, $current->developerInstructions);
        }
    }

    public function test_na_expedicao_somente_a_terceira_fala_varia_na_entrada_do_planejador(): void
    {
        $lab = $this->lab(self::PLAN, self::PLAN, self::PLAN);
        foreach (['expedicao-a', 'expedicao-b', 'expedicao-c'] as $case) {
            $lab->advance(ReplanningTrial::start($case, 'vigente', self::CONFIG));
        }

        $answers = [];
        $contexts = [];
        foreach ($this->calls as $call) {
            $input = $call->request->inputs();
            $answers[] = $input->history[2]->text;
            unset($input->history[2]->text);
            $contexts[] = $input;
        }
        self::assertCount(3, array_unique($answers));
        self::assertStringStartsWith($answers[0], $answers[1]);
        self::assertStringStartsWith($answers[0], $answers[2]);
        self::assertEquals($contexts[0], $contexts[1]);
        self::assertEquals($contexts[0], $contexts[2]);
    }

    public function test_outro_ensaio_candidato_e_conferencia_de_suficiencia_preservam_as_instrucoes_originais(): void
    {
        $state = ['variant' => 'candidata', 'next' => 'plan', 'step' => 7];
        self::assertSame([], ReplanningTrial::instructions($state));
        $state['replanning'] = true;
        $state['next'] = 'check';
        self::assertSame([], ReplanningTrial::instructions($state));
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_instrucao_experimental_so_reaparece_no_plano_seguinte_da_entrevista_pareada(bool $paired): void
    {
        $question = $paired ? 'Quem confirma as reservas?' : 'Quem aprova os cancelamentos?';
        $lab = $this->lab(
            self::PLAN,
            ['summary' => 'Esclarecer.', 'result' => [
                'status' => 'needs_creator', 'message_to_creator' => [
                    'version' => 1, 'blocks' => [['type' => 'text', 'text' => $question]],
                ],
            ]],
            ['summary' => 'A secretaria.', 'result' => [
                'status' => 'completed', 'outcome' => 'improvised', 'outputs' => ['notes' => []],
            ]],
            ['summary' => 'Sem alterações.', 'result' => [
                'status' => 'completed', 'outcome' => 'evidence_extracted', 'outputs' => ['contexts' => []],
            ]],
            self::PLAN,
        );
        $state = $paired ? ReplanningTrial::pair(self::opening())['candidata'] : ReplanningTrial::start('festival', 'candidata', self::CONFIG);
        foreach (['discovery', 'client', 'evidence', 'plan', 'discovery'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertSame(['plan-briefing-round', 'discovery-briefing', 'explore-client', 'extract-briefing-evidence', 'plan-briefing-round'],
            array_column($this->calls, 'workId'));
        $instructions = $this->calls[0]->request->developerInstructions;
        self::assertNotEmpty($instructions);
        foreach (array_slice($this->calls, 1, 3) as $call) {
            foreach ($instructions as $instruction) {
                self::assertStringNotContainsString($instruction, $call->developerInstructions);
                self::assertStringNotContainsString($instruction, $call->prompt);
            }
        }
        self::assertSame($paired ? $instructions : [], $this->calls[4]->request->developerInstructions);
        if ($paired) {
            foreach ([$this->calls[1], $this->calls[3], $this->calls[4]] as $call) {
                $payload = $call->prompt.json_encode($call->request->inputs(), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
                foreach ([$state['memory'][0], $state['seed'], $state['pairId'], 'entrevista-pareada', '"variant"'] as $private) {
                    self::assertStringNotContainsString($private, $payload);
                }
            }
        }
    }

    #[TestWith(['inexistente', 'vigente'])]
    #[TestWith(['', 'candidata'])]
    #[TestWith(['expedicao-a', 'inexistente'])]
    #[TestWith(['festival', ''])]
    public function test_recusa_caso_ou_variante_desconhecidos(string $case, string $variant): void
    {
        $this->expectException(InvalidArgumentException::class);
        ReplanningTrial::start($case, $variant, self::CONFIG);
    }
}
