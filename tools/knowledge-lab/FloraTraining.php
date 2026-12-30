<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Discovery\Service\BriefingReviewService;
use InvalidArgumentException;

require_once __DIR__.'/TrainingAttempt.php';

/** Carrega proteções e metas fora dos dados de execução enviados ao BigHeads. */
final class FloraTraining
{
    public static function suite(): BehaviorSuite
    {
        $directory = self::package().'/tests/behavior';
        $accepted = json_decode(file_get_contents($directory.'/suite.json'), true, flags: JSON_THROW_ON_ERROR);
        $goal = json_decode(file_get_contents($directory.'/objective.json'), true, flags: JSON_THROW_ON_ERROR);
        $current = new BehaviorSuite($accepted);
        if ($accepted['specialist'] !== BriefingReviewService::SPECIALIST || $accepted['objectives'] !== []
            || ! is_array($goal['objectives'] ?? null) || ! is_array($goal['tests'] ?? null)) {
            throw new InvalidArgumentException('A base aceita e o objetivo em avaliação devem ser independentes.');
        }
        $next = $current->manifest;
        $next['objectives'] = $goal['objectives'];
        foreach ($goal['tests'] as $case => $criteria) {
            if (! isset($next['cases'][$case])) {
                throw new InvalidArgumentException("Caso sem entrada registrada: {$case}.");
            }
            $next['cases'][$case]['goals'] = $criteria;
        }
        foreach ($goal['newCases'] ?? [] as $case => $definition) {
            if (isset($next['cases'][$case]) || ! is_array($definition) || ($definition['protected'] ?? null) !== []) {
                throw new InvalidArgumentException('Um caso novo deve ter identificador próprio e somente metas.');
            }
            $next['cases'][$case] = $definition;
        }
        $suite = new BehaviorSuite($next);
        $suite->assertPreserves($accepted);

        return $suite;
    }

    /** A mesma tentativa não pode combinar variantes da especialista, do repertório ou do laboratório. */
    public static function revision(): string
    {
        $root = dirname(__DIR__, 2);
        $files = [
            ...glob(self::package().'/*.{md,toml,json}', GLOB_BRACE),
            ...glob(self::package().'/references/*.md'),
            $root.'/aplicacao/app/Briefing/Service/DiscoveryRepertoire.php',
            $root.'/definitions/repertoires/discovery-briefing.json',
            ...glob(__DIR__.'/fixtures/replanning/*.json'),
            ...glob(__DIR__.'/fixtures/synthesis/*.json'),
            ...glob(__DIR__.'/fixtures/interviews/*.json'),
            ...glob($root.'/specialists/testing/mh-melvin-client-simulator/*.{md,toml,json}', GLOB_BRACE),
            ...glob($root.'/definitions/investigations/*.json'),
            ...glob(__DIR__.'/hypotheses/flora/*.md'),
            $root.'/definitions/schemas/investigation.schema.json',
            $root.'/definitions/schemas/repertoire.schema.json',
            $root.'/docs/discovery/descoberta.schema.json',
            ...glob(__DIR__.'/*.php'),
        ];
        $definitions = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root.'/definitions/cards'));
        foreach ($definitions as $file) {
            if ($file->getExtension() === 'json') {
                $files[] = $file->getPathname();
            }
        }
        sort($files, SORT_STRING);
        $versions = [];
        foreach ($files as $file) {
            $versions[] = hash_file('sha256', $file);
        }

        return hash('sha256', implode('', $versions));
    }

    private static function package(): string
    {
        return __DIR__.'/../../specialists/sdd/'.BriefingReviewService::SPECIALIST;
    }
}
