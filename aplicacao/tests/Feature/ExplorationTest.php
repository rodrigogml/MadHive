<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use LogicException;
use MadHive\KnowledgeLab\Interview;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

/** Exercita a entrevista livre com os contratos reais e respostas locais no transporte do BigHeads. */
final class ExplorationTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-privado'];

    private const OPENING = 'Quero organizar os empréstimos de instrumentos da minha escola.';

    private const NOTE = 'O acervo inclui um fagote emprestado em 2019.';

    private const QUESTION = [
        'summary' => 'Esclarecer os responsáveis.',
        'result' => ['status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => [
            ['type' => 'text', 'text' => 'Quem registra os empréstimos?'],
        ]]],
    ];

    private const FINDING = [
        'kind' => 'strength', 'turns' => [1, 2],
        'observation' => 'A pergunta distinguiu quem registra de quem toma emprestado.',
        'suggestion' => 'Preservar a pergunta sobre os responsáveis.',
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
            function (PreparedCall $call, ExecutorConfig $config) use (&$responses): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                self::assertSame('codex-simulado', $config->executable);
                $this->calls[] = $call;
                $response = array_shift($responses);

                return new BackendResult(json_encode($response, JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            });

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private function client(string $text = self::OPENING, array $notes = [self::NOTE]): array
    {
        return ['summary' => $text, 'result' => [
            'status' => 'completed', 'outcome' => 'improvised', 'outputs' => ['notes' => $notes],
        ]];
    }

    private function assessment(array $turns = [1, 2]): array
    {
        return ['summary' => 'Foi fácil explicar a rotina.', 'result' => [
            'status' => 'completed', 'outcome' => 'assessed',
            'outputs' => ['findings' => [array_replace(self::FINDING, ['turns' => $turns])]],
        ]];
    }

    private function opening(Interview $lab): array
    {
        $state = $lab->start('iterativo', self::CONFIG);
        foreach (['plan', 'discovery', 'client'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }

        return $state;
    }

    private function plan(): array
    {
        return ['summary' => 'Identificar os operadores.', 'result' => [
            'status' => 'completed', 'outcome' => 'round_planned', 'outputs' => [
                'updates' => [], 'order' => ['/cards/users.primary-actors'],
                'clarification' => null, 'action' => 'continue', 'selected' => [],
                'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ],
        ]];
    }

    public function test_interromper_uma_entrevista_preserva_a_pergunta_e_permite_parecer_do_cliente(): void
    {
        $lab = $this->lab($this->client(), $this->plan(), self::QUESTION, $this->assessment());
        $state = $this->opening($lab);
        $stopped = $lab->stop($state);
        self::assertSame('assessment', $stopped['next']);
        self::assertSame('stopped', $stopped['result']['reason']);
        self::assertSame($state['history'], $stopped['history']);
        self::assertCount(3, $this->calls);
        $lab->assess($stopped);
        self::assertSame('stopped', $this->calls[3]->request->inputs()->reason);
        self::assertSame([self::NOTE], $this->calls[3]->request->inputs()->memory);
        self::assertStringNotContainsString(self::NOTE, $this->calls[1]->prompt);
        self::assertStringNotContainsString(self::NOTE, $this->calls[2]->prompt);
    }

    #[TestWith([[3]])]
    #[TestWith([[2, 2]])]
    public function test_parecer_rejeita_referencias_a_falas_inexistentes_ou_repetidas(array $turns): void
    {
        $lab = $this->lab($this->client(), $this->plan(), self::QUESTION, $this->assessment($turns));
        $stopped = $lab->stop($this->opening($lab));
        $this->expectException(UnexpectedValueException::class);
        $lab->assess($stopped);
    }

    public function test_abertura_sem_memoria_e_recusada(): void
    {
        $lab = $this->lab($this->client(notes: []));
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($lab->start('iterativo', self::CONFIG));
    }

    #[TestWith(['assess'])]
    #[TestWith(['review'])]
    public function test_abertura_isolada_nao_autoriza_parecer(string $action): void
    {
        $lab = $this->lab($this->client());
        $state = $lab->advance($lab->start('iterativo', self::CONFIG));
        $stopped = $lab->stop($state);
        self::assertSame('ended', $stopped['next']);
        $this->expectException(LogicException::class);
        $lab->$action($stopped);
    }
}
