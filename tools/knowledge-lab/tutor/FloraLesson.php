<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Codex\Service\CodexSettings;
use BigHeads\Executor\ExecutionBackend;
use LogicException;

require_once __DIR__.'/IsolatedInterview.php';
require_once __DIR__.'/FloraProbe.php';
require_once __DIR__.'/../FloraTraining.php';

/** Vincula o exercício de Abel à suíte inteira, com uma execução independente por repetição. */
final readonly class FloraLesson
{
    public RunStore $lessons;

    public RunStore $runs;

    public RunStore $judgments;

    public RunStore $probes;

    public RunStore $candidates;

    public RunStore $diagnoses;

    public TutorCalls $calls;

    public function __construct(private CodexSettings $settings, string $root, private ?ExecutionBackend $backend = null)
    {
        $this->lessons = new RunStore($root.'/lessons');
        $this->runs = new RunStore($root.'/runs');
        $this->judgments = new RunStore($root.'/judgments');
        $this->probes = new RunStore($root.'/flora');
        $this->candidates = new RunStore($root.'/candidates');
        $this->diagnoses = new RunStore($root.'/diagnosis');
        $this->calls = new TutorCalls($settings, $root.'/catalogs', $backend);
    }

    public function start(string $probeId): string
    {
        return $this->reserve($probeId);
    }

    public function reserve(string $probeId, ?array $melvin = null, ?string $parent = null): string
    {
        $probe = $this->probes->read($probeId);
        if ($probe['next'] !== 'ended' || isset($probe['blocked']) || count($probe['results']) !== 3 || count($probe['cases']) !== 3) {
            throw new LogicException('Conclua primeiro as três provas do objetivo.');
        }
        $melvin ??= $this->calls->snapshot('mh-melvin-client-simulator');
        if (($probe['source'] ?? null) !== $parent || $melvin['specialist'] !== 'mh-melvin-client-simulator') {
            throw new LogicException('Participantes ou prova de origem incompatíveis.');
        }
        $participants = ['tutor' => $probe['tutor'], 'student' => $probe['student'], 'melvin' => $melvin];
        foreach ($participants as $snapshot) {
            $this->calls->restore($snapshot);
        }
        $lesson = $participants + [
            'step' => 0, 'next' => 'training', 'probe' => $probeId, 'parent' => $parent,
            'preferences' => $probe['preferences'], 'revision' => self::revision(),
        ];
        $attempt = $this->training($lesson);
        $lesson['attempt'] = $attempt->start($probe['preferences'], $parent === null ? 'vigente' : 'candidata');
        foreach (FloraTraining::suite()->slots() as $slot => $case) {
            $lesson['judgments'][$slot] = $this->judgments->create([
                'step' => 0, 'next' => 'assess', 'slot' => $slot, 'reviews' => [],
            ]);
        }

        return $this->lessons->create($lesson);
    }

    private static function revision(): string
    {
        return hash('sha256', FloraTraining::revision().hash_file('sha256', __DIR__.'/IsolatedInterview.php'));
    }

    public function training(array $lesson): TrainingAttempt
    {
        if ($lesson['revision'] !== self::revision()) {
            throw new LogicException('As definições ou a execução da entrevista mudaram desde a reserva.');
        }
        $fingerprint = [$lesson['revision'], $lesson['tutor'], $lesson['student'], $lesson['melvin'], $lesson['probe']];

        return new TrainingAttempt($this->runs, FloraTraining::suite(), hash('sha256', json_encode($fingerprint, JSON_THROW_ON_ERROR)));
    }

    public function execute(string $id, string $slot): array
    {
        $lesson = $this->lessons->read($id);
        $training = $this->training($lesson);
        $lab = (new IsolatedInterview($this->settings, $this->calls, $lesson['student'], $lesson['melvin'], $this->backend))->interview();
        $sample = $training->inspect($lesson['attempt'], $slot);
        while ($sample['result']['pending'] === ['execution']) {
            $sample = $training->execute($lesson['attempt'], $slot, $lab);
        }

        return $sample['result'];
    }

    public function sample(array $lesson, string $slot): array
    {
        $sample = $this->training($lesson)->inspect($lesson['attempt'], $slot);
        $attempt = $this->runs->read($lesson['attempt']);
        $state = $this->runs->read($attempt['runs'][$slot]);

        return $sample + [
            'expected' => $attempt['suite']['cases'][$state['trial']],
            'cards' => InterviewRounds::criteria(array_column($state['opening']['cards'], null, 'path') + $state['channelCards']),
            'coverageNotes' => $state['coverageNotes'] ?? [],
        ];
    }

    /** A conferência não depende de uma nova chamada ao modelo e preserva a diferença entre nota e execução. */
    public function report(string $id): array
    {
        $lesson = $this->lessons->read($id);
        $probe = $this->probes->read($lesson['probe']);
        $attempt = $this->runs->read($lesson['attempt']);
        $report = TrainingAttempt::history($this->runs, $lesson['attempt']);
        $probeResults = array_combine(array_column($probe['cases'], 'kind'), array_column($probe['results'], 'verdict'));
        $status = $report['status'];
        if (in_array('fail', $probeResults, true)) {
            $status = 'failed';
        } elseif ($status !== 'failed' && array_values($probeResults) !== ['pass', 'pass', 'pass']) {
            $status = 'incomplete';
        }
        $blocked = $failed = $notes = $waiting = $grades = $verdicts = [];
        $counts = ['protected' => ['total' => 0, 'passed' => 0], 'goals' => ['total' => 0, 'passed' => 0]];
        $done = $passed = $checked = 0;
        foreach ($report['results'] as $slot => $result) {
            $state = $this->runs->read($attempt['runs'][$slot]);
            $grading = $this->judgments->read($lesson['judgments'][$slot]);
            $checked += count($grading['reviews']);
            foreach ($grading['reviews'] as $key => $review) {
                $judgment = $review['outputs']['verdict'] ?? 'unavailable';
                $verdicts[$judgment] = ($verdicts[$judgment] ?? 0) + 1;
                if (isset($review['blocked'])) {
                    $blocked[$slot][$key] = $review['blocked'];
                }
            }
            if (isset($grading['reading']['blocked'])) {
                $blocked[$slot]['reading'] = $grading['reading']['blocked'];
            }
            $case = $attempt['suite']['cases'][$state['trial']];
            foreach (['protected', 'goals'] as $group) {
                $counts[$group]['total'] += count($case[$group]);
            }
            foreach ($state['ratings'] ?? [] as $key => $rating) {
                $verdict = $rating['verdict'];
                $grades[$verdict] = ($grades[$verdict] ?? 0) + 1;
                if ($verdict === 'pass') {
                    $counts[isset($case['protected'][$key]) ? 'protected' : 'goals']['passed']++;
                } elseif ($verdict === 'inconclusive') {
                    $blocked[$slot][$key] = 'Parecer inconclusivo.';
                }
            }
            if ($result['pending'] === ['execution']) {
                $waiting[$slot] = $state['next'];
            } else {
                $done++;
                if (! $result['pending'] && ! $result['failures']) {
                    $passed++;
                } elseif ($result['pending'] && ! isset($blocked[$slot])) {
                    $waiting[$slot] = 'assess';
                }
            }
            if ($result['failures']) {
                $failed[$slot] = $result['failures'];
            }
            foreach ($state['coverageNotes'] ?? [] as $turn => $note) {
                $notes[$slot][$turn] = array_intersect_key($note, array_flip(['decision', 'reason', 'impact']));
            }
        }

        return [
            'id' => $id, 'status' => $status, 'variant' => $report['variant'],
            'student' => $lesson['student']['revision'], 'probe' => $probeResults,
            'runs' => count($attempt['runs']), 'executed' => $done, 'passed' => $passed,
            'assessed' => $checked, 'verdicts' => $verdicts, 'ratings' => $grades, 'checks' => $counts,
            'waiting' => $waiting, 'failures' => $failed, 'blocked' => $blocked, 'observations' => $notes,
        ];
    }
}
