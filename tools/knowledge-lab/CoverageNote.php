<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

/** Registra uma suspeita por fala junto ao plano, sem alterar o andamento da entrevista. */
final class CoverageNote
{
    public static function record(array $state, array $cards, array $note): array
    {
        $turn = count($state['history']);
        if (isset($state['coverageNotes'][$turn])) {
            return $state;
        }
        $source = $state['history'][$turn - 1] ?? null;
        $paths = $note['candidates'];
        if (($source['role'] ?? null) !== 'client' || trim($note['quote']) === ''
            || ! str_contains($source['text'], $note['quote'])) {
            $state['coverageWarnings'][$turn] = 'Citação ausente na última fala do cliente.';
        } elseif (array_diff($paths, array_keys($cards)) || count($paths) !== count(array_unique($paths))) {
            $state['coverageWarnings'][$turn] = 'Cartão repetido ou ausente do recorte da entrevista.';
        } else {
            $criteria = InterviewRounds::criteria($cards);
            $candidates = [];
            foreach ($paths as $path) {
                $candidates[$path] = $criteria[$path];
            }
            $state['coverageNotes'][$turn] = [
                'origin' => 'simulation', 'specialist' => BriefingCards::SPECIALIST,
                'work' => 'plan-briefing-round', 'turn' => $turn, 'step' => $state['step'],
                'revision' => $state['revision'],
                'selection' => hash('sha256', json_encode($criteria, JSON_THROW_ON_ERROR)),
                'active' => array_column($criteria, 'id'),
                'candidates' => $candidates,
                'quote' => $note['quote'], 'decision' => $note['decision'],
                'reason' => $note['reason'], 'impact' => $note['impact'],
            ];
        }

        return $state;
    }
}
