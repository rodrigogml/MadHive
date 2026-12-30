<?php

declare(strict_types=1);

namespace Tests\Fixtures;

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
        $briefing = self::read('mh-docs/discovery/madhive.json');
        $schema = self::read('docs/discovery/descoberta.schema.json');
        $resources = [
            ['id' => 'briefing.madhive', 'kind' => 'artifact', 'content' => [
                'schemaVersion' => $briefing->schemaVersion,
                'project' => $briefing->project,
                'topics' => array_intersect_key((array) $briefing->topics, array_flip(['technicalContext', 'applicationStack', 'database'])),
            ]],
            ['id' => 'briefing.schema', 'kind' => 'schema', 'content' => [
                'topics' => $schema->properties->topics,
                'textDecision' => $schema->{'$defs'}->textDecision,
            ]],
            ['id' => 'engineering', 'kind' => 'module', 'content' => self::read('definitions/cards/engineering.json')],
            ['id' => 'discovery-briefing', 'kind' => 'repertoire', 'content' => self::read('definitions/repertoires/discovery-briefing.json')],
            ['id' => 'madhive.briefing', 'kind' => 'extension', 'content' => self::read('definitions/extensions/madhive/discovery-briefing.json')],
        ];

        return [
            'request' => 'Avalie Tecnologias da aplicação e Banco de dados no Briefing do MadHive. O que pertence ao Briefing, à Constituição ou ao planejamento? Confira os vínculos e recomende como tratar as lacunas, considerando também um produto sem persistência.',
            'focus' => 'briefing.madhive',
            'revision' => hash('sha256', json_encode($resources, JSON_THROW_ON_ERROR)),
            'resources' => $resources,
        ];
    }

    private static function read(string $relative): object
    {
        return json_decode(file_get_contents(self::ROOT.'/'.$relative), flags: JSON_THROW_ON_ERROR);
    }
}
