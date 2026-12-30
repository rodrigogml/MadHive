<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Briefing\Service\DiscoveryRepertoire;
use InvalidArgumentException;

/** Repete a abertura do mesmo cliente em uma entrevista independente. */
final class Replay
{
    /** Reproduz uma fala sintética sem revelar à Flora qual versão do cartão está em teste. */
    public static function continuity(string $name, string $variant, array $preferences, bool $restricted = false): array
    {
        $fixture = json_decode(file_get_contents(__DIR__.'/fixtures/continuity.json'), true, flags: JSON_THROW_ON_ERROR);
        $statement = $fixture['cases'][$name] ?? throw new InvalidArgumentException('Cenário de continuidade desconhecido.');
        $state = (new Exploration)->start($preferences, 10, iterative: true);
        $state['trial'] = $name;
        $state['variant'] = $variant;
        $state['history'][] = ['role' => 'client', 'text' => $statement];
        $state['step'] = 1;
        $state['next'] = 'evidence';
        if ($restricted) {
            if ($name !== 'retomada') {
                throw new InvalidArgumentException('Apenas o cenário retomada tem uma ficha de respostas restritas.');
            }
            $state['clientScript'] = $fixture['dispatchClient'] + ['opening' => $statement];
            $state['disclosures'] = [];
        }

        return match ($variant) {
            'vigente' => InterviewRounds::prepare($state, new DiscoveryRepertoire),
            'candidata' => (new CandidateCatalog)->evaluate('operation.constraints', $fixture['original'], $fixture['candidata'],
                static fn (string $root) => InterviewRounds::prepare($state, new DiscoveryRepertoire($root))),
            default => throw new InvalidArgumentException('Escolha vigente ou candidata.'),
        };
    }

    /**
     * A ficha acumulada pertence a Melvin. Flora recebe apenas a primeira fala e
     * refaz a leitura das evidências sem conhecer as respostas do ensaio anterior.
     */
    public static function from(array $previous, array $fresh): array
    {
        if (! in_array($previous['case'] ?? null, ['livre', 'progressivo', 'iterativo'], true)
            || ! in_array($previous['next'] ?? null, ['review', 'ended'], true)
            || ! in_array($previous['result']['reason'] ?? null, ['completed', 'limit', 'stopped'], true)
            || ! self::hasText($previous['assessment']['text'] ?? null)
            || ! is_array($previous['assessment']['findings'] ?? null)) {
            throw new InvalidArgumentException('A repetição exige uma entrevista de exploração encerrada e avaliada por Melvin.');
        }
        if (($fresh['case'] ?? null) !== 'iterativo' || ($fresh['step'] ?? null) !== 0 || ($fresh['next'] ?? null) !== 'client'
            || ($fresh['history'] ?? null) !== [] || ($fresh['memory'] ?? null) !== []
            || isset($fresh['continuation'])) {
            throw new InvalidArgumentException('A repetição exige um ensaio novo antes da primeira fala.');
        }

        $opening = $previous['history'][0] ?? null;
        $memory = $previous['memory'] ?? null;
        if (($opening['role'] ?? null) !== 'client' || ! self::hasText($opening['text'] ?? null)
            || ! self::hasText($previous['seed'] ?? null) || ! is_array($memory) || ! array_is_list($memory)
            || ! $memory || ! array_all($memory, self::hasText(...))) {
            throw new InvalidArgumentException('O ensaio anterior precisa de uma abertura do cliente, semente e ficha privada válidas.');
        }

        $fresh['seed'] = $previous['seed'];
        $fresh['memory'] = $memory;
        $fresh['history'] = [['role' => 'client', 'text' => $opening['text']]];
        $fresh['step'] = 1;
        $fresh['next'] = 'evidence';

        return $fresh;
    }

    private static function hasText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '';
    }
}
