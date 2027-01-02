<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;

/** Reproduz uma única transição do plano, sem transmitir à Flora o gabarito ou o nome do caso. */
final class ReplanningTrial
{
    private const PAUSE_STEP = 6;

    public static function start(string $name, string $variant, array $preferences, ?array $snapshot = null): array
    {
        if (! in_array($variant, ['vigente', 'candidata'], true)) {
            throw new InvalidArgumentException('Escolha vigente ou candidata.');
        }
        $state = (new Exploration)->start($preferences);
        $state['trial'] = $name;
        $state['variant'] = $variant;
        $state['replanning'] = true;
        if (in_array($name, ['expedicao-a', 'expedicao-b', 'expedicao-c'], true)) {
            $case = self::fixture('expedicao');
            $answer = $case['answers'][strtoupper(substr($name, -1))];
            $state['history'] = $case['history'];
            $state['scenario'] = $case['scenario'];
            $state['progress'] = array_column($case['progress'], null, 'path');
        } else {
            $case = self::fixture('controls')[$name] ?? self::fixture('priority')[$name] ?? self::fixture('transfer')[$name]
                ?? self::fixture('controls', 'synthesis')[$name] ?? self::fixture('transfer', 'synthesis')[$name]
                ?? self::fixture('ambiguity', 'synthesis')[$name]
                ?? throw new InvalidArgumentException('Caso de replanejamento desconhecido.');
            $answer = $case['reply'];
            $state['history'] = [['role' => 'client', 'text' => $case['opening']], ['role' => 'discovery', 'text' => $case['question']]];
            $state['progress'][$case['focus']] = [
                'path' => $case['focus'], 'status' => 'open', 'finding' => $case['finding'],
                'quote' => $case['opening'], 'gap' => $case['gap'], 'impact' => $case['impact'],
                'promote' => false, 'turn' => 1,
            ];
        }
        $state['history'][] = ['role' => 'client', 'text' => $answer];
        $state = InterviewRounds::prepare($state, $snapshot);
        foreach ($state['progress'] as $path => $entry) {
            $state['sources'][$path][] = ['turn' => 1, 'quote' => $entry['quote']];
        }

        $path = $case['focus'];
        $state['agenda'] = ['mode' => 'ask', 'target' => $path];
        $state['questions'][] = [
            'round' => 1, 'dimension' => $state['cards'][$path]['dimension'], 'path' => $path, 'turn' => 2,
            ...($state['scenario']['probe'] ? ['probe' => $state['scenario']['probe']] : []),
        ];
        $state['step'] = self::PAUSE_STEP;
        $state['next'] = 'plan';

        return $state;
    }

    /** Aplica a regra de planejamento à transição isolada ou ao ensaio completo. */
    public static function instructions(array $state): array
    {
        if (($state['variant'] ?? null) !== 'candidata' || $state['next'] !== 'plan') {
            return [];
        }
        $first = ($state['replanning'] ?? false) && $state['step'] === self::PAUSE_STEP + 1;

        return $first || ($state['benchmark'] ?? false) ? [trim(file_get_contents(__DIR__.'/hypotheses/flora/replanejar.md'))] : [];
    }

    private static function fixture(string $name, string $directory = 'replanning'): array
    {
        return json_decode(file_get_contents(__DIR__."/fixtures/{$directory}/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
    }
}
