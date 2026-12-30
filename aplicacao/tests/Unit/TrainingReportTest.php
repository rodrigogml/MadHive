<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\TrainingReport;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/reports/TrainingReport.php';

final class TrainingReportTest extends TestCase
{
    private const RUN = [
        'result' => ['failures' => [], 'pending' => []],
        'preferences' => ['model' => 'modelo', 'effort' => 'low', 'other' => 'privado'],
        'expected' => ['protected' => ['base' => 'privado'], 'goals' => ['meta' => 'privado']],
        'history' => [['text' => 'privado']],
        'ratings' => [
            'base' => ['verdict' => 'pass', 'quote' => 'privado'],
            'meta' => ['verdict' => 'pass', 'note' => 'privado'],
        ],
    ];

    private static function compare(array $attempts, array $manifests = []): array
    {
        return TrainingReport::compare(
            array_keys($attempts),
            static fn ($id, $slot) => $slot !== null ? $attempts[$id][$slot] : [
                'id' => $id, 'suite' => 4, 'revision' => 'assinatura-'.$id, 'variant' => 'candidata',
                'status' => 'failed', 'objectives' => ['meta' => 'privado'],
                'results' => array_map(static fn ($run) => $run['result'], $attempts[$id]),
            ],
            static fn ($id) => $manifests[$id] ?? ['revision' => 4],
        );
    }

    public function test_separa_os_pareceres_do_resultado_estrutural_e_omite_o_conteudo_privado(): void
    {
        $plan = $question = $synthesis = $interview = self::RUN;
        $plan['result']['failures'] = ['queue'];
        $question['expected']['check'] = 'next-question';
        $question['result']['pending'] = ['protected.base'];
        $question['ratings']['base']['verdict'] = 'inconclusive';
        $synthesis['expected']['check'] = 'synthesis';
        $synthesis['result']['pending'] = ['execution'];
        unset($synthesis['ratings']);
        $interview['expected']['check'] = 'interview';
        $interview['result']['failures'] = ['goal.meta'];
        $interview['ratings']['meta']['verdict'] = 'fail';
        $interview['interview'] = ['questions' => 7, 'checkpoint' => 'privado'];
        [$report] = self::compare(['a' => [
            'plano.1' => self::RUN, 'plano.2' => $plan, 'pergunta.1' => $question,
            'sintese.1' => $synthesis, 'visita.guiada.1' => $interview,
        ]]);

        self::assertSame('failed', $report['status']);
        self::assertSame(['passed' => 1, 'failed' => 2, 'pending' => 2], $report['totals']['runs']);
        self::assertSame(['pass' => 3, 'fail' => 0, 'inconclusive' => 1, 'missing' => 1], $report['totals']['protected']);
        self::assertSame(['pass' => 3, 'fail' => 1, 'inconclusive' => 0, 'missing' => 1], $report['totals']['goals']);
        self::assertSame(['passed' => 1, 'failed' => 1, 'pending' => 0], $report['groups']['plan']['runs']);
        self::assertSame(2, $report['groups']['plan']['goals']['pass']);
        self::assertSame(1, $report['groups']['next-question']['protected']['inconclusive']);
        self::assertSame(1, $report['groups']['synthesis']['goals']['missing']);
        self::assertSame(7, $report['groups']['visita.guiada.1']['questions']);
        self::assertSame(1, $report['groups']['visita.guiada.1']['goals']['fail']);
        self::assertSame([], $report['lostPasses']);
        self::assertStringNotContainsString('privado', json_encode($report, JSON_THROW_ON_ERROR));
    }

    public function test_cada_repeticao_e_comparada_com_a_primeira_tentativa(): void
    {
        $failed = $pending = self::RUN;
        $failed['result'] = ['failures' => ['status'], 'pending' => ['goal.meta']];
        $failed['ratings']['meta']['verdict'] = 'inconclusive';
        $pending['result']['pending'] = ['execution'];
        unset($pending['ratings']);
        [$first, $second, $third] = self::compare([
            'a' => ['visita.1' => self::RUN, 'visita.2' => self::RUN, 'visita.3' => $failed],
            'b' => ['visita.1' => $failed, 'visita.2' => $pending, 'visita.3' => self::RUN],
            'c' => ['visita.1' => self::RUN, 'visita.2' => $pending, 'visita.3' => $failed],
        ]);
        self::assertSame([], $first['lostPasses']);
        self::assertSame(['visita.1', 'visita.2'], $second['lostPasses']);
        self::assertSame(['passed' => 1, 'failed' => 1, 'pending' => 1], $second['totals']['runs']);
        self::assertSame(['visita.2'], $third['lostPasses']);
        self::assertSame(['inconclusive', 'missing', 'missing'], array_column($second['lostChecks'], 'after'));
        self::assertSame(['goals', 'protected', 'goals'], array_column($second['lostChecks'], 'kind'));
        self::assertSame(['inconclusive'], array_column($second['gainedChecks'], 'before'));
        self::assertSame(['visita.2', 'visita.2'], array_column($third['lostChecks'], 'slot'));
        self::assertSame([], $third['gainedChecks']);
    }

    public function test_totais_iguais_na_mesma_repeticao_reprovada_podem_ocultar_a_perda_e_o_ganho_de_metas(): void
    {
        $before = self::RUN;
        $before['expected']['goals']['outra'] = 'privado';
        $before['ratings']['outra'] = ['verdict' => 'fail', 'note' => 'privado'];
        $before['result']['failures'] = ['goal.outra'];
        $after = $before;
        $after['ratings']['meta']['verdict'] = 'fail';
        $after['ratings']['outra']['verdict'] = 'pass';
        $after['result']['failures'] = ['goal.meta'];

        [$reference, $candidate] = self::compare(['a' => ['visita.1' => $before], 'b' => ['visita.1' => $after]]);
        self::assertSame($reference['totals'], $candidate['totals']);
        self::assertSame([], $reference['lostChecks']);
        self::assertSame([], $reference['gainedChecks']);
        self::assertSame([], $candidate['lostPasses']);
        self::assertSame([[
            'slot' => 'visita.1', 'criterion' => 'meta', 'kind' => 'goals', 'before' => 'pass', 'after' => 'fail',
        ]], $candidate['lostChecks']);
        self::assertSame([[
            'slot' => 'visita.1', 'criterion' => 'outra', 'kind' => 'goals', 'before' => 'fail', 'after' => 'pass',
        ]], $candidate['gainedChecks']);
    }

    #[TestWith(['objectives'])]
    #[TestWith(['cases'])]
    public function test_mesma_revisao_nao_basta_para_comparar_manifestos_diferentes(string $field): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('suítes ou objetivos diferentes');
        $runs = ['visita.1' => self::RUN];
        self::compare(['a' => $runs, 'b' => $runs], ['b' => ['revision' => 4, $field => ['outro']]]);
    }

    #[TestWith(['model', 'outro'])]
    #[TestWith(['effort', null])]
    public function test_todas_as_repeticoes_devem_usar_o_mesmo_modelo_e_esforco(string $field, ?string $value): void
    {
        $changed = self::RUN;
        $changed['preferences'][$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('modelos ou esforços diferentes');
        self::compare([
            'a' => ['visita.1' => self::RUN, 'visita.2' => self::RUN],
            'b' => ['visita.1' => self::RUN, 'visita.2' => $changed],
        ]);
    }

    public function test_recusa_resultado_alterado_entre_o_relatorio_e_a_leitura_da_repeticao(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('resultado mudou');
        TrainingReport::compare(
            ['a'],
            static fn ($id, $slot) => $slot === null
                ? ['results' => ['visita.1' => ['failures' => [], 'pending' => ['execution']]]]
                : self::RUN,
            static fn () => ['revision' => 4],
        );
    }

    public function test_exige_ao_menos_uma_tentativa(): void
    {
        $this->expectException(InvalidArgumentException::class);
        self::compare([]);
    }
}
