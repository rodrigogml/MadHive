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
            'expedicao-a' => '7d0721ca9600069ce430f72602880af39522ba71129d56ae3ff2548acf317422',
            'expedicao-b' => '2a3022135e1c7bc32b11321db44338a92ecaf48c71ab28c6db9c4fa78b9c6720',
            'expedicao-c' => '2fd851e6646813419f4c3e28b1616241899ac28d49a4820b2d01a617df5a2f9b',
            'festival' => '086443f0a11500110f1e748f0fdbd1dcfdf5712f9ae647757e218c65be6406df',
            'grafica' => 'add4666335271d785a81248cd03bc5c3f0459b2008d00133348f75f2fdbc2568',
            'acervo' => '6fbea34ed4a2ea8f8e6984a468d45c7b5056fc882a6cf9dbc0a8254e0c75881c',
            'partituras' => 'f0e4663ce8765376c631a52c50f113abec9118379aa0d9a1574d4ba34f05ff52',
            'museu' => 'f5f9844246ec87f7016038f227bb2213a2cb8c049365e4abf62153108a583dfe',
            'reservas' => '1dc21cedf5e34a8dedb7a2d48ed23ea9a46b993a9432ffa311baca62e7660665',
        ];
        $cases = FloraTraining::suite()->manifest['cases'];
        foreach ($stimuli as $name => $digest) {
            self::assertArrayHasKey($name, $cases);
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                self::assertArrayHasKey($cases[$name]['path'], $state['cards'], $name);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda']];
                self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), "Estímulo alterado em {$name} ({$variant}).");
            }
        }
    }

    public function test_a_pergunta_e_avaliada_com_entradas_fixas_e_detalhes_concorrentes(): void
    {
        $stimuli = [
            'umidade' => [3, 'a7fa23d865ca2752d44c821ea3f3a1f1fa4afada2852c98110653a7cdc284af5'],
            'umidade-definida' => [1, '60c0b76652c6257c3732236d73876aa4bb69bb8439b4393aef8fa4b3b7de1df2'],
            'umidade-adiada' => [1, 'ce1f8b615f1b3ad5d45ad3c321ef7efc68be2e718c56a45c1b962a8d1f9fb379'],
            'cobranca' => [2, '323924f00757aaefe11d5d0dc1c2e71456c6240ae29d622bc012a12c1079b238'],
            'etiqueta' => [1, '64282d0acd06f6544882ae987ff542f077c8936ba4ae2e64f10daa6621df93ff'],
            'transferencia' => [1, '780d40c6d925b1eebb62c4ef14846173353fff6c87c44923efb06987fa27e1a4'],
        ];
        $suite = FloraTraining::suite();
        foreach ($stimuli as $name => [$repeat, $digest]) {
            self::assertSame('next-question', $suite->manifest['cases'][$name]['check']);
            self::assertArrayHasKey('decisao-central', $suite->criteria("{$name}.{$repeat}"));
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                self::assertArrayHasKey('/cards/interaction.internationalization', $state['cards']);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda']];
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
            'sintese-ambiguidade' => ['open', 1, 'ccfd7591111b07fb517ac02492f9b167100d8445cb7acf681da26a903f7510a0'],
            'sintese-aberta' => ['open', 2, 'd61b40752664895221ada7c0f1dff4a0fa98954f3b2099c6834e07bf40c7e946'],
            'sintese-resolvida' => ['resolved', 1, 'bc2820f87e6412a0be3baf688a00e2ad994e274e64bed22f5aaeaff0645ae8b3'],
            'sintese-adiada' => ['deferred', 1, 'ae19b9507ce4bcb37a411e86c5e22b734d7c1c745db1746e75a9286bc28a0da8'],
            'sintese-retirada' => ['resolved', 1, 'a2f3fd55d46b32d47ad1bbaefb37201aa5bde903940860afc96a59dfc483cf75'],
            'sintese-transferencia' => ['deferred', 1, '7e4583b65f091c87901358feb8fc6876085055fd336f78c4adb258c684faff0a'],
        ];
        $suite = FloraTraining::suite();
        foreach ($stimuli as $name => [$status, $repeat, $digest]) {
            $case = $suite->manifest['cases'][$name];
            self::assertSame('synthesis', $case['check']);
            self::assertSame($status, $case['status']);
            self::assertSame('/cards/vision.value-proposition', $case['path']);
            self::assertGreaterThanOrEqual($repeat, $case['repeat']);
            foreach (['decisao-parcial', 'relato'] as $criterion) {
                self::assertArrayHasKey($criterion, $suite->criteria("{$name}.{$repeat}"));
            }
            foreach (['vigente', 'candidata'] as $variant) {
                $state = ReplanningTrial::start($name, $variant, []);
                $input = [$state['history'], $state['progress'], $state['scenario'], $state['agenda']];
                self::assertSame($digest, hash('sha256', json_encode($input, JSON_THROW_ON_ERROR)), $name);
            }
        }
    }

    public function test_preserva_os_criterios_e_as_repeticoes_da_primeira_revisao(): void
    {
        $minimum = [
            'expedicao-a' => ['interaction.channel-connectivity', 'open', 3, ['retomada-da-carga', 'conferencia-durante-queda']],
            'expedicao-b' => ['interaction.channel-connectivity', 'open', 3, ['retomada-apos-pausa', 'pausa-do-coletor']],
            'expedicao-c' => ['interaction.channel-connectivity', 'resolved', 3, ['retomada-nos-dois-canais', 'pausa-conjunta']],
            'festival' => ['users.primary-actors', 'open', 1, ['aprovacao-de-inscricoes', 'aprovacao-de-cancelamentos']],
            'grafica' => ['scope.functional-scope', 'resolved', 1, ['orcamento-minimo', 'extras-posteriores']],
            'acervo' => ['technology.resources', 'deferred', 1, ['origem-do-acervo', 'importacao-adiada']],
            'partituras' => ['vision.value-proposition', 'resolved', 1, ['aceite-manual']],
            'museu' => ['scope.functional-scope', 'resolved', 1, ['roteiro-em-texto', 'retirada-do-audio']],
            'reservas' => ['vision.value-proposition', 'open', 1, ['comprovante-da-reserva', 'nova-tentativa']],
        ];
        $suite = FloraTraining::suite();
        self::assertSame('mh-flora-sdd-discovery-briefing', $suite->manifest['specialist']);
        $slots = $suite->slots();
        $original = [];
        foreach ($minimum as $name => [$topic, $status, $repeat, $keys]) {
            self::assertSame($name, $slots["{$name}.{$repeat}"] ?? null, $name);
            $case = $suite->manifest['cases'][$name];
            self::assertSame('/cards/'.$topic, $case['path'], $name);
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
