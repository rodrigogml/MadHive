<?php

declare(strict_types=1);

namespace Tests\Fixtures;

use App\Knowledge\Service\NavigationCatalog;
use BigHeads\Executor\ExecutionRequest;

/** Ensaio de curadoria com os tópicos técnicos e os vínculos reais desta revisão do repositório. */
final class HexaBriefing
{
    private const ROOT = __DIR__.'/../../..';

    public static function request(?array $inputs = null, ?array $blocks = null): ExecutionRequest
    {
        return new ExecutionRequest(
            workId: 'curate-knowledge',
            specialistId: 'mh-hexa-knowledge-curator',
            workingDirectory: self::ROOT.'/Work',
            inputs: $inputs ?? self::inputs(),
            developerInstructions: [file_get_contents(self::ROOT.'/specialists/knowledge/mh-hexa-knowledge-curator/references/curate-knowledge.md')],
            allowedBlockTypes: $blocks,
        );
    }

    public static function inputs(): array
    {
        return [
            'request' => 'Avalie se os exemplos esclarecem os canais e plataformas de interação.',
            ...(new NavigationCatalog)->review('interaction.channels'),
        ];
    }
}
