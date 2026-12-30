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
use MadHive\KnowledgeLab\Replay;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Replay.php';
require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

final class KnowledgeLabReplayTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90];

    /** @var list<PreparedCall> */
    private array $calls = [];

    private const OPENING = 'Quero que o turno da noite veja o que mudou no balcão.';

    private const PREVIOUS = [
        'case' => 'livre', 'next' => 'ended', 'step' => 6, 'seed' => 'semente-anterior',
        'memory' => ['Ficha reservada da recepção.', 'O turno começa às 18h.'],
        'history' => [
            ['role' => 'client', 'text' => self::OPENING, 'extra' => 'metadado privado'],
            ['role' => 'discovery', 'text' => 'Como fazem hoje?'],
            ['role' => 'client', 'text' => 'Temos uma planilha.'],
            ['role' => 'discovery', 'text' => 'Síntese antiga.'],
        ],
        'known' => ['canal anterior'], 'cards' => ['critério anterior'],
        'preferences' => ['timeout' => 10], 'result' => ['reason' => 'completed'],
        'assessment' => ['text' => 'Avaliação anterior.', 'findings' => []],
        'review' => ['text' => 'Parecer anterior.'],
    ];

    private const FRESH = [
        'case' => 'iterativo', 'step' => 0, 'next' => 'client', 'seed' => 'semente-nova',
        'history' => [], 'memory' => [], 'known' => [], 'timeline' => [], 'continuation' => null,
        'preferences' => ['timeout' => 90], 'result' => null, 'assessment' => null, 'review' => null,
    ];

    #[TestWith(['calculadora'])]
    #[TestWith(['fixo'])]
    #[TestWith(['retomada'])]
    public function test_continuidade_mantem_a_fala_e_os_outros_cartoes_intactos(string $case): void
    {
        $current = Replay::continuity($case, 'vigente', []);
        $candidate = Replay::continuity($case, 'candidata', []);
        self::assertSame($current['history'], $candidate['history']);
        self::assertArrayNotHasKey('clientScript', $current);
        self::assertArrayNotHasKey('clientScript', $candidate);
        self::assertSame('evidence', $candidate['next']);
        self::assertSame([], $candidate['memory']);
        self::assertNotSame($current['revision'], $candidate['revision']);
        self::assertCount(1, $candidate['cards']['/topics/constraints']['probes']);
        unset($candidate['cards']['/topics/constraints']['probes'], $candidate['cards']['/topics/constraints']['recommendation']);
        self::assertSame($current['cards'], $candidate['cards']);
        self::assertSame($current['revision'], Replay::continuity($case, 'vigente', [])['revision']);
    }

    #[TestWith(['inexistente', 'vigente'])]
    #[TestWith(['calculadora', 'inexistente'])]
    public function test_continuidade_rejeita_recorte_desconhecido(string $case, string $variant): void
    {
        $this->expectException(InvalidArgumentException::class);
        Replay::continuity($case, $variant, []);
    }

    public function test_retomada_restrita_mantem_o_mesmo_cliente_e_so_a_abertura_em_publico(): void
    {
        $current = Replay::continuity('retomada', 'vigente', self::CONFIG, restricted: true);
        $candidate = Replay::continuity('retomada', 'candidata', self::CONFIG, restricted: true);
        $script = $current['clientScript'];
        self::assertSame($script, $candidate['clientScript']);
        self::assertNotEmpty($script['persona']);
        self::assertNotEmpty($script['facts']);
        $ids = array_column($script['facts'], 'id');
        self::assertCount(count($script['facts']), array_unique($ids));
        foreach ($script['facts'] as $fact) {
            self::assertNotEmpty($fact['topic']);
            self::assertNotEmpty($fact['answer']);
        }
        foreach ([$current, $candidate] as $state) {
            self::assertSame(1, $state['step']);
            self::assertSame('evidence', $state['next']);
            self::assertSame([['role' => 'client', 'text' => $script['opening']]], $state['history']);
            self::assertSame([], $state['memory']);
        }
        self::assertSame(Replay::continuity('retomada', 'vigente', self::CONFIG)['history'], $current['history']);
    }

    #[TestWith(['fixo'])]
    #[TestWith(['calculadora'])]
    public function test_recusa_respostas_restritas_sem_roteiro(string $case): void
    {
        $this->expectException(InvalidArgumentException::class);
        Replay::continuity($case, 'vigente', self::CONFIG, restricted: true);
    }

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
            });

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private static function reply(string $answer, array $ids): array
    {
        return ['summary' => $answer, 'result' => [
            'status' => 'completed', 'outcome' => 'replied', 'outputs' => ['fact_ids' => $ids],
        ]];
    }

    public function test_melvin_restrito_responde_a_cada_pergunta_e_retorna_a_extracao_sem_expor_a_ficha(): void
    {
        $state = Replay::continuity('retomada', 'candidata', self::CONFIG, restricted: true);
        $script = $state['clientScript'];
        $facts = array_column($script['facts'], null, 'id');
        $first = $facts['pausa-coletor'];
        $second = $facts['lista'];
        $unasked = $facts['interface'];
        $evidence = ['summary' => 'Sem alterações.', 'result' => [
            'status' => 'completed', 'outcome' => 'evidence_extracted', 'outputs' => ['contexts' => []],
        ]];
        $plan = ['summary' => 'Planejamento.', 'result' => [
            'status' => 'completed', 'outcome' => 'round_planned', 'outputs' => [
                'updates' => [], 'order' => ['/topics/channels', '/topics/constraints'],
                'clarification' => null, 'action' => 'continue', 'selected' => [],
                'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ],
        ]];
        $ask = static fn (string $text) => ['summary' => 'Esclarecer.', 'result' => [
            'status' => 'needs_creator', 'message_to_creator' => [
                'version' => 1, 'blocks' => [['type' => 'text', 'text' => $text]],
            ],
        ]];
        $lab = $this->lab(
            $evidence, $plan, $ask('O que precisa funcionar no coletor sem sinal?'), self::reply($first['answer'], [$first['id']]),
            $evidence, $plan, $ask('O que deve voltar no coletor?'), self::reply($second['answer'], [$second['id']]),
            $evidence,
        );
        foreach (['plan', 'discovery', 'client', 'evidence', 'plan', 'discovery', 'client', 'evidence', 'plan'] as $index => $next) {
            $history = $state['history'];
            $state = $lab->advance($state);
            self::assertSame($index + 2, $state['step']);
            self::assertSame($next, $state['next']);
            $call = $this->calls[$index];
            if ($next === 'evidence') {
                self::assertSame('simulate-client', $call->workId);
                $inputs = json_decode(json_encode($call->request->inputs(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
                self::assertEquals(['history' => $history] + $script, $inputs);
            } else {
                self::assertStringNotContainsString($script['persona'], $call->prompt);
                self::assertStringNotContainsString($unasked['answer'], $call->prompt);
                self::assertStringNotContainsString($first['id'], $call->prompt);
                self::assertStringNotContainsString('disclosures', $call->prompt);
                self::assertStringNotContainsString('clientScript', $call->prompt);
            }
        }
        self::assertSame([$first['answer'], $second['answer']], [
            $this->calls[4]->request->inputs()->statement, $this->calls[8]->request->inputs()->statement,
        ]);
        self::assertSame([[$first['id']], [$second['id']]], $state['disclosures']);
        $report = $lab->report($state);
        self::assertSame($state['history'], $report['history']);
        self::assertArrayNotHasKey('clientScript', $report);
        self::assertArrayNotHasKey('disclosures', $report);
        $public = json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
        self::assertStringNotContainsString($script['persona'], $public);
        self::assertStringNotContainsString($unasked['answer'], $public);
        self::assertStringNotContainsString($first['id'], $public);
    }

    public function test_resposta_restrita_rejeita_identificador_de_fato_adulterado(): void
    {
        $state = Replay::continuity('retomada', 'vigente', self::CONFIG, restricted: true);
        $state['history'][] = ['role' => 'discovery', 'text' => 'O que precisa funcionar sem sinal?'];
        $state['step'] = 4;
        $state['next'] = 'client';
        $lab = $this->lab(self::reply('Podemos parar.', ['fato-adulterado']));

        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }

    #[TestWith(['livre', 'ended', 'completed'])]
    #[TestWith(['iterativo', 'ended', 'completed'])]
    #[TestWith(['progressivo', 'review', 'limit'])]
    #[TestWith(['progressivo', 'ended', 'stopped'])]
    public function test_reinicia_na_leitura_da_abertura_sem_importar_decisoes_e_avaliacoes(string $case, string $next, string $reason): void
    {
        $previous = array_replace(self::PREVIOUS, compact('case', 'next'), ['result' => ['reason' => $reason]]);
        $state = Replay::from($previous, self::FRESH);
        self::assertSame(array_replace(self::FRESH, [
            'step' => 1, 'next' => 'evidence', 'seed' => $previous['seed'], 'memory' => $previous['memory'],
            'history' => [['role' => 'client', 'text' => self::OPENING]],
        ]), $state);

        $report = (new Interview($this->app->make(CodexSettings::class)))->report($state);
        self::assertSame($state['history'], $report['history']);
        self::assertArrayNotHasKey('memory', $report);
        self::assertArrayNotHasKey('seed', $report);
        self::assertArrayNotHasKey('preferences', $report);
    }

    #[TestWith([['case' => 'calculadora-idiomas']])]
    #[TestWith([['next' => 'client']])]
    #[TestWith([['assessment' => null]])]
    #[TestWith([['assessment' => ['text' => ' ', 'findings' => []]]])]
    #[TestWith([['assessment' => ['text' => 'Um parecer.', 'findings' => null]]])]
    #[TestWith([['result' => ['reason' => 'failed']]])]
    #[TestWith([['seed' => null]])]
    #[TestWith([['history' => []]])]
    #[TestWith([['history' => [['role' => 'discovery', 'text' => 'Uma pergunta.']]]])]
    #[TestWith([['history' => [['role' => 'client', 'text' => ' ']]]])]
    #[TestWith([['memory' => null]])]
    #[TestWith([['memory' => []]])]
    #[TestWith([['memory' => ['nota' => 'texto']]])]
    #[TestWith([['memory' => ['nota', null]]])]
    public function test_recusa_origem_sem_avaliacao_ou_sem_cliente_reproduzivel(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        Replay::from(array_replace(self::PREVIOUS, $changes), self::FRESH);
    }

    #[TestWith([['step' => 2]])]
    #[TestWith([['case' => 'livre']])]
    #[TestWith([['next' => 'evidence']])]
    #[TestWith([['history' => [['role' => 'client', 'text' => 'Já comecei.']]]])]
    #[TestWith([['memory' => ['Outro cliente.']]])]
    #[TestWith([['continuation' => 'sessão anterior']])]
    public function test_nao_sobrepoe_uma_entrevista_iniciada(array $changes): void
    {
        $this->expectException(InvalidArgumentException::class);
        Replay::from(self::PREVIOUS, array_replace(self::FRESH, $changes));
    }
}
