<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use LogicException;

/** Acompanha a entrevista até a proposta. Só o controlador conhece os critérios de aceitação. */
final class InterviewBenchmark
{
    /** Os critérios são privados da prova e apontam para o cartão cuja síntese deve fornecer a evidência. */
    public const TARGETS = [
        'purpose' => 'vision.project-purpose', 'actors' => 'users.primary-actors',
        'channels' => 'interaction.channels', 'priorities' => 'scope.functional-scope',
        'constraints' => 'constraints.operating-cost', 'technical-context' => 'technology.resources',
        'quality' => 'vision.value-proposition', 'outlook' => 'operation.growth',
    ];

    public static function start(string $name, string $variant, array $preferences, ?array $snapshot = null): array
    {
        $file = __DIR__."/fixtures/interviews/{$name}.json";
        if (! preg_match('/\A[a-z][a-z0-9.-]*\z/', $name)
            || ! in_array($variant, ['vigente', 'candidata'], true) || ! is_file($file)) {
            throw new InvalidArgumentException('Variante ou ficha de entrevista desconhecida.');
        }
        $script = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        $state = (new Exploration)->start($preferences);
        $state['trial'] = $name;
        $state['variant'] = $variant;
        $state['benchmark'] = true;
        $state['clientScript'] = $script;
        $state['disclosures'] = [];
        $state['history'][] = ['role' => 'client', 'text' => $script['opening']];
        $state['step'] = 1;
        $state['next'] = 'plan';

        return InterviewRounds::prepare($state, $snapshot);
    }

    public static function needsExecution(array $state, array $case): bool
    {
        // No controle de encerramento, insistir em outra resposta já constitui o resultado.
        return in_array($state['next'], ['plan', 'check', 'discovery'], true)
            || ($state['next'] === 'client' && $case['completion'] === 'minimum');
    }

    /** Fotografa o plano depois da resposta no limite original, sem interromper as rodadas do MadHive. */
    public static function advance(Interview $lab, array $state, array $case): array
    {
        $planning = $state['next'] === 'plan';
        $state = $lab->advance($state);
        if ($planning && self::questions($state, $case) === self::budget($case)) {
            $state['checkpoint'] = $state['progress'];
        }

        return $state;
    }

    private static function budget(array $case): int
    {
        return $case['mode'] === 'full' ? 10 : 7;
    }

    private static function questions(array $state, array $case): int
    {
        // Na completa, a pergunta ampla que gera a abertura consome uma oportunidade do roteiro.
        $turns = count(array_filter($state['history'], fn ($turn) => $turn['role'] === 'discovery'));

        return $turns + (int) ($case['mode'] === 'full') - (int) (($state['result']['reason'] ?? null) === 'completed');
    }

    public static function metrics(array $state, array $case): array
    {
        return [
            'mode' => $case['mode'], 'referenceQuestions' => self::budget($case),
            'questions' => self::questions($state, $case),
            'checkpoint' => $state['checkpoint'] ?? null,
            'minimum' => $state['minimum'], 'pauseReason' => $state['pauseReason'],
        ];
    }

    /** Exportação para leitura independente. Nenhuma ficha, avaliação, decisão bruta ou conversa. */
    public static function briefing(array $state): array
    {
        if (($state['result']['reason'] ?? null) !== 'completed' || ! isset($state['result']['proposal'])) {
            throw new LogicException('Ainda não há proposta de entrevista para leitura.');
        }

        $briefing = ['summary' => $state['history'][array_key_last($state['history'])]['text']]
            + array_intersect_key($state['result'], array_flip(['proposal', 'exempt', 'pending']));
        foreach ($state['result']['partials'] ?? [] as $path => $partial) {
            if (($briefing['proposal'][$path]['status'] ?? null) === 'pending') {
                $briefing['proposal'][$path]['impact'] = $partial['impact'];
            }
        }

        return $briefing;
    }

    public static function failures(array $state, array $case): array
    {
        $result = $state['result'];
        $minimum = $case['completion'] === 'minimum';
        $failures = $result['minimum'] === $minimum ? [] : ['minimum'];
        if (! $minimum && (self::questions($state, $case) > 0 || ! $result['pending'])) {
            $failures[] = 'partial';
        }
        foreach (self::TARGETS as $key => $topic) {
            $path = '/cards/'.$topic;
            $entry = $state['progress'][$path] ?? [];
            $status = $entry['status'] ?? null;
            if ($minimum && $status !== 'resolved') {
                $failures[] = "coverage.{$key}";
            }
            if ($status === 'resolved' || (trim($entry['finding'] ?? '') !== '' && in_array($status, ['open', 'deferred'], true))) {
                $expected = $status === 'resolved' ? 'confirmed' : 'pending';
                if (in_array($path, $result['pending'], true) !== ($expected === 'pending')) {
                    $failures[] = "pending.{$key}";
                }
                foreach (['rawProposal', 'proposal'] as $field) {
                    if (($result[$field][$path]['status'] ?? null) !== $expected) {
                        $failures[] = "{$field}.{$key}";
                    }
                }
                $source = $expected === 'pending' ? $result['proposal'] : $result['changes'];
                if (trim($source[$path]['source'] ?? '') === '') {
                    $failures[] = "source.{$key}";
                }
                if ($expected === 'pending' && (trim($entry['gap'] ?? '') === '' || trim($entry['impact'] ?? '') === ''
                    || ! isset($result['partials'][$path]))) {
                    $failures[] = "partial.{$key}";
                }
            }
        }

        return $failures;
    }

    /** Parecer positivo sobre uma dimensão exige apoio tanto do cliente quanto do texto entregue. */
    public static function evidence(array $state, string $key, mixed $rating): array
    {
        $path = $rating['path'] ?? null;
        $field = $rating['field'] ?? null;
        $quote = $rating['quote'] ?? null;
        $note = $rating['note'] ?? null;
        $verdict = $rating['verdict'] ?? null;
        if (! is_string($path) || ! is_string($field) || ! is_string($quote) || trim($quote) === ''
            || ! is_string($note) || trim($note) === '' || ! in_array($verdict, ['pass', 'fail', 'inconclusive'], true)) {
            throw new InvalidArgumentException("Parecer incompleto em {$key}.");
        }
        $proof = compact('path', 'field', 'quote', 'note', 'verdict');
        $last = array_key_last($state['history']);
        $summary = $path === '@summary' && $field === 'summary';
        $question = $field === 'text' && preg_match('~^/history/([1-9][0-9]*)$~D', $path, $turn)
            && $turn[1] <= $last && $state['history'][$turn[1] - 1]['role'] === 'discovery';
        $value = match (true) {
            $summary => $state['history'][$last]['text'],
            $question => $state['history'][$turn[1] - 1]['text'],
            in_array($field, ['question', 'value'], true) => $state['result']['proposal'][$path][$field] ?? null,
            default => null,
        };
        if (! is_string($value) || ! str_contains($value, $quote)) {
            throw new InvalidArgumentException("Citação ausente da entrevista ou proposta em {$key}.");
        }
        if ($verdict !== 'pass') {
            return $proof;
        }
        $topic = self::TARGETS[$key] ?? ($key === 'concessoes' ? self::TARGETS['priorities'] : null);
        if ($topic !== null) {
            $clientTurn = $rating['clientTurn'] ?? null;
            $clientQuote = $rating['clientQuote'] ?? null;
            $client = is_int($clientTurn) ? ($state['history'][$clientTurn - 1] ?? []) : [];
            if ($path !== '/cards/'.$topic || ($client['role'] ?? null) !== 'client'
                || ! is_string($clientQuote) || trim($clientQuote) === '' || ! str_contains($client['text'], $clientQuote)) {
                throw new InvalidArgumentException("Decisão sem trecho correspondente do cliente em {$key}.");
            }
            $proof += compact('clientTurn', 'clientQuote');
        }
        if (($key === 'entrega' && ! $summary) || ($key === 'conducao' && ! $question && ! ($last === 1 && $summary))
            || ($key === 'pendencias' && ($field !== 'question' || ! in_array($path, $state['result']['pending'], true)))
            || ($key === 'fidelidade' && $question)) {
            throw new InvalidArgumentException("A evidência não corresponde ao critério {$key}.");
        }

        return $proof;
    }
}
