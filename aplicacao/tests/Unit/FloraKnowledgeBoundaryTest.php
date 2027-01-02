<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Knowledge\Service\NavigationCatalog;
use App\Knowledge\ValueObject\NavigationStage;
use MadHive\KnowledgeLab\BriefingCards;
use MadHive\KnowledgeLab\FloraTraining;
use MadHive\KnowledgeLab\InterviewBenchmark;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/FloraTraining.php';

/** O treino usa um único registro por cartão do Briefing, com critérios reais e sem critérios privados. */
final class FloraKnowledgeBoundaryTest extends TestCase
{
    private const ROOT = __DIR__.'/../../..';

    public function test_a_abertura_vem_da_base_e_nao_incorpora_o_gabarito_de_treinamento(): void
    {
        $opening = BriefingCards::opening('Quero começar.');
        $byId = array_column($opening['cards'], null, 'id');
        $expected = (new NavigationCatalog)->read(NavigationStage::Briefing);
        self::assertNotEmpty($byId);
        self::assertCount(count($opening['cards']), $byId);
        self::assertEqualsCanonicalizing(array_column($expected['cards'], 'id'), array_keys($byId));
        foreach ($expected['cards'] as $definition) {
            $card = $byId[$definition['id']];
            self::assertSame('/cards/'.$definition['id'], $card['path']);
            self::assertSame($definition['intent'], $card['intent']);
            self::assertSame($definition['sufficiency']['sufficient'], $card['sufficiency']['sufficient']);
            self::assertSame($definition['sufficiency']['insufficient'], $card['sufficiency']['insufficient']);
            self::assertNotEmpty($card['positions']);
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

    public function test_criterios_e_cenarios_da_flora_referenciam_cartoes_da_navegacao_do_briefing(): void
    {
        $paths = array_column(BriefingCards::snapshot()['cards'], 'path');
        foreach (InterviewBenchmark::TARGETS as $id) {
            self::assertContains('/cards/'.$id, $paths);
        }
        foreach (FloraTraining::suite()->manifest['cases'] as $name => $case) {
            if (isset($case['path'])) {
                self::assertContains($case['path'], $paths, $name);
            }
        }
        foreach (glob(self::ROOT.'/tools/knowledge-lab/fixtures/{replanning,synthesis}/*.json', GLOB_BRACE) as $file) {
            $scenarios = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            array_walk_recursive($scenarios, static function ($value, $key) use ($paths, $file) {
                if (in_array($key, ['path', 'focus'], true)) {
                    self::assertContains($value, $paths, $file);
                }
            });
        }
    }

    public function test_exercicio_exige_um_cartao_disponivel_na_fase_de_briefing(): void
    {
        $selected = BriefingCards::opening('Vamos conversar.', ['users.primary-actors']);
        self::assertSame(['users.primary-actors'], array_column($selected['cards'], 'id'));
        $this->expectException(\InvalidArgumentException::class);
        BriefingCards::opening('Vamos conversar.', ['vision.product-principles']);
    }

    public function test_pacote_e_controlador_nao_fixam_assuntos_ou_perguntas_da_base(): void
    {
        $package = self::ROOT.'/specialists/sdd/mh-flora-sdd-discovery-briefing';
        $lab = self::ROOT.'/tools/knowledge-lab';
        $definitions = new \DirectoryIterator(self::ROOT.'/definitions/cards');
        $ids = [];
        foreach ($definitions as $file) {
            if ($file->getExtension() === 'json') {
                $card = json_decode(file_get_contents($file->getPathname()), true, flags: JSON_THROW_ON_ERROR);
                $ids[] = $card['id'];
            }
        }
        self::assertNotEmpty($ids);
        foreach ([...glob($package.'/*.md'), ...glob($package.'/references/*.md'), ...glob($package.'/*.json'),
            $package.'/specialist.toml', $lab.'/BriefingCards.php', $lab.'/Exploration.php',
            $lab.'/InterviewRounds.php', $lab.'/ReplanningTrial.php', ...glob($lab.'/hypotheses/flora/*.md')] as $path) {
            $source = file_get_contents($path);
            foreach ($ids as $id) {
                self::assertStringNotContainsString($id, $source, $path);
            }
            self::assertDoesNotMatchRegularExpression('/\b(?:multilingual|RTL|idiomas?|traduções|autenticação|orçamento|licenças|pt-BR)\b/iu', $source, $path);
        }
    }
}
