<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use InvalidArgumentException;
use UnexpectedValueException;

/** Congela o recorte de treino sem importar respostas de um projeto nem divulgar gabaritos. */
final class BriefingCards
{
    public const SPECIALIST = 'mh-flora-sdd-discovery-briefing';

    public static function opening(string $request, ?array $ids = null): array
    {
        return ['request' => $request] + self::snapshot($ids);
    }

    /** A reserva de uma bateria congela o mesmo conteúdo em todas as repetições. */
    public static function snapshot(?array $ids = null): array
    {
        $catalog = (new NavigationCatalog)->read(NavigationStage::Briefing);
        if ($catalog['warnings']) {
            throw new UnexpectedValueException(implode("\n", $catalog['warnings']));
        }
        $positions = [];
        foreach ($catalog['dimensions'] as $dimension) {
            self::visit($dimension, [], $positions);
        }
        $cards = $revisions = [];
        foreach ($catalog['cards'] as $card) {
            $id = $card['id'];
            if ($ids !== null && ! in_array($id, $ids, true)) {
                continue;
            }
            $revisions[$id] = $card['reviewRevision'];
            $links = $positions[$id];
            $required = array_any($links, static fn ($link) => array_any($link['conditions'],
                static fn ($condition) => ($condition['requiredWhen'] ?? false) !== false));
            $cards[] = [
                'id' => $id, 'title' => $card['title'], 'path' => '/cards/'.$id,
                'intent' => $card['intent'],
                'sufficiency' => array_intersect_key($card['sufficiency'], ['sufficient' => true, 'insufficient' => true]),
                'positions' => $links, 'dimension' => $links[0]['groups'][0],
                'requirement' => $required ? 'required' : 'preferred',
            ];
        }
        if (! $cards || ($ids !== null && array_diff($ids, array_keys($revisions)))) {
            throw new InvalidArgumentException('O exercício exige cartões disponíveis na fase de Briefing.');
        }

        return [
            'project' => 'Entrevista simulada', 'reference' => null,
            'revision' => hash('sha256', json_encode($revisions, JSON_THROW_ON_ERROR)), 'cards' => $cards,
        ];
    }

    private static function visit(array $group, array $parents, array &$positions): void
    {
        $parents[] = array_intersect_key($group, array_flip(['id', 'instructions', 'conditions']));
        foreach ($group['children'] as $child) {
            if (isset($child['group'])) {
                self::visit($child['group'], $parents, $positions);

                continue;
            }
            $card = $child['card'];
            $path = [...$parents, $card];
            $positions[$card['id']][] = [
                'groups' => array_column($parents, 'id'),
                'conditions' => array_column($path, 'conditions'),
                'instructions' => array_merge(...array_column($path, 'instructions')),
                'dependsOn' => $card['dependsOn'] ?? [],
            ];
        }
    }
}
