<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use InvalidArgumentException;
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
