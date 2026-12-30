<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Briefing\Service\DiscoveryRepertoire;
use MadHive\KnowledgeLab\CandidateCatalog;
use MadHive\KnowledgeLab\InterviewRounds;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/CandidateCatalog.php';
require_once __DIR__.'/../../../tools/knowledge-lab/InterviewRounds.php';

final class BriefingCardContentTest extends TestCase
{
    public function test_a_abertura_investiga_limites_de_uso_sem_solicitar_recursos_de_producao(): void
    {
        $opening = (new DiscoveryRepertoire)->opening('Precisamos calcular orçamentos.', ['operation.constraints']);
        $criteria = InterviewRounds::criteria($opening['cards'])['/topics/constraints'];
        $prompts = implode(' ', [$criteria['intent'], $criteria['question'], ...($criteria['probes'] ?? [])]);

        self::assertDoesNotMatchRegularExpression('/orçamento|quantidade de desenvolvedores|tamanho da equipe/iu', $prompts);
        self::assertMatchesRegularExpression('/licenças|serviços pagos|custo de operação/iu', $criteria['sufficiency']['sufficient']);
        self::assertSame('Precisamos calcular orçamentos.', $opening['request']);
    }

    public function test_o_recorte_recebe_novas_sondagens_e_criterios_somente_no_cartao_substituido(): void
    {
        $module = json_decode(file_get_contents(__DIR__.'/../../../definitions/cards/product.json'), true, flags: JSON_THROW_ON_ERROR);
        $original = array_column($module['cards'], null, 'id')['product.actors'];
        $changes = [
            'probes' => ['Quem pode suspender uma votação em curso?'],
            'sufficiency' => ['sufficient' => 'Distingue o autor da moção de quem suspende a votação.', 'insufficient' => 'Só identifica os votantes.'],
        ];
        $input = static fn (DiscoveryRepertoire $repertoire) => $repertoire->opening('Conduzir uma assembleia.', ['product.purpose', 'product.actors']);
        $current = $input(new DiscoveryRepertoire);
        $candidate = (new CandidateCatalog)->evaluate('product.actors', $original, $changes,
            static fn (string $root) => $input(new DiscoveryRepertoire($root)));

        $criteria = InterviewRounds::criteria($candidate['cards']);
        self::assertSame($changes['probes'], $criteria['/topics/actors']['probes']);
        self::assertSame($changes['sufficiency'], $criteria['/topics/actors']['sufficiency']);
        self::assertSame(InterviewRounds::criteria($current['cards'])['/topics/purpose'], $criteria['/topics/purpose']);
        self::assertNotSame($current['revision'], $candidate['revision']);
        self::assertSame($current, $input(new DiscoveryRepertoire));
    }
}
