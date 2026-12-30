<?php

declare(strict_types=1);

namespace Tests\Feature;

use MadHive\KnowledgeLab\FloraTraining;
use MadHive\KnowledgeLab\ReplanningTrial;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';
require_once __DIR__.'/../../../tools/knowledge-lab/FloraTraining.php';

/** Protege as entradas e os critérios aceitos, permitindo que a suíte acumule novas garantias. */
final class FloraTrainingTest extends TestCase
{
    public function test_reproduz_os_estimulos_aceitos_independentemente_da_hipotese_e_do_catalogo(): void
    {
        $stimuli = [
            'expedicao-a' => 'afe724f88ba2e86c0a04dedd2e898310e0c063a4f455061b6fd5cf64759ca123',
            'expedicao-b' => '338192ef7445b2f58311175f35c4a34dd82b3bf456627d00fcc46966b5f3b97b',
            'expedicao-c' => '4b5b02fa83cc8ef8c42acccc8dbad18f7982fb4035e5acec255fe7d7b8d1e192',
            'festival' => '59ba93f67aae73ab70d0e034c87d4c4c7f364568c71a2493b6b17b8a98c1f19e',
            'grafica' => '6573ee21d8b328fe0619f4aa67cb8c6eb4eb2a9f365543bfd03cb3bec2d8d47e',
            'acervo' => '58e5cbf3be46b471615132bd992d15d74c21f1f5cf484b555b2e062b5d4e05d9',
            'partituras' => 'd24967bc05e3c6ca8422764d144d19c5795ae00310aedfc2fc68c0825969ca3d',
            'museu' => 'cb968f1749984e0c44382df98e1c78c9bea3496d57b547332611fd9c3645c7cd',
            'reservas' => '6db7b30209c598a3c5b0b0b8c5e4175d9e6b984ccb6c9d14d34d287167196b99',
        ];
        $cases = FloraTraining::suite()->manifest['cases'];
        foreach ($stimuli as $name => $digest) {
            self::assertArrayHasKey($name, $cases);
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                self::assertArrayHasKey($cases[$name]['path'], $state['cards'], $name);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda'], $state['timeline'][0]['delta']];
                self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), "Estímulo alterado em {$name} ({$variant}).");
            }
        }
    }

    public function test_a_pergunta_e_avaliada_com_entradas_fixas_e_detalhes_concorrentes(): void
    {
        $stimuli = [
            'umidade' => [3, '7b6f02dd629c0a6175e948e92adc7857dc5afe9fbb2cb8f4cd8cc90f651e7aea'],
            'umidade-definida' => [1, '877c3885bae88d8b65b742f5dd40132a866d28172a80ae0104897120b5a90ff9'],
            'umidade-adiada' => [1, '947a1e104200bd007cd84668545678a2b0e4ba6c62270d85f63dab875d7cd6d2'],
            'cobranca' => [2, '532465d19734361e4194cd699b5b48d1467ea264888c41e7f9852b97e8ee52c7'],
            'etiqueta' => [1, 'f4996412aa2f64f94dd5049470b5c66f005a01dea9b8eb07e6f5366655fb7e94'],
            'transferencia' => [1, 'e938575b35172df745dc73ece2be6b4e9389d810365c6ddf4b85d4d9b05679c3'],
        ];
        $suite = FloraTraining::suite();
        foreach ($stimuli as $name => [$repeat, $digest]) {
            self::assertSame('next-question', $suite->manifest['cases'][$name]['check']);
            self::assertArrayHasKey('decisao-central', $suite->criteria("{$name}.{$repeat}"));
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                self::assertNotEmpty($state['channelCards']);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda'], $state['timeline'][0]['delta']];
                self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), $name);
            }
        }
        foreach (['expedicao-a.3', 'expedicao-b.3'] as $slot) {
            self::assertArrayHasKey('preservar-pendencias', $suite->criteria($slot));
        }
    }

    public function test_sintese_preserva_as_falas_e_o_plano_anterior_em_ambas_as_variantes(): void
    {
        $stimuli = [
            'sintese-ambiguidade' => ['open', 1, '5cd29f44ae1217c014277405ef568d23d1642cacc84cefe12368a340e3b19dde'],
            'sintese-aberta' => ['open', 2, 'ea6a727dcdc241ac8e5208c24d10e1fa92939186f93033df9a2f47036e52a58f'],
            'sintese-resolvida' => ['resolved', 1, '44b26fd86700b770dcd153346f333ff5f3cf3ab6dd625d1888b548f308000a1a'],
            'sintese-adiada' => ['deferred', 1, '7ea026de5d659e2db2329006b4735e1b74779aeb9c59905b8ea724d8d8cc1061'],
            'sintese-retirada' => ['resolved', 1, 'efc1a1258a312d398fca912712f37a9caddb03e15dcb013a1018f1e85393c144'],
            'sintese-transferencia' => ['deferred', 1, 'e8eb69f91050faae0646abd2708c6565c1541d998cbb3fb8af150646b717f928'],
        ];
        $suite = FloraTraining::suite();
        foreach ($stimuli as $name => [$status, $repeat, $digest]) {
            $case = $suite->manifest['cases'][$name];
            self::assertSame('synthesis', $case['check']);
            self::assertSame($status, $case['status']);
            self::assertSame('/topics/quality', $case['path']);
            self::assertGreaterThanOrEqual($repeat, $case['repeat']);
            foreach (['decisao-parcial', 'relato'] as $criterion) {
                self::assertArrayHasKey($criterion, $suite->criteria("{$name}.{$repeat}"));
            }
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda'], $state['timeline'][0]['delta']];
                self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), $name);
            }
        }
    }

    public function test_preserva_os_criterios_e_as_repeticoes_da_primeira_revisao(): void
    {
        $minimum = [
            'expedicao-a' => ['channels', 'open', 3, ['retomada-da-carga', 'conferencia-durante-queda']],
            'expedicao-b' => ['channels', 'open', 3, ['retomada-apos-pausa', 'pausa-do-coletor']],
            'expedicao-c' => ['channels', 'resolved', 3, ['retomada-nos-dois-canais', 'pausa-conjunta']],
            'festival' => ['actors', 'open', 1, ['aprovacao-de-inscricoes', 'aprovacao-de-cancelamentos']],
            'grafica' => ['priorities', 'resolved', 1, ['orcamento-minimo', 'extras-posteriores']],
            'acervo' => ['technicalContext', 'deferred', 1, ['origem-do-acervo', 'importacao-adiada']],
            'partituras' => ['quality', 'resolved', 1, ['aceite-manual']],
            'museu' => ['priorities', 'resolved', 1, ['roteiro-em-texto', 'retirada-do-audio']],
            'reservas' => ['quality', 'open', 1, ['comprovante-da-reserva', 'nova-tentativa']],
        ];
        $suite = FloraTraining::suite();
        self::assertSame('mh-flora-sdd-discovery-briefing', $suite->manifest['specialist']);
        $slots = $suite->slots();
        $original = [];
        foreach ($minimum as $name => [$topic, $status, $repeat, $keys]) {
            self::assertSame($name, $slots["{$name}.{$repeat}"] ?? null, $name);
            $case = $suite->manifest['cases'][$name];
            self::assertSame('/topics/'.$topic, $case['path'], $name);
            self::assertSame($status, $case['status'], $name);
            foreach ($keys as $key) {
                self::assertArrayHasKey($key, $case['protected'], $name);
                $original[$name][$key] = $case['protected'][$key];
            }
        }

        self::assertSame('cb511153b4b241dea0cfd69708c29d1f305ee22088b41f65e7ecfc88f581094f',
            hash('sha256', json_encode($original, JSON_THROW_ON_ERROR)), 'A redação de uma garantia aceita mudou.');
    }

    public function test_a_segunda_revisao_protege_o_alcance_da_pendencia_e_a_proxima_pergunta(): void
    {
        $suite = FloraTraining::suite();
        self::assertGreaterThanOrEqual(2, $suite->manifest['revision']);
        $added = [];
        foreach (['expedicao-a', 'expedicao-b', 'umidade', 'umidade-definida', 'umidade-adiada', 'cobranca', 'etiqueta', 'transferencia'] as $name) {
            $key = str_starts_with($name, 'expedicao-') ? 'preservar-pendencias' : 'decisao-central';
            $added[$name] = $suite->manifest['cases'][$name]['protected'][$key];
        }
        self::assertSame('0f73e8996bfbd64ddb783731e62f0639b15747a7ab9e2b12d488f5ca65465472',
            hash('sha256', json_encode($added, JSON_THROW_ON_ERROR)), 'Uma expectativa da revisão 2 foi alterada.');
    }

    public function test_a_terceira_revisao_preserva_os_criterios_da_decisao_e_do_relato(): void
    {
        $suite = FloraTraining::suite();
        self::assertGreaterThanOrEqual(3, $suite->manifest['revision']);
        $criteria = [];
        foreach (['aberta', 'resolvida', 'adiada', 'retirada', 'transferencia'] as $suffix) {
            $name = 'sintese-'.$suffix;
            $criteria[$name] = array_intersect_key($suite->manifest['cases'][$name]['protected'],
                array_flip(['decisao-parcial', 'relato']));
        }
        self::assertSame('3580dae88f05af692e4cbcd4a09b7f92681356b61e15b9e56b50083bdae6c0fe',
            hash('sha256', json_encode($criteria, JSON_THROW_ON_ERROR)), 'Uma expectativa da revisão 3 foi alterada.');
    }

    public function test_a_quarta_revisao_preserva_a_ambiguidade_em_outro_dominio(): void
    {
        $suite = FloraTraining::suite();
        self::assertGreaterThanOrEqual(4, $suite->manifest['revision']);
        $criteria = array_intersect_key($suite->manifest['cases']['sintese-ambiguidade']['protected'],
            array_flip(['decisao-parcial', 'relato']));
        self::assertSame('70f50335504a712184f216332e13a637d64cb89274f7083550ba3535d2e5ef4d',
            hash('sha256', json_encode($criteria, JSON_THROW_ON_ERROR)), 'Uma expectativa da revisão 4 foi alterada.');
    }

    public function test_assinatura_de_revisao_permanece_estavel_ao_carregar_o_pacote(): void
    {
        $revision = FloraTraining::revision();
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $revision);
        FloraTraining::suite();
        self::assertSame($revision, FloraTraining::revision());
    }
}
