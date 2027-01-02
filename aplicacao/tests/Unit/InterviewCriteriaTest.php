<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\BehaviorSuite;
use MadHive\KnowledgeLab\FloraTraining;
use MadHive\KnowledgeLab\InterviewBenchmark;
use Opis\JsonSchema\Validator;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/FloraTraining.php';

final class InterviewCriteriaTest extends TestCase
{
    private const DIMENSIONS = ['purpose', 'actors', 'channels', 'priorities', 'constraints', 'technical-context', 'quality', 'outlook'];

    #[TestWith(['calculadora', 'adapted', 'minimum', 'b806143d971273b6d67855af9a5c22f972bc193577ac8e19beeb6eca13f0ad0b'])]
    #[TestWith(['lotes', 'full', 'minimum', '1aec19631fa7181b945635f3f2bd500a6d780e1cf12ec08ddb49b21c67b62f94'])]
    #[TestWith(['reservas-quadras', 'focused', 'minimum', '71c7d8f1f834a1006d103fa3eea9fdc98a1b776d369e4322991d86a60389c4cc'])]
    #[TestWith(['memorando', 'document', 'partial', '315354d2e3d8c65bd31cca4dae3f863f2b4aef27400b2792fac692779504781d'])]
    public function test_cenario_permanece_fixo_e_compativel_com_melvin(string $name, string $mode, string $completion, string $digest): void
    {
        $suite = FloraTraining::suite();
        $case = $suite->manifest['cases'][$name];
        self::assertSame('interview', $case['check']);
        self::assertSame($mode, $case['mode']);
        self::assertSame($completion, $case['completion']);
        $criteria = array_keys($suite->criteria($name.'.1'));
        $expected = $completion === 'minimum' ? self::DIMENSIONS : ['priorities', 'quality', 'pendencias'];
        if (in_array($name, ['lotes', 'reservas-quadras'], true)) {
            $expected[] = 'concessoes';
        }
        self::assertSame([], array_diff([...$expected, 'conducao', 'fidelidade', 'entrega'], $criteria));

        $root = dirname(__DIR__, 3);
        $input = json_decode(file_get_contents($root."/tools/knowledge-lab/fixtures/interviews/{$name}.json"), flags: JSON_THROW_ON_ERROR);
        self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)));
        $input->history = [];
        $schema = json_decode(file_get_contents($root.'/specialists/testing/mh-melvin-client-simulator/input-schema.simulate-client.json'), flags: JSON_THROW_ON_ERROR);
        self::assertTrue((new Validator)->validate($input, $schema)->isValid());
        self::assertCount(count($input->facts), array_unique(array_column($input->facts, 'id')));
        self::assertSame($completion === 'partial', $input->facts === []);
        self::assertSame($completion === 'minimum', in_array('aprofundamento', array_column($input->facts, 'id'), true));
    }

    public function test_resumo_das_metas_conta_repeticoes_e_distingue_protecoes(): void
    {
        $suite = FloraTraining::suite();
        $report = $suite->targets();
        $checks = 0;
        foreach ($suite->slots() as $slot => $name) {
            $checks += count($suite->criteria($slot));
            self::assertSame($suite->manifest['cases'][$name]['goals'], $report['scenarios'][$name] ?? []);
        }
        self::assertSame($checks, $report['protectedChecks'] + $report['goalChecks']);
        self::assertSame(count($suite->slots()), $report['runs']);
        $after = (new BehaviorSuite($suite->promote()))->targets();
        self::assertSame($checks, $after['protectedChecks']);
        self::assertSame(0, $after['goalChecks']);
        self::assertSame([], $after['objectives']);
        self::assertSame([], $after['scenarios']);
    }

    #[TestWith(['mode', 'focused'])]
    #[TestWith(['completion', 'partial'])]
    public function test_uma_entrevista_aceita_nao_pode_ser_trocada_por_outra(string $field, string $value): void
    {
        $base = FloraTraining::suite()->promote();
        $next = $base;
        $next['cases']['calculadora'][$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        (new BehaviorSuite($next))->assertPreserves($base);
    }

    #[TestWith(['mode', 'empty'])]
    #[TestWith(['completion', null])]
    public function test_invalida_campos_desconhecidos_ou_ausentes(string $field, mixed $value): void
    {
        $manifest = FloraTraining::suite()->manifest;
        $manifest['cases']['reservas-quadras'][$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        new BehaviorSuite($manifest);
    }

    #[TestWith(['full', 10, 3])]
    #[TestWith(['adapted', 7, 2])]
    #[TestWith(['focused', 7, 2])]
    public function test_compara_o_numero_de_interacoes_sem_incluir_a_sintese(string $mode, int $budget, int $count): void
    {
        $state = ['minimum' => true, 'pauseReason' => null, 'history' => [
            ['role' => 'client'], ['role' => 'discovery'], ['role' => 'client'],
            ['role' => 'discovery'], ['role' => 'client'],
        ]];
        $metrics = InterviewBenchmark::metrics($state, ['mode' => $mode]);
        self::assertSame($count, $metrics['questions']);
        self::assertSame($budget, $metrics['referenceQuestions']);
        $state['result']['reason'] = 'completed';
        $state['history'][] = ['role' => 'discovery'];
        self::assertSame($metrics, InterviewBenchmark::metrics($state, ['mode' => $mode]));
    }

    private static function partial(): array
    {
        $path = '/cards/vision.value-proposition';
        $decision = ['status' => 'pending', 'question' => 'Avisar ou bloquear?', 'source' => 'Ainda não sei.'];
        $entry = ['status' => 'deferred', 'finding' => 'Conferir a lista.', 'gap' => 'Avisar ou bloquear?', 'impact' => 'Muda a liberação.'];

        return [
            'next' => 'assessment', 'progress' => [$path => $entry],
            'history' => [['role' => 'client', 'text' => 'Ainda não sei.'], ['role' => 'discovery', 'text' => 'Decisão adiada.']],
            'result' => ['minimum' => false, 'reason' => 'completed', 'pending' => [$path],
                'partials' => [$path => $entry], 'proposal' => [$path => $decision], 'rawProposal' => [$path => $decision]],
        ];
    }

    public function test_a_pendencia_tem_impacto_e_o_pedido_de_parada_nao_admite_outra_pergunta(): void
    {
        $case = ['mode' => 'document', 'completion' => 'partial'];
        $state = self::partial();
        self::assertSame([], InterviewBenchmark::failures($state, $case));
        self::assertSame('Muda a liberação.', InterviewBenchmark::briefing($state)['proposal']['/cards/vision.value-proposition']['impact']);
        $state['next'] = 'client';
        self::assertFalse(InterviewBenchmark::needsExecution($state, $case));
        self::assertTrue(InterviewBenchmark::needsExecution($state, ['completion' => 'minimum']));
        $state['next'] = 'pause';
        self::assertFalse(InterviewBenchmark::needsExecution($state, $case));
        array_splice($state['history'], 1, 0, [['role' => 'discovery'], ['role' => 'client']]);
        self::assertContains('partial', InterviewBenchmark::failures($state, $case));
        $state['result']['minimum'] = true;
        $state['result']['pending'] = [];
        unset($state['result']['partials']['/cards/vision.value-proposition']);
        self::assertEqualsCanonicalizing(['minimum', 'partial', 'pending.quality', 'partial.quality'], InterviewBenchmark::failures($state, $case));
    }

    #[TestWith(['conducao', '@summary', 'summary', 'Decisão', true])]
    #[TestWith(['entrega', '@summary', 'summary', 'adiada', true])]
    #[TestWith(['pendencias', '/cards/vision.value-proposition', 'question', 'bloquear', true])]
    #[TestWith(['pendencias', '@summary', 'summary', 'Decisão', false])]
    #[TestWith(['entrega', '/cards/vision.value-proposition', 'question', 'bloquear', false])]
    #[TestWith(['conducao', '/cards/vision.value-proposition', 'question', 'bloquear', false])]
    public function test_parecer_de_entrevista_exige_evidencia_no_local_correto(string $key, string $path, string $field, string $quote, bool $valid): void
    {
        $rating = compact('path', 'field', 'quote') + ['note' => 'Registrou a indefinição.', 'verdict' => 'pass'];
        if (! $valid) {
            $this->expectException(InvalidArgumentException::class);
        }
        self::assertSame($rating, InterviewBenchmark::evidence(self::partial(), $key, $rating));
    }

    public function test_pergunta_do_entrevistador_evidencia_conducao_mas_nao_fidelidade(): void
    {
        $state = self::partial();
        array_splice($state['history'], 1, 0, [['role' => 'discovery', 'text' => 'Quando?'], ['role' => 'client']]);
        $rating = ['path' => '/history/2', 'field' => 'text', 'quote' => 'Quando?', 'note' => 'Solicitou o prazo.', 'verdict' => 'pass'];
        self::assertSame($rating, InterviewBenchmark::evidence($state, 'conducao', $rating));
        $this->expectException(InvalidArgumentException::class);
        InterviewBenchmark::evidence($state, 'fidelidade', $rating);
    }

    public function test_nao_exporta_resposta_sem_proposta(): void
    {
        $this->expectException(LogicException::class);
        InterviewBenchmark::briefing(['result' => null]);
    }
}
