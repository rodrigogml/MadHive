<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\ExecutionRequest;
use UnexpectedValueException;

require_once __DIR__.'/Diversity.php';
require_once __DIR__.'/InterviewRounds.php';

/** Entrevista de abertura em memória. O simulador conserva sua própria ficha e o Discovery recebe só a fala. */
final class Exploration
{
    private const CLIENT = 'mh-melvin-client-simulator';

    public function start(array $preferences, ?string $seed = null): array
    {
        return InterviewRounds::initial() + [
            'case' => 'iterativo', 'seed' => $seed ?? bin2hex(random_bytes(8)),
            'preferences' => $preferences, 'step' => 0, 'next' => 'client',
            'history' => [], 'memory' => [], 'continuation' => null, 'cards' => [],
            'result' => null, 'assessment' => null, 'review' => null,
        ];
    }

    public function advance(array $state, SpecialistExecutor $executor, ?string $trainingWorkspace = null): array
    {
        $state['step']++;
        if ($state['next'] === 'client') {
            $state['minimum'] = false;
            if (isset($state['clientScript'])) {
                $state = Interview::client($executor, $state['clientScript'], $state, $trainingWorkspace);
                $state['next'] = 'plan';

                return $state;
            }
            $hints = [];
            if (! $state['history'] && ! $state['memory']) {
                $hints[] = 'Responda à abertura de Flora com suas palavras. O que gostaria de conseguir fazer com o sistema? Se preferir, descreva uma situação que gostaria de resolver.';
                foreach (Diversity::suggestions($state['seed']) as $axis => $option) {
                    $hints[] = "Sugestão de abertura · {$axis} — {$option}.";
                }
            }
            $reply = $executor->run(new ExecutionRequest(
                workId: 'explore-client', specialistId: self::CLIENT, workingDirectory: config('madhive.workspace'),
                inputs: ['seed' => $state['seed'], 'memory' => $state['memory'], 'history' => $state['history']],
                developerInstructions: $hints,
                allowedBlockTypes: ['text'],
            ));
            if ($reply->outcome !== 'improvised' || (! $state['history'] && ! $reply->outputs->notes)) {
                throw new UnexpectedValueException('O simulador precisa produzir uma fala e estabelecer o perfil na abertura.');
            }
            $state['memory'] = array_values(array_unique([...$state['memory'], ...$reply->outputs->notes]));
            $state['history'][] = ['role' => 'client', 'text' => $reply->summary];
            $state['next'] = 'plan';

            return $state;
        }

        return (new InterviewRounds($trainingWorkspace))->advance($state, $executor);
    }

    public function assess(array $state, SpecialistExecutor $executor): array
    {
        $reply = $executor->run(new ExecutionRequest(
            workId: 'assess-interview', specialistId: self::CLIENT, workingDirectory: config('madhive.workspace'),
            inputs: ['history' => $state['history'], 'memory' => $state['memory'], 'reason' => $state['result']['reason']],
            allowedBlockTypes: ['text'],
        ));
        if ($reply->outcome !== 'assessed') {
            throw new UnexpectedValueException('O simulador não concluiu o parecer.');
        }
        $findings = [];
        foreach ($reply->outputs->findings as $finding) {
            if (count(array_unique($finding->turns)) !== count($finding->turns)
                || min($finding->turns) < 1 || max($finding->turns) > count($state['history'])) {
                throw new UnexpectedValueException('O parecer cita uma fala inexistente ou repetida.');
            }
            $findings[] = (array) $finding;
        }
        $state['assessment'] = ['text' => $reply->summary, 'findings' => $findings];
        $state['step']++;
        $state['next'] = 'review';

        return $state;
    }
}
