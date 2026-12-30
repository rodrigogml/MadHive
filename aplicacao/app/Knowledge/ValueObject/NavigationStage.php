<?php

declare(strict_types=1);

namespace App\Knowledge\ValueObject;

/** A ordem de declaração define a precedência das fases na validação da árvore. */
enum NavigationStage: string
{
    case Briefing = 'briefing';
    case Constitution = 'constitution';
    case Specification = 'specification';
    case Planning = 'planning';

    /** O caminho contém os ancestrais em ordem, da dimensão até o grupo mais próximo. */
    public static function forPosition(array $parents, array $card): ?self
    {
        $stages = array_column($parents, 'stage');
        $stage = $card['stage'] ?? array_last($stages);

        return $stage === null ? null : self::from($stage);
    }
}
