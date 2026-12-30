<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Briefing\Service\DiscoveryRepertoire;
use MadHive\KnowledgeLab\Investigation;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/Investigation.php';

final class FloraKnowledgeBoundaryTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    public function test_a_abertura_vem_da_base_e_nao_incorpora_o_gabarito_de_treinamento(): void
    {
        $plan = Investigation::load(self::ROOT.'/definitions/investigations/discovery-briefing.json')->resolve('briefing');
        $opening = (new DiscoveryRepertoire)->opening('Quero começar.', $plan['ask'], $plan['observe']);
        $byId = array_column($opening['cards'], null, 'id');
        self::assertEqualsCanonicalizing([...$plan['ask'], ...$plan['observe']], array_keys($byId));
        foreach ($plan['observe'] as $id) {
            self::assertSame('observe', $byId[$id]['investigationRole']);
        }
        $input = json_encode($opening, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $objective = json_decode(file_get_contents(self::ROOT.'/specialists/sdd/mh-flora-sdd-discovery-briefing/tests/behavior/objective.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach (['"clientScript":', '"expected":', 'objective.json', ...array_values($objective['objectives'])] as $private) {
            self::assertStringNotContainsString($private, $input);
        }
        foreach ($objective['newCases'] as $case => $criteria) {
            $script = json_decode(file_get_contents(self::ROOT."/tools/knowledge-lab/fixtures/interviews/{$case}.json"), true, flags: JSON_THROW_ON_ERROR);
            foreach ([$script['persona'], ...array_column($script['facts'], 'answer'), ...array_values($criteria['goals'])] as $private) {
                $encoded = json_encode($private, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                self::assertStringNotContainsString(substr($encoded, 1, -1), $input, $case);
            }
        }
    }

    public function test_pacote_e_controlador_nao_fixam_assuntos_ou_perguntas_da_base(): void
    {
        $package = self::ROOT.'/specialists/sdd/mh-flora-sdd-discovery-briefing';
        $lab = self::ROOT.'/tools/knowledge-lab';
        $definitions = new \DirectoryIterator(self::ROOT.'/definitions/cards');
        $ids = [];
        foreach ($definitions as $file) {
            if ($file->getExtension() === 'json') {
                $module = json_decode(file_get_contents($file->getPathname()), true, flags: JSON_THROW_ON_ERROR);
                array_push($ids, ...array_column($module['cards'] ?? [$module], 'id'));
            }
        }
        self::assertNotEmpty($ids);
        foreach ([...glob($package.'/*.md'), ...glob($package.'/references/*.md'), ...glob($package.'/*.json'),
            $package.'/specialist.toml', $lab.'/ChannelSelection.php', $lab.'/Exploration.php',
            $lab.'/InterviewRounds.php', $lab.'/ReplanningTrial.php', ...glob($lab.'/hypotheses/flora/*.md')] as $path) {
            $source = file_get_contents($path);
            foreach ($ids as $id) {
                self::assertStringNotContainsString($id, $source, $path);
            }
            self::assertDoesNotMatchRegularExpression('/\b(?:humanText|humanAccess|machineAccess|multilingual|RTL|idiomas?|traduções|autenticação|orçamento|licenças|pt-BR)\b/iu', $source, $path);
        }
    }
}
