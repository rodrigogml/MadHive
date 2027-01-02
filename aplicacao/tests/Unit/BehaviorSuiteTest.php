<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use MadHive\KnowledgeLab\BehaviorSuite;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/BehaviorSuite.php';

final class BehaviorSuiteTest extends TestCase
{
    private const MANIFEST = [
        'specialist' => 'mh-flora-sdd-discovery-briefing',
        'revision' => 2,
        'objectives' => ['alcance' => 'Preservar pendências ainda aplicáveis.'],
        'cases' => [
            'visita.guiada' => [
                'path' => '/cards/technology.resources', 'status' => 'open', 'repeat' => 2,
                'protected' => ['texto' => 'O texto é obrigatório.'],
                'goals' => ['alcance' => 'O áudio continua em aberto.'],
            ],
            'acervo' => [
                'path' => '/cards/technology.resources', 'status' => 'deferred', 'repeat' => 1,
                'protected' => [], 'goals' => ['alcance' => 'Não insistir na migração adiada.'],
            ],
            'impressao' => [
                'path' => '/cards/vision.value-proposition', 'status' => 'resolved', 'repeat' => 1,
                'protected' => ['manual' => 'A conferência manual basta.'], 'goals' => [],
            ],
        ],
    ];

    public function test_repeticoes_e_criterios_ficam_associados_ao_caso(): void
    {
        $suite = new BehaviorSuite(self::MANIFEST);
        self::assertSame([
            'visita.guiada.1' => 'visita.guiada',
            'visita.guiada.2' => 'visita.guiada',
            'acervo.1' => 'acervo',
            'impressao.1' => 'impressao',
        ], $suite->slots());
        self::assertSame([
            'texto' => 'O texto é obrigatório.',
            'alcance' => 'O áudio continua em aberto.',
        ], $suite->criteria('visita.guiada.1'));
        self::assertSame($suite->criteria('visita.guiada.1'), $suite->criteria('visita.guiada.2'));
        self::assertSame(['alcance' => 'Não insistir na migração adiada.'], $suite->criteria('acervo.1'));
        self::assertSame(['manual' => 'A conferência manual basta.'], $suite->criteria('impressao.1'));
    }

    #[TestWith([''])]
    #[TestWith(['acervo'])]
    #[TestWith(['inexistente.1'])]
    #[TestWith(['acervo.0'])]
    #[TestWith(['acervo.01'])]
    #[TestWith(['acervo.1.1'])]
    #[TestWith(['visita.guiada.3'])]
    #[TestWith(["acervo.1\n"])]
    public function test_recusa_repeticao_inexistente_ou_ambigua(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        (new BehaviorSuite(self::MANIFEST))->criteria($id);
    }

    public function test_promocao_conserva_todas_as_exigencias_e_nao_altera_a_tentativa(): void
    {
        $initial = new BehaviorSuite(self::MANIFEST);
        $after = new BehaviorSuite($initial->promote());
        $after->assertPreserves(self::MANIFEST);
        self::assertSame(self::MANIFEST, $initial->manifest);
        self::assertSame(3, $after->manifest['revision']);
        self::assertSame([], $after->manifest['objectives']);
        self::assertSame($initial->slots(), $after->slots());
        foreach ($initial->slots() as $slot => $case) {
            self::assertSame([], $after->manifest['cases'][$case]['goals']);
            self::assertSame($initial->criteria($slot), $after->manifest['cases'][$case]['protected']);
        }
    }

    public function test_promocao_nao_pode_gerar_revisao_invalida(): void
    {
        $suite = new BehaviorSuite(['revision' => PHP_INT_MAX] + self::MANIFEST);
        $this->expectException(InvalidArgumentException::class);
        $suite->promote();
    }

    public function test_aceita_novas_coberturas_sem_apagar_as_anteriores(): void
    {
        $accepted = (new BehaviorSuite(self::MANIFEST))->promote();
        $current = $accepted;
        $current['cases']['acervo']['repeat']++;
        $current['cases']['visita.guiada']['protected'] = array_reverse($current['cases']['visita.guiada']['protected']);
        $current['cases']['visita.guiada']['protected']['legenda'] = 'A legenda continua disponível.';
        $current['objectives']['idioma'] = 'Identificar dispensas.';
        $current['cases']['terminal'] = [
            'path' => '/cards/access.control',
            'status' => 'exempt', 'repeat' => 1,
            'protected' => [], 'goals' => ['idioma' => 'Respeitar a dispensa.'],
        ];
        $suite = new BehaviorSuite($current);
        $suite->assertPreserves($accepted);
        self::assertCount(6, $suite->slots());
    }

    public static function regressions(): iterable
    {
        $accepted = (new BehaviorSuite(self::MANIFEST))->promote();
        yield 'outro especialista' => [['specialist' => 'mh-outro-papel'] + $accepted];
        yield 'revisão anterior' => [['revision' => 2] + $accepted];
        $candidate = $accepted;
        unset($candidate['cases']['acervo']);
        yield 'remoção de caso' => [$candidate];
        foreach ([
            'novo destino' => ['path' => '/cards/interaction.channel-connectivity'],
            'novo estado esperado' => ['status' => 'resolved'],
            'menos repetições' => ['repeat' => 1],
            'remoção de garantia' => ['protected' => ['texto' => 'O texto é obrigatório.']],
            'edição de garantia' => ['protected' => ['texto' => 'O texto é opcional.', 'alcance' => 'O áudio continua em aberto.']],
        ] as $label => $change) {
            $candidate = $accepted;
            $candidate['cases']['visita.guiada'] = $change + $candidate['cases']['visita.guiada'];
            yield $label => [$candidate];
        }
        yield 'devolver critério aceito para objetivos' => [['revision' => 4] + self::MANIFEST];
    }

    #[DataProvider('regressions')]
    public function test_bloqueia_regressao_mesmo_quando_o_manifesto_e_valido(array $candidate): void
    {
        $suite = new BehaviorSuite($candidate);
        $accepted = (new BehaviorSuite(self::MANIFEST))->promote();
        $this->expectException(InvalidArgumentException::class);
        $suite->assertPreserves($accepted);
    }

    public static function invalidManifests(): iterable
    {
        yield 'sem manifesto' => [[]];
        yield 'campo desconhecido' => [['extra' => 'foo'] + self::MANIFEST];
        yield 'especialista inválido' => [['specialist' => 'Flora!'] + self::MANIFEST];
        yield 'revisão nula' => [['revision' => null] + self::MANIFEST];
        yield 'revisão zero' => [['revision' => 0] + self::MANIFEST];
        yield 'sem casos' => [['cases' => []] + self::MANIFEST];
        yield 'formato inválido dos casos' => [['cases' => 'caso'] + self::MANIFEST];
        yield 'ID inválido' => [['cases' => ['../foo' => self::MANIFEST['cases']['acervo']]] + self::MANIFEST];
        yield 'objetivo órfão' => [['objectives' => ['outro' => 'Sem teste.'] + self::MANIFEST['objectives']] + self::MANIFEST];
        yield 'objetivos nulos' => [['objectives' => null] + self::MANIFEST];
        yield 'caso nulo' => [['cases' => ['c' => null]] + self::MANIFEST];
        $unknown = self::MANIFEST;
        unset($unknown['cases']['acervo']['path'], $unknown['cases']['acervo']['status']);
        $unknown['cases']['acervo']['check'] = 'unknown';
        yield 'verificação de pergunta desconhecida' => [$unknown];
        foreach ([
            ['extra' => true], ['check' => 'next-question'], ['status' => 'closed'], ['repeat' => 0], ['repeat' => '1'], ['repeat' => 1.5],
            ['path' => null], ['path' => 'cards/interaction.channels'], ['path' => '/cards/../interaction.channels'], ['path' => '/cards/'],
            ['protected' => [], 'goals' => []], ['protected' => ['alcance' => 'Colisão.']],
            ['protected' => ['sem texto' => 'ID inválido.']], ['protected' => [1 => 'ID numérico.']],
            ['goals' => ['inexistente' => 'Critério sem objetivo.']], ['goals' => ['alcance' => null]],
            ['goals' => ['alcance' => " \n\t\u{00a0}"]], ['protected' => false],
        ] as $change) {
            $candidate = self::MANIFEST;
            $candidate['cases']['visita.guiada'] = $change + $candidate['cases']['visita.guiada'];
            yield json_encode($change, JSON_THROW_ON_ERROR) => [$candidate];
        }
    }

    #[DataProvider('invalidManifests')]
    public function test_recusa_manifestos_incompletos_ou_ambiguos(array $invalid): void
    {
        $this->expectException(InvalidArgumentException::class);
        new BehaviorSuite($invalid);
    }
}
