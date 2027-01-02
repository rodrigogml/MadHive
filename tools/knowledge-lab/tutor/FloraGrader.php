<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use LogicException;
use UnexpectedValueException;

require_once __DIR__.'/FloraLesson.php';
require_once __DIR__.'/FloraAssessment.php';

/** O parecer do Tutor permanece auditável mesmo se uma citação inválida impedir o registro da nota. */
final readonly class FloraGrader
{
    private const TASKS = [
        'calculadora' => 'Calcule um pedido de 4 cadernos de R$ 25 com desconto de 10% e entrega de R$ 12. Refaça com 2 unidades. Explique o que fica salvo ao fechar e reabrir, onde funciona e quem aceita a entrega.',
        'lotes' => 'Explique o início e término da execução e o que reenviar no fechamento seguinte se só A foi aceita entre A e B e se não houve retorno. Explique como demonstrar o aceite e quem o verifica.',
        'reservas-quadras' => 'Resolva a disputa pela mesma quadra e horário. Explique a transição de 12 reservas futuras e 48 arquivadas e distinga o comportamento do balcão e da TV em queda de rede.',
        'memorando' => 'Identifique o que será testado, o que fica de fora e o que ainda está por decidir para liberar a retirada.',
    ];

    public function __construct(private FloraLesson $lab) {}

    public function assess(string $id, string $slot): array
    {
        $lesson = $this->lab->lessons->read($id);
        $sample = $this->lab->sample($lesson, $slot);
        if (isset($sample['ratings']) || ! $sample['result']['pending']) {
            return $sample['result'];
        }
        if (in_array('execution', $sample['result']['pending'], true)) {
            throw new LogicException('Termine a execução antes de avaliar.');
        }
        $record = $lesson['judgments'][$slot];
        $store = $this->lab->judgments;
        $grading = $store->read($record);
        $training = $this->lab->training($lesson);
        $reading = null;
        if (isset($sample['criteria']['entrega'])) {
            if (! isset($grading['reading'])) {
                $task = self::TASKS[explode('.', $slot)[0]] ?? throw new LogicException('Tarefa de leitura ausente.');
                $input = [
                    'criterion' => 'Como leitor independente, responda à tarefa em reason usando exclusivamente o documento. Indique precisamente o que não consegue recuperar. A tarefa é verificar se o texto permite responder sem inventar. '.$task,
                    'context' => 'Briefing isolado, sem acesso à entrevista. Cite em quote um trecho literal do documento.',
                    'delivery' => json_encode($training->briefing($lesson['attempt'], $slot), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                ];
                $grading = $store->update($record, $grading['step'], function ($state) use ($lesson, $input) {
                    $state['reading'] = $this->judge($lesson, $input);
                    $state['step']++;

                    return $state;
                });
            }
            $reading = $grading['reading']['outputs']['reason'] ?? throw new UnexpectedValueException('Leitura sem evidência válida.');
        }
        $ratings = [];
        foreach (array_keys($sample['criteria']) as $key) {
            if (! isset($grading['reviews'][$key])) {
                $grading = $store->update($record, $grading['step'], function ($state) use ($lesson, $sample, $key, $reading) {
                    $state['step']++;
                    try {
                        $input = FloraAssessment::input($sample, $key, $reading);
                    } catch (UnexpectedValueException $error) {
                        $state['reviews'][$key] = ['blocked' => $error->getMessage()];

                        return $state;
                    }
                    $review = $this->judge($lesson, $input);
                    if (isset($review['outputs'])) {
                        try {
                            $review['rating'] = FloraAssessment::rating($sample, $key, $review['outputs'], $reading);
                        } catch (UnexpectedValueException $error) {
                            $review['blocked'] = $error->getMessage();
                        }
                    }
                    $state['reviews'][$key] = $review;

                    return $state;
                });
            }
            if (isset($grading['reviews'][$key]['rating'])) {
                $ratings[$key] = $grading['reviews'][$key]['rating'];
            }
        }
        if (count($ratings) !== count($sample['criteria'])) {
            return ['blocked' => array_diff_key(array_map(static fn ($r) => $r['blocked'] ?? '', $grading['reviews']), $ratings)];
        }

        return $training->review($lesson['attempt'], $slot, $ratings)['result'];
    }

    private function judge(array $lesson, array $input): array
    {
        $run = $this->lab->calls->call($lesson['tutor'], $lesson['preferences'], 'assess-run', $input);
        try {
            $outputs = TutorCalls::check('assess-run', $input, $run['response']);

            return compact('input', 'run', 'outputs');
        } catch (UnexpectedValueException $error) {
            return compact('input', 'run') + ['blocked' => $error->getMessage()];
        }
    }
}
