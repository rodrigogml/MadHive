<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use LogicException;

/** Resume as decisões originais do laboratório sem publicar critérios, notas ou falas. */
final class TrainingReport
{
    private const VERDICTS = ['pass' => 0, 'fail' => 0, 'inconclusive' => 0, 'missing' => 0];

    private const COUNTS = [
        'runs' => ['passed' => 0, 'failed' => 0, 'pending' => 0],
        'protected' => self::VERDICTS, 'goals' => self::VERDICTS,
    ];

    /**
     * A primeira tentativa fixa a referência. Uma repetição antes aprovada pode ter falhado ou ainda estar pendente.
     * Ganhos e perdas de pareceres consideram cada critério que passou a ter ou deixou de ter aprovação.
     *
     * @param  callable(string, ?string): array  $history  Histórico da tentativa ou de uma repetição.
     * @param  callable(string): array  $readManifest  Manifesto original, incluindo os objetivos da tentativa.
     *
     * @throws InvalidArgumentException Se faltarem tentativas ou divergirem o manifesto, o modelo ou o esforço.
     * @throws LogicException Se um resultado mudar durante a leitura.
     */
    public static function compare(array $ids, callable $history, callable $readManifest): array
    {
        if (! $ids) {
            throw new InvalidArgumentException('Use php tools/knowledge-lab/reports/compare.php <id> [id ...].');
        }
        $reports = $referenceChecks = [];
        foreach ($ids as $id) {
            $attempt = $history($id, null);
            $manifest = $readManifest($id);
            $reference ??= $manifest;
            if ($manifest !== $reference) {
                throw new InvalidArgumentException('As tentativas têm suítes ou objetivos diferentes.');
            }

            $totals = self::COUNTS;
            $groups = $passed = $lostChecks = $gainedChecks = [];
            foreach ($attempt['results'] as $slot => $result) {
                $sample = $history($id, $slot);
                if ($result !== $sample['result']) {
                    throw new LogicException('O resultado mudou durante a consulta. Repita a leitura.');
                }
                $settings = array_intersect_key($sample['preferences'], array_flip(['model', 'effort']));
                ksort($settings);
                $preferences ??= $settings;
                if ($settings !== $preferences) {
                    throw new InvalidArgumentException('As execuções têm modelos ou esforços diferentes.');
                }

                $status = $result['failures'] ? 'failed' : ($result['pending'] ? 'pending' : 'passed');
                if ($status === 'passed') {
                    $passed[] = $slot;
                }
                $group = $sample['expected']['check'] ?? 'plan';
                if ($group === 'interview') {
                    $group = $slot;
                    $groups[$group] = self::COUNTS + ['questions' => $sample['interview']['questions']];
                }
                $groups[$group] ??= self::COUNTS;
                $totals['runs'][$status]++;
                $groups[$group]['runs'][$status]++;
                foreach (self::checks($sample) as [$kind, $criterion, $after]) {
                    $totals[$kind][$after]++;
                    $groups[$group][$kind][$after]++;
                    $before = $referenceChecks[$slot][$criterion] ??= $after;
                    if ($before === 'pass' && $after !== 'pass') {
                        $lostChecks[] = compact('slot', 'criterion', 'kind', 'before', 'after');
                    } elseif ($before !== 'pass' && $after === 'pass') {
                        $gainedChecks[] = compact('slot', 'criterion', 'kind', 'before', 'after');
                    }
                }
            }

            $baseline ??= $passed;
            $reports[] = array_intersect_key($attempt, array_flip(['id', 'revision', 'suite', 'variant', 'status']))
                + compact('preferences', 'totals', 'groups')
                + ['lostPasses' => array_values(array_diff($baseline, $passed))]
                + compact('lostChecks', 'gainedChecks');
        }

        return $reports;
    }

    private static function checks(array $sample): iterable
    {
        foreach (['protected', 'goals'] as $kind) {
            foreach ($sample['expected'][$kind] as $key => $description) {
                yield [$kind, $key, $sample['ratings'][$key]['verdict'] ?? 'missing'];
            }
        }
    }
}
