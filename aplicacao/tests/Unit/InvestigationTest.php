<?php

declare(strict_types=1);

namespace Tests\Unit;

use InvalidArgumentException;
use MadHive\KnowledgeLab\Investigation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Investigation.php';

final class InvestigationTest extends TestCase
{
    private const LAB = __DIR__.'/../../../tools/knowledge-lab';

    private const INVENTORY = self::LAB.'/fixtures/investigation';

    private const ROUTE = self::INVENTORY.'/route.json';

    private const MODULE = self::INVENTORY.'/inventory.json';

    private const BALANCE = ['card' => 'inventory.balance-source', 'role' => 'decide'];

    private const PARTIAL = ['card' => 'inventory.partial-receipt', 'role' => 'decide'];

    private ?string $temporaryFile = null;

    protected function tearDown(): void
    {
        if ($this->temporaryFile !== null) {
            unlink($this->temporaryFile);
        }
        parent::tearDown();
    }

    public static function inventoryCases(): iterable
    {
        $cases = json_decode(file_get_contents(self::INVENTORY.'/cases.json'), true, flags: JSON_THROW_ON_ERROR);
        foreach ($cases as $case) {
            yield $case['name'] => [$case['stage'], $case['facts'], $case['answers'], $case['expected']];
        }
    }

    #[DataProvider('inventoryCases')]
    public function test_percurso_do_estoque_por_etapa(string $stage, array $facts, array $answers, array $expected): void
    {
        $actual = Investigation::load(self::ROUTE, self::MODULE)->resolve($stage, $facts, $answers);
        // A ordem dos cartões em cada grupo importa. A ordem das chaves do objeto JSON é livre.
        ksort($actual);
        ksort($expected);
        self::assertSame($expected, $actual);
    }

    public function test_abertura_global_aproveita_texto_livre_e_observa_reuso_sem_exigir_pergunta(): void
    {
        $route = Investigation::load(__DIR__.'/../../../definitions/investigations/discovery-briefing.json');
        $result = $route->resolve('briefing', answers: ['product.purpose' => 'Registrar entradas de materiais.']);
        self::assertSame(['product.purpose'], $result['use']);
        self::assertSame(['engineering.reuse'], $result['observe']);
        self::assertContains('operation.channels', $result['ask']);
        self::assertNotContains('product.purpose', $result['ask']);
    }

    public function test_resposta_nula_equivale_a_ausencia_e_uma_negativa_e_uma_decisao(): void
    {
        $route = Investigation::load(self::ROUTE, self::MODULE);
        $unknown = $route->resolve('briefing', ['receiving' => null], ['inventory.balance-source' => null]);
        self::assertSame($route->resolve('briefing'), $unknown);
        $answers = ['inventory.balance-source' => 'own', 'inventory.partial-receipt' => false];
        $negative = $route->resolve('briefing', ['receiving' => true], $answers);
        self::assertSame(array_keys($answers), $negative['use']);
        self::assertSame([], $negative['ask']);
    }

    public function test_gatilho_pode_depender_de_uma_resposta_negativa_explicita(): void
    {
        $route = $this->withNodes([self::PARTIAL, [
            'card' => 'inventory.availability', 'role' => 'decide',
            'when' => ['answer' => 'inventory.partial-receipt', 'in' => [false]],
        ]]);
        $result = $route->resolve('briefing', answers: ['inventory.partial-receipt' => false]);
        self::assertSame(['inventory.partial-receipt'], $result['use']);
        self::assertSame(['inventory.availability'], $result['ask']);
    }

    #[TestWith([['external' => false, 'delivery' => true], 'ask'])]
    #[TestWith([['external' => false, 'delivery' => null, 'return' => true], 'ask'])]
    #[TestWith([['external' => true], 'skip'])]
    #[TestWith([['external' => null, 'delivery' => false, 'return' => false], 'skip'])]
    #[TestWith([['external' => false, 'return' => false], 'wait'])]
    #[TestWith([['external' => null, 'delivery' => true], 'wait'])]
    public function test_condicoes_compostas_preservam_a_incerteza_ate_haver_um_termo_decisivo(array $facts, string $bucket): void
    {
        $condition = ['all' => [
            ['not' => ['fact' => 'external']],
            ['any' => [['fact' => 'delivery'], ['fact' => 'return']]],
        ]];
        $route = $this->withNodes([self::PARTIAL + ['when' => $condition]]);
        self::assertSame(['inventory.partial-receipt'], $route->resolve('briefing', $facts)[$bucket]);
    }

    #[TestWith([null, false, 'wait'])]
    #[TestWith([false, true, 'skip'])]
    #[TestWith([true, false, 'skip'])]
    #[TestWith([true, null, 'wait'])]
    #[TestWith([true, true, 'use'])]
    public function test_ancestral_fechado_ou_incerto_prevalece_sobre_os_descendentes(?bool $parent, ?bool $child, string $bucket): void
    {
        $route = $this->withNodes([[
            'when' => ['fact' => 'own'],
            'children' => [['when' => ['fact' => 'receiving'], 'children' => [self::PARTIAL]]],
        ]]);
        $result = $route->resolve('briefing', ['own' => $parent, 'receiving' => $child], ['inventory.partial-receipt' => true]);
        self::assertSame(['inventory.partial-receipt'], $result[$bucket]);
    }

    public static function invalidNodes(): iterable
    {
        $own = ['answer' => 'inventory.balance-source', 'in' => ['own']];
        yield 'papel fora do contrato' => [[['card' => 'inventory.balance-source', 'role' => 'publish']]];
        yield 'id malformado' => [[['card' => 'Estoque!', 'role' => 'decide']]];
        yield 'cartão sem definição' => [[['card' => 'inventory.unknown', 'role' => 'decide']]];
        yield 'grupo sem gatilho' => [[['children' => [self::BALANCE]]]];
        yield 'condição do repertório em vez da investigação' => [[self::PARTIAL + [
            'when' => ['at' => '/topics/stock', 'label' => 'Estoque'],
        ]]];
        yield 'cartão repetido em outro nível' => [[self::PARTIAL, [
            'when' => ['fact' => 'receiving'], 'children' => [self::PARTIAL],
        ]]];
        yield 'resposta de cartão inexistente' => [[self::PARTIAL + [
            'when' => ['answer' => 'inventory.unknown', 'in' => [true]],
        ]]];
        yield 'alternativa desconhecida' => [[self::BALANCE, self::PARTIAL + [
            'when' => ['not' => ['answer' => 'inventory.balance-source', 'in' => ['own', 'hybrid']]],
        ]]];
        yield 'inteiro no lugar de booleano' => [[self::PARTIAL, [
            'card' => 'inventory.availability', 'role' => 'decide',
            'when' => ['answer' => 'inventory.partial-receipt', 'in' => [1]],
        ]]];
        yield 'dependência de si mesmo' => [[self::BALANCE + ['when' => $own]]];
        yield 'dependência de irmão posterior' => [[self::PARTIAL + ['when' => $own], self::BALANCE]];
        yield 'grupo condicionado por um descendente' => [[['when' => $own, 'children' => [self::BALANCE]]]];
    }

    #[DataProvider('invalidNodes')]
    public function test_percurso_invalido_falha_antes_da_selecao(array $nodes): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->withNodes($nodes);
    }

    public function test_repertorio_valido_nao_substitui_um_modulo(): void
    {
        $this->expectException(UnexpectedValueException::class);
        Investigation::load(self::ROUTE, __DIR__.'/../../../definitions/repertoires/discovery-briefing.json');
    }

    public function test_mesmo_cartao_duplicado_no_modulo_e_ambiguo(): void
    {
        $module = json_decode(file_get_contents(self::MODULE), true, flags: JSON_THROW_ON_ERROR);
        $module['cards'][] = $module['cards'][0];
        $this->expectException(UnexpectedValueException::class);
        Investigation::load(self::ROUTE, $this->temporaryJson($module));
    }

    public function test_condicao_nao_pode_presumir_alternativas_de_um_cartao_de_texto_livre(): void
    {
        $module = json_decode(file_get_contents(self::MODULE), true, flags: JSON_THROW_ON_ERROR);
        unset($module['cards'][0]['choices']);
        $this->expectException(UnexpectedValueException::class);
        Investigation::load(self::ROUTE, $this->temporaryJson($module));
    }

    #[TestWith(['constitution', [], []])]
    #[TestWith(['briefing', ['receiving' => 'false'], []])]
    #[TestWith(['briefing', ['receiving' => 0], []])]
    #[TestWith(['briefing', [], ['inventory.balance-source' => 'hybrid']])]
    #[TestWith(['briefing', [], ['inventory.partial-receipt' => 1]])]
    #[TestWith(['briefing', [], ['inventory.partial-receipt' => 'false']])]
    #[TestWith(['briefing', [], ['inventory.unknown' => true]])]
    public function test_entradas_incompativeis_nao_se_tornam_decisoes(string $stage, array $facts, array $answers): void
    {
        $route = Investigation::load(self::ROUTE, self::MODULE);
        $this->expectException(InvalidArgumentException::class);
        $route->resolve($stage, $facts, $answers);
    }

    private function withNodes(array $nodes): Investigation
    {
        $route = ['contractVersion' => '0.1', 'stages' => ['briefing' => $nodes]];

        return Investigation::load($this->temporaryJson($route), self::MODULE);
    }

    private function temporaryJson(array $value): string
    {
        $file = tempnam(sys_get_temp_dir(), 'mh-investigation-');
        self::assertNotFalse($file);
        $this->temporaryFile = $file;
        file_put_contents($file, json_encode($value, JSON_THROW_ON_ERROR));

        return $file;
    }
}
