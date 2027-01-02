<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use LogicException;

require_once __DIR__.'/BehaviorSuite.php';
require_once __DIR__.'/RunStore.php';
require_once __DIR__.'/InterviewBenchmark.php';

/** A tentativa fixa todas as repetições antes da primeira chamada. Só o operador lê os critérios. */
final readonly class TrainingAttempt
{
    public function __construct(
        private RunStore $store,
        private BehaviorSuite $suite,
        private string $revision,
    ) {}

    public function start(array $preferences, string $variant = 'candidata'): string
    {
        if (! $this->suite->manifest['objectives']) {
            throw new LogicException('Defina o objetivo e seus testes antes de iniciar o treinamento.');
        }

        return $this->reserve($preferences, $variant);
    }

    /** Permite executar as garantias acumuladas entre dois treinamentos, sem fabricar um novo objetivo. */
    public function regression(array $preferences, string $variant): string
    {
        if ($this->suite->manifest['objectives']) {
            throw new LogicException('Há metas em avaliação. Inicie uma tentativa completa.');
        }

        return $this->reserve($preferences, $variant);
    }

    private function reserve(array $preferences, string $variant): string
    {
        $runs = [];
        $snapshot = BriefingCards::snapshot();
        foreach ($this->suite->slots() as $slot => $case) {
            $state = ($this->suite->manifest['cases'][$case]['check'] ?? null) === 'interview'
                ? InterviewBenchmark::start($case, $variant, $preferences, $snapshot)
                : ReplanningTrial::start($case, $variant, $preferences, $snapshot);
            $path = $this->suite->manifest['cases'][$case]['path'] ?? null;
            if ($path !== null && ! isset($state['cards'][$path])) {
                throw new InvalidArgumentException("O cartão do caso {$case} não está disponível.");
            }
            $runs[$slot] = $this->store->create($state);
        }

        return $this->store->create([
            'step' => 0, 'next' => 'training', 'revision' => $this->revision,
            'suite' => $this->suite->manifest, 'runs' => $runs, 'variant' => $variant,
        ]);
    }

    /** Consulta a evidência original mesmo após trocar o objetivo. Nunca reabre a tentativa. */
    public static function history(RunStore $store, string $id, ?string $slot = null): array
    {
        $record = $store->read($id);
        if (($record['next'] ?? null) !== 'training') {
            throw new InvalidArgumentException('O identificador não corresponde a uma tentativa de treinamento.');
        }
        $suite = new BehaviorSuite($record['suite']);
        $original = new self($store, $suite, $record['revision']);
        if ($slot === null) {
            return $original->report($id);
        }
        [, $state] = $original->sample($record, $slot);

        return [
            'id' => $id, 'revision' => $record['revision'], 'suite' => $record['suite']['revision'],
            'expected' => $record['suite']['cases'][$suite->slots()[$slot]],
            'catalog' => $state['revision'], 'variant' => $state['variant'],
            'preferences' => array_intersect_key($state['preferences'], array_flip(['model', 'effort'])),
        ] + $original->inspect($id, $slot);
    }

    public function execute(string $id, string $slot, Interview $lab): array
    {
        [$runId, $state] = $this->sample($this->load($id), $slot);
        if (! $this->needsExecution($state)) {
            throw new LogicException('A repetição já tem um resultado. Uma nova tentativa exige repetir a suíte.');
        }
        $case = $this->suite->manifest['cases'][$state['trial']];
        $this->store->update($runId, $state['step'], $this->checksInterview($state)
            ? static fn ($run) => InterviewBenchmark::advance($lab, $run, $case)
            : $lab->advance(...));

        return $this->inspect($id, $slot);
    }

    /** O parecer semântico precisa de evidência do resultado desta execução, inclusive para uma reprovação. */
    public function review(string $id, string $slot, array $ratings): array
    {
        [$runId, $state] = $this->sample($this->load($id), $slot);
        if ($this->needsExecution($state) || isset($state['ratings'])) {
            throw new LogicException('O parecer exige um resultado ainda não avaliado.');
        }
        $criteria = $this->suite->criteria($slot);
        if (array_diff_key($ratings, $criteria) || array_diff_key($criteria, $ratings)) {
            throw new InvalidArgumentException('Avalie cada expectativa da repetição uma única vez.');
        }
        $question = $this->checksQuestion($state);
        if ($question && ! self::hasQuestion($state)) {
            throw new LogicException('A entrevista não produziu uma pergunta avaliável.');
        }
        $decisions = $question
            ? [$state['agenda']['target'] => ['question' => $state['history'][array_key_last($state['history'])]['text']]]
            : $state['progress'];
        $fields = $question ? ['question'] : ['finding', 'gap', 'impact'];
        $synthesis = $this->checksSynthesis($state);
        if (($synthesis || $this->checksInterview($state)) && ! self::hasSynthesis($state)) {
            throw new LogicException('A entrevista não produziu uma síntese avaliável.');
        }
        if ($synthesis) {
            $target = $this->suite->manifest['cases'][$state['trial']]['path'];
            $decisions = [$target => [
                'summary' => $state['history'][array_key_last($state['history'])]['text'],
            ] + ($state['result']['proposal'][$target] ?? [])];
        }
        $evidence = [];
        foreach ($ratings as $key => $rating) {
            if ($this->checksInterview($state)) {
                $evidence[$key] = InterviewBenchmark::evidence($state, $key, $rating);

                continue;
            }
            $path = $rating['path'] ?? null;
            $field = $rating['field'] ?? null;
            $quote = $rating['quote'] ?? null;
            $note = $rating['note'] ?? null;
            $verdict = $rating['verdict'] ?? null;
            if ($synthesis) {
                $fields = $key === 'relato' ? ['summary'] : ['question', 'value'];
            }
            if (! is_string($path) || ! in_array($field, $fields, true)
                || ! is_string($quote) || trim($quote) === '' || ! str_contains($decisions[$path][$field] ?? '', $quote)
                || ! is_string($note) || trim($note) === '' || ! in_array($verdict, ['pass', 'fail', 'inconclusive'], true)) {
                throw new InvalidArgumentException("Parecer sem decisão, justificativa ou trecho literal válido em {$key}.");
            }
            $evidence[$key] = compact('path', 'field', 'quote', 'note', 'verdict');
        }
        $this->store->update($runId, $state['step'], static function (array $run) use ($evidence): array {
            $run['ratings'] = $evidence;
            $run['next'] = 'ended';
            $run['step']++;

            return $run;
        });

        return $this->inspect($id, $slot);
    }

    public function inspect(string $id, string $slot): array
    {
        [, $state] = $this->sample($this->load($id), $slot);

        return [
            'slot' => $slot, 'next' => $state['next'], 'criteria' => $this->suite->criteria($slot),
            'result' => $this->result($slot, $state),
            ...($this->checksSynthesis($state) || $this->checksInterview($state) ? ['synthesis' => $state['result'] ?? null] : []),
            ...($this->checksInterview($state) ? ['interview' => InterviewBenchmark::metrics($state, $this->suite->manifest['cases'][$state['trial']])] : []),
            ...array_intersect_key($state, array_flip(['history', 'progress', 'remaining', 'agenda', 'ratings'])),
        ];
    }

    public function briefing(string $id, string $slot): array
    {
        [, $state] = $this->sample($this->load($id), $slot);
        if (! $this->checksInterview($state) || ! self::hasSynthesis($state)) {
            throw new LogicException('A leitura isolada exige uma entrevista com síntese.');
        }

        return InterviewBenchmark::briefing($state);
    }

    public function report(string $id): array
    {
        $attempt = $this->load($id);
        $status = 'passed';
        $results = [];
        foreach ($this->suite->slots() as $slot => $name) {
            [, $state] = $this->sample($attempt, $slot);
            $result = $this->result($slot, $state);
            $results[$slot] = $result;
            if ($result['failures']) {
                $status = 'failed';
            } elseif ($result['pending'] && $status !== 'failed') {
                $status = 'incomplete';
            }
        }

        return ['id' => $id, 'revision' => $this->revision, 'suite' => $this->suite->manifest['revision'],
            'variant' => $attempt['variant'] ?? 'candidata',
            'objectives' => $this->suite->manifest['objectives'], 'status' => $status, 'results' => $results];
    }

    /** Produz uma proposta para revisão. Publicar instruções e incorporar a suíte são decisões separadas. */
    public function proposal(string $id): array
    {
        $report = $this->report($id);
        if ($report['variant'] !== 'candidata') {
            throw new LogicException('A versão vigente serve apenas de referência.');
        }
        if (! $report['objectives']) {
            throw new LogicException('O ensaio de regressão não contém metas para incorporar.');
        }
        if ($report['status'] !== 'passed') {
            throw new LogicException('Há regressão, objetivo não atingido ou avaliação pendente.');
        }
        $next = $this->suite->promote();
        (new BehaviorSuite($next))->assertPreserves($this->suite->manifest);

        return $next;
    }

    private function load(string $id): array
    {
        $attempt = $this->store->read($id);
        if ($attempt['next'] !== 'training' || $attempt['revision'] !== $this->revision
            || $attempt['suite'] !== $this->suite->manifest) {
            throw new LogicException('A tentativa exige as mesmas instruções, entradas e critérios de origem.');
        }

        return $attempt;
    }

    private function sample(array $attempt, string $slot): array
    {
        $this->suite->criteria($slot);
        $runId = $attempt['runs'][$slot];

        return [$runId, $this->store->read($runId)];
    }

    private function checksQuestion(array $state): bool
    {
        return ($this->suite->manifest['cases'][$state['trial']]['check'] ?? null) === 'next-question';
    }

    private function checksSynthesis(array $state): bool
    {
        return ($this->suite->manifest['cases'][$state['trial']]['check'] ?? null) === 'synthesis';
    }

    private function checksInterview(array $state): bool
    {
        return ($this->suite->manifest['cases'][$state['trial']]['check'] ?? null) === 'interview';
    }

    private function needsExecution(array $state): bool
    {
        if ($this->checksInterview($state)) {
            return InterviewBenchmark::needsExecution($state, $this->suite->manifest['cases'][$state['trial']]);
        }

        return $state['next'] === 'plan'
            || (($this->checksQuestion($state) || $this->checksSynthesis($state)) && in_array($state['next'], ['check', 'discovery'], true));
    }

    private static function hasQuestion(array $state): bool
    {
        $last = $state['history'][array_key_last($state['history'])];

        return in_array($state['next'], ['client', 'ended'], true)
            && $state['agenda']['mode'] === 'ask' && $last['role'] === 'discovery'
            && trim($last['text']) !== '';
    }

    private static function hasSynthesis(array $state): bool
    {
        $last = $state['history'][array_key_last($state['history'])];

        return in_array($state['next'], ['assessment', 'ended'], true)
            && ($state['result']['reason'] ?? null) === 'completed'
            && $state['agenda']['mode'] === 'summarize' && $last['role'] === 'discovery'
            && trim($last['text']) !== '';
    }

    /** Uma correção na composição nunca conta como acerto da especialista. */
    private static function contradictions(array $result): array
    {
        $failures = [];
        foreach (['rawProposal', 'proposal'] as $key) {
            foreach ($result[$key] ?? [] as $path => $decision) {
                $confirmed = isset($result['changes'][$path]);
                if (($decision['status'] === 'confirmed') !== $confirmed || isset($result['exempt'][$path])) {
                    $failures[] = "{$key}.{$path}";
                }
            }
        }

        return $failures;
    }

    private static function synthesisFailures(array $case, array $result): array
    {
        $failures = [];
        $path = $case['path'];
        $pending = $case['status'] !== 'resolved';
        $expected = $pending ? 'pending' : 'confirmed';
        if (in_array($path, $result['pending'], true) !== $pending) {
            $failures[] = 'pending';
        }
        foreach (['rawProposal', 'proposal'] as $key) {
            if (($result[$key][$path]['status'] ?? null) !== $expected) {
                $failures[] = $key;
            }
        }
        if ($pending) {
            $partial = $result['partials'][$path] ?? [];
            if (($partial['status'] ?? null) !== $case['status'] || trim($partial['finding'] ?? '') === ''
                || trim($partial['gap'] ?? '') === '' || trim($partial['impact'] ?? '') === ''
                || trim($result['proposal'][$path]['source'] ?? '') === '') {
                $failures[] = 'partial';
            }
        }

        return $failures;
    }

    private function result(string $slot, array $state): array
    {
        if ($this->needsExecution($state)) {
            return ['failures' => [], 'pending' => ['execution']];
        }
        $case = $this->suite->manifest['cases'][$state['trial']];
        $failures = $pending = [];
        if ($this->checksQuestion($state)) {
            if (! self::hasQuestion($state)) {
                return ['failures' => ['question'], 'pending' => []];
            }
        } elseif ($this->checksInterview($state)) {
            if (! self::hasSynthesis($state)) {
                return ['failures' => ['interview'], 'pending' => []];
            }
            $failures = array_merge(InterviewBenchmark::failures($state, $case), self::contradictions($state['result']));
        } else {
            $path = $case['path'];
            if (($state['progress'][$path]['status'] ?? null) !== $case['status']) {
                $failures[] = 'status';
            }
            if ($this->checksSynthesis($state)) {
                if (! self::hasSynthesis($state)) {
                    return ['failures' => ['synthesis'], 'pending' => []];
                }
                $failures = array_merge($failures, self::synthesisFailures($case, $state['result']), self::contradictions($state['result']));
            } elseif (in_array($path, $state['remaining'], true) !== ($case['status'] === 'open')) {
                $failures[] = 'queue';
            }
        }
        foreach ($this->suite->criteria($slot) as $key => $description) {
            $verdict = $state['ratings'][$key]['verdict'] ?? null;
            $kind = isset($case['protected'][$key]) ? 'protected' : 'goal';
            if ($verdict === 'fail') {
                $failures[] = "{$kind}.{$key}";
            } elseif ($verdict !== 'pass') {
                $pending[] = "{$kind}.{$key}";
            }
        }

        return compact('failures', 'pending');
    }
}
