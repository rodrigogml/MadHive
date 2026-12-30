<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use LogicException;
use UnexpectedValueException;

require_once __DIR__.'/FloraLesson.php';

/** Apenas Abel diagnostica e propõe uma edição. A revisão nunca recebe falas ou critérios privados. */
final readonly class FloraRevision
{
    public function __construct(private FloraLesson $lab) {}

    public function diagnose(string $lessonId, string $key): string
    {
        $lesson = $this->lab->lessons->read($lessonId);
        $report = $this->lab->report($lessonId);
        if ($report['waiting'] || $report['blocked'] || $report['status'] !== 'failed') {
            throw new LogicException('A revisão exige uma tentativa reprovada com avaliações completas.');
        }
        $reasons = [];
        foreach ($lesson['judgments'] as $slot => $judgment) {
            $review = $this->lab->judgments->read($judgment)['reviews'][$key] ?? null;
            if (! $review || ($review['rating']['verdict'] ?? null) !== 'fail') {
                continue;
            }
            $output = TutorCalls::check('assess-run', $review['input'], $review['run']['response']);
            if ($output['cause'] === 'performance') {
                $reasons[$slot] = $output['reason'];
            }
        }
        if (! $reasons) {
            throw new LogicException('Nenhuma reprovação de condução demonstrada para essa expectativa.');
        }
        $input = [
            'criterion' => 'Determine se esses pareceres comprovam uma falha de atuação da entrevistadora. '
                .'Julgue a atuação original. Em reason resuma somente o diagnóstico operacional generalizável. '
                .'Preserve as condições em que o comportamento anterior é adequado. '
                .'Omita assunto, domínio, nomes, exemplos, valores, gabaritos e respostas dos casos.',
            'context' => 'Justificativas de avaliações anteriores. Diferencie falha de execução de restrição nos dados disponíveis.',
            'delivery' => implode("\n\n", $reasons),
        ];
        $tutor = $lesson['tutor'];
        $t = $this->lab->calls->call($tutor, $lesson['preferences'], 'assess-run', $input);

        return $this->lab->diagnoses->create(compact('input', 't', 'tutor', 'lessonId', 'key') + [
            'source' => array_keys($reasons), 'probe' => $lesson['probe'], 'step' => 0, 'next' => 'revision',
        ]);
    }

    public function revise(string $diagnosis): string
    {
        $record = $this->lab->diagnoses->read($diagnosis);
        if (isset($record['candidateId'])) {
            return $record['candidateId'];
        }
        if (($record['next'] ?? null) !== 'revision') {
            throw new LogicException('O diagnóstico não habilita uma edição.');
        }
        $saved = $this->lab->diagnoses->update($diagnosis, $record['step'], function ($entry) use ($diagnosis) {
            $result = TutorCalls::check('assess-run', $entry['input'], $entry['t']['response']);
            if ($result['verdict'] !== 'fail' || $result['cause'] !== 'performance') {
                throw new LogicException('A falha não foi atribuída à entrevistadora.');
            }
            $reference = $this->lab->probes->read($entry['probe']);
            $trial = $this->lab->calls->candidate($entry['tutor'], $reference['student'], $reference['preferences'], $result['reason']);
            $entry['candidateId'] = $this->lab->candidates->create($trial + [
                'diagnosis' => $diagnosis, 'probe' => $entry['probe'], 'tutor' => $entry['tutor'],
                'step' => 0, 'next' => 'probe',
            ]);
            $entry['step']++;
            $entry['next'] = 'ended';

            return $entry;
        });

        return $saved['candidateId'];
    }

    /** A edição tem uma única reprodução reservada. Em retomadas só se avança o passo pendente. */
    public function prepare(string $id): string
    {
        $entry = $this->lab->candidates->read($id);
        if (isset($entry['lesson'])) {
            return $entry['lesson'];
        }
        $probe = new FloraProbe($this->lab->probes, $this->lab->calls);
        if ($entry['next'] === 'probe') {
            $entry = $this->lab->candidates->update($id, $entry['step'], function ($entry) use ($probe) {
                $entry['trial'] = $probe->replay($entry['probe'], $entry['candidate']);
                $entry['next'] = 'suite';
                $entry['step']++;

                return $entry;
            });
        }
        $result = $probe->show($entry['trial']);
        while ($result['next'] !== 'ended') {
            $result = $probe->advance($entry['trial']);
        }
        if ($result['blocked']) {
            throw new UnexpectedValueException($result['blocked']);
        }
        $state = $this->lab->candidates->update($id, $entry['step'], function ($entry) {
            $origin = $this->lab->diagnoses->read($entry['diagnosis']);
            $lesson = $this->lab->lessons->read($origin['lessonId']);
            $this->lab->training($lesson)->report($lesson['attempt']);
            $entry['lesson'] = $this->lab->reserve($entry['trial'], $lesson['melvin'], $entry['probe']);
            $entry['step']++;
            $entry['next'] = 'ended';

            return $entry;
        });

        return $state['lesson'];
    }
}
