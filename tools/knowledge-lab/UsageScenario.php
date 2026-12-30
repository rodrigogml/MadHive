<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use UnexpectedValueException;

/** Um episódio organiza evidências públicas da entrevista, sem confirmar decisões por conta própria. */
final class UsageScenario
{
    /** Uma nova leitura substitui o episódio para que correções possam retirar trechos superados. */
    public static function fromPlan(array $state, array $cards, ?array $snapshot): array
    {
        $steps = $snapshot['steps'] ?? ($state['scenario']['steps'] ?? []);
        $seen = [];
        foreach ($snapshot['steps'] ?? [] as $step) {
            $turn = $step['turn'];
            $source = $state['history'][$turn - 1] ?? null;
            $quote = $step['quote'];
            if (($source['role'] ?? null) !== 'client' || trim($quote) === '' || ! str_contains($source['text'], $quote)) {
                throw new UnexpectedValueException("A evidência do cenário não pertence à fala do cliente indicada em {$turn}.");
            }
            if (isset($seen[$step['kind']][$turn][$quote])) {
                throw new UnexpectedValueException('O cenário repete a mesma evidência na mesma função.');
            }
            $seen[$step['kind']][$turn][$quote] = true;
        }

        $probe = $snapshot['probe'] ?? null;
        if ($probe !== null) {
            $path = $probe['path'];
            if (! isset($state['cards'][$path]) || ($cards[$path]['requirement'] ?? null) !== 'required'
                || ! str_starts_with($path, '/topics/')) {
                throw new UnexpectedValueException('A sondagem do cenário exige um tópico global obrigatório do Briefing.');
            }
            // A decisão da fala atual e os adiamentos prevalecem sobre uma sugestão já ultrapassada.
            if (($state['progress'][$path]['status'] ?? 'open') !== 'open'
                || array_any($state['questions'], fn ($item) => $item['path'] === $path
                    && ($item['probe']['gap'] ?? null) === $probe['gap'])) {
                $probe = null;
            }
        }

        return compact('steps', 'probe');
    }

    /** A pergunta é definida pelo escalonamento, inclusive quando a dimensão do episódio já usou seu limite. */
    public static function forTurn(array $state): array
    {
        $scenario = $state['scenario'] ?? ['steps' => [], 'probe' => null];
        if (($state['agenda']['mode'] ?? null) !== 'ask' || ($scenario['probe']['path'] ?? null) !== $state['agenda']['target']) {
            $scenario['probe'] = null;
        }

        return $scenario;
    }
}
