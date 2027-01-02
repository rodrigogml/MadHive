<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionRequest;
use MadHive\KnowledgeLab\BriefingCards;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/BriefingCards.php';

final class FloraRoundContractTest extends TestCase
{
    private const CATALOG = __DIR__.'/../../../specialists';

    private const CARD = [
        'id' => 'users.primary-actors', 'title' => 'Atores', 'path' => '/cards/users.primary-actors',
        'intent' => 'Quem opera e quem decide?', 'dimension' => 'actors', 'requirement' => 'required',
    ];

    private const INPUT = [
        'history' => [['role' => 'client', 'text' => 'A equipe registra as pendências.']],
        'cards' => [self::CARD], 'progress' => [], 'focus' => null, 'offered' => [], 'context' => '{}',
    ];

    private const PARTIAL = [
        'path' => '/cards/users.primary-actors', 'status' => 'open', 'finding' => 'A equipe registra as pendências.',
        'quote' => 'A equipe registra as pendências.', 'gap' => 'Quem aprova a entrega?',
        'impact' => 'Falta identificar quem pode validar o produto.', 'promote' => false,
    ];

    private const OUTPUT = [
        'updates' => [self::PARTIAL], 'order' => ['/cards/users.primary-actors'],
        'clarification' => null, 'action' => 'continue', 'selected' => [], 'scenario' => null, 'urgency' => null,
        'coverageNote' => null,
    ];

    private const COVERAGE_NOTE = [
        'quote' => 'o responsável muda a cada plantão',
        'decision' => 'Quando a responsabilidade pelas pendências passa para o próximo plantão.',
        'reason' => 'Identificar quem opera e decide não esclarece a transferência das pendências abertas.',
        'impact' => 'A primeira entrega pode precisar registrar o aceite do plantão seguinte.',
        'candidates' => ['/cards/users.primary-actors'],
    ];

    private const URGENCY = [
        'path' => '/cards/users.primary-actors', 'turn' => 1, 'quote' => 'A equipe registra as pendências.',
        'impact' => 'O acesso na primeira entrega depende de saber se a equipe opera em conjunto.',
    ];

    private const PROBE = [
        'path' => '/cards/users.primary-actors', 'gap' => 'Quem acompanha uma pendência até o fim?',
        'impact' => 'Distinguir a responsabilidade de quem registra da de quem resolve.',
    ];

    private function request(array $inputs, string $work = 'plan-briefing-round'): ExecutionRequest
    {
        return new ExecutionRequest(
            workId: $work, specialistId: BriefingCards::SPECIALIST,
            workingDirectory: __DIR__, inputs: $inputs, allowedBlockTypes: ['text'],
        );
    }

    private function transport(array $outputs): SpecialistExecutor
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturn(new BackendResult(json_encode([
            'result' => ['status' => 'completed', 'outcome' => 'round_planned', 'outputs' => $outputs],
            'summary' => 'Cobertura reavaliada.',
        ], JSON_THROW_ON_ERROR)));

        return new SpecialistExecutor(self::CATALOG, $backend);
    }

    public function test_plano_preserva_a_resposta_parcial_e_a_lacuna_sem_abrir_uma_pausa(): void
    {
        $reply = $this->transport(self::OUTPUT)->run($this->request(self::INPUT));
        self::assertSame('round_planned', $reply->outcome);
        self::assertSame(self::PARTIAL, (array) $reply->outputs->updates[0]);
        self::assertSame(['/cards/users.primary-actors'], $reply->outputs->order);
        self::assertNull($reply->outputs->clarification);
        self::assertNull($reply->outputs->scenario);
        self::assertNull($reply->outputs->urgency);
        self::assertNull($reply->outputs->coverageNote);
        self::assertNull($reply->continuation);
    }

    #[TestWith([[]])]
    #[TestWith([['/cards/users.primary-actors']])]
    public function test_observacao_de_cobertura_independe_de_alteracoes_nas_decisoes(array $candidates): void
    {
        $input = ['history' => [['role' => 'client', 'text' => 'Na equipe, o responsável muda a cada plantão.']]] + self::INPUT;
        $note = ['candidates' => $candidates] + self::COVERAGE_NOTE;
        $output = ['coverageNote' => $note, 'updates' => []] + self::OUTPUT;
        $reply = $this->transport($output)->run($this->request($input));
        self::assertSame('round_planned', $reply->outcome);
        self::assertEquals($note, (array) $reply->outputs->coverageNote);
        self::assertSame([], $reply->outputs->updates);
        self::assertNull($reply->continuation);
    }

    public function test_observacao_aceita_tres_candidatos_entre_topicos_e_canais_ativos(): void
    {
        $cards = [
            self::CARD,
            [
                'id' => 'interaction.channels', 'title' => 'Múltiplos usuários',
                'path' => '/cards/interaction.channels',
                'dimension' => 'interfaces-channels', 'requirement' => 'required', 'intent' => 'Várias pessoas usam o painel?',
            ],
            [
                'id' => 'access.control', 'title' => 'Autenticação',
                'path' => '/cards/access.control',
                'dimension' => 'interfaces-channels', 'requirement' => 'required', 'intent' => 'É necessário se identificar?',
            ],
        ];
        $input = ['history' => [['role' => 'client', 'text' => 'No painel, o responsável muda a cada plantão.']], 'cards' => $cards] + self::INPUT;
        $note = ['candidates' => array_column($cards, 'path')] + self::COVERAGE_NOTE;
        $reply = $this->transport(['coverageNote' => $note, 'updates' => []] + self::OUTPUT)->run($this->request($input));
        self::assertSame($note['candidates'], $reply->outputs->coverageNote->candidates);
    }

    public function test_antecipacao_de_topico_global_conserva_fala_e_impacto(): void
    {
        $reply = $this->transport(['urgency' => self::URGENCY] + self::OUTPUT)->run($this->request(self::INPUT));
        self::assertSame(self::URGENCY, (array) $reply->outputs->urgency);
    }

    public function test_antecipacao_de_canal_nao_exige_alterar_a_decisao(): void
    {
        $path = '/cards/interaction.internationalization';
        $quote = 'As primeiras fichas já contêm textos em árabe.';
        $input = [
            'history' => [['role' => 'client', 'text' => $quote]],
            'cards' => [[
                'id' => 'interaction.internationalization', 'title' => 'Direção de leitura', 'path' => $path,
                'intent' => 'A consulta precisa exibir texto da direita para a esquerda?',
                'dimension' => 'interfaces-channels', 'requirement' => 'required',
            ]],
        ] + self::INPUT;
        $urgency = compact('path', 'quote') + ['turn' => 1, 'impact' => 'Afeta a leitura das fichas desde o primeiro acesso.'];
        $output = ['urgency' => $urgency, 'updates' => [], 'order' => [$path]] + self::OUTPUT;
        $reply = $this->transport($output)->run($this->request($input));
        self::assertEquals($urgency, (array) $reply->outputs->urgency);
        self::assertSame([], $reply->outputs->updates);
    }

    public function test_episodio_preserva_trechos_de_diferentes_falas_e_uma_sondagem_sem_alterar_decisoes(): void
    {
        $input = [
            'history' => [
                ...self::INPUT['history'],
                ['role' => 'discovery', 'text' => 'Pode contar o que acontece em um reparo?'],
                ['role' => 'client', 'text' => 'Quando chega um pedido, eu abro uma ficha. Se faltar peça, hoje ela se perde. Quero poder acompanhar até a entrega.'],
            ],
            'progress' => [self::PARTIAL], 'focus' => '/cards/users.primary-actors',
        ] + self::INPUT;
        $scenario = [
            'steps' => [
                ['kind' => 'trigger', 'turn' => 3, 'quote' => 'Quando chega um pedido'],
                ['kind' => 'actor', 'turn' => 1, 'quote' => 'A equipe'],
                ['kind' => 'action', 'turn' => 3, 'quote' => 'eu abro uma ficha'],
                ['kind' => 'exception', 'turn' => 3, 'quote' => 'Se faltar peça, hoje ela se perde.'],
                ['kind' => 'outcome', 'turn' => 3, 'quote' => 'Quero poder acompanhar até a entrega.'],
            ],
            'probe' => self::PROBE,
        ];
        $reply = $this->transport(['updates' => [], 'scenario' => $scenario] + self::OUTPUT)->run($this->request($input));
        self::assertSame([], $reply->outputs->updates);
        self::assertEquals($scenario, json_decode(json_encode($reply->outputs->scenario, JSON_THROW_ON_ERROR), true));
    }

    public function test_um_unico_trecho_sem_sondagem_basta_quando_o_cliente_ainda_nao_contou_o_desfecho(): void
    {
        $step = ['kind' => 'action', 'turn' => 1, 'quote' => self::INPUT['history'][0]['text']];
        $output = ['scenario' => ['steps' => [$step], 'probe' => null]] + self::OUTPUT;
        $reply = $this->transport($output)->run($this->request(self::INPUT));
        self::assertSame($step, (array) $reply->outputs->scenario->steps[0]);
        self::assertNull($reply->outputs->scenario->probe);
    }

    public function test_pode_sugerir_um_exemplo_quando_ainda_nao_ha_episodio(): void
    {
        $input = ['history' => [['role' => 'client', 'text' => 'Quero um sistema de pendências.']]] + self::INPUT;
        $output = ['updates' => [], 'scenario' => ['steps' => [], 'probe' => self::PROBE]] + self::OUTPUT;
        $reply = $this->transport($output)->run($this->request($input));
        self::assertSame([], $reply->outputs->scenario->steps);
        self::assertSame(self::PROBE, (array) $reply->outputs->scenario->probe);
    }

    #[TestWith(['scenario'])]
    #[TestWith(['urgency'])]
    #[TestWith(['coverageNote'])]
    public function test_conferencia_exige_campos_explicitos_mesmo_sem_alteracoes(string $field): void
    {
        $output = ['updates' => [], 'order' => []] + self::OUTPUT;
        unset($output[$field]);
        $this->expectException(OutputValidationError::class);
        $this->transport($output)->run($this->request(['context' => '{"signal":"check"}'] + self::INPUT));
    }

    public function test_selecao_de_detalhe_preferencial_nao_exige_nova_decisao(): void
    {
        $path = '/cards/operation.growth';
        $input = [
            'history' => [
                ...self::INPUT['history'],
                ['role' => 'discovery', 'text' => 'Quer detalhar a evolução ou concluir?'],
                ['role' => 'client', 'text' => 'Podemos falar da evolução.'],
            ],
            'focus' => '@offer', 'offered' => [$path], 'progress' => [['path' => $path, 'status' => 'open']],
            'cards' => [[
                'id' => 'operation.growth', 'title' => 'Evolução', 'path' => $path, 'requirement' => 'preferred',
                'dimension' => 'outlook', 'intent' => 'Que mudanças você prevê?',
            ]],
        ] + self::INPUT;
        $output = ['updates' => [], 'order' => [$path], 'action' => 'select', 'selected' => [$path]] + self::OUTPUT;
        $reply = $this->transport($output)->run($this->request($input));
        self::assertSame([], $reply->outputs->updates);
        self::assertSame('select', $reply->outputs->action);
        self::assertSame([$path], $reply->outputs->selected);
    }

    public static function invalidInputs(): iterable
    {
        yield 'sem fala' => [['history' => []]];
        yield 'memória do cliente' => [['memory' => ['ficha privada']]];
        yield 'autor desconhecido' => [['history' => [['role' => 'hexa', 'text' => 'Hipótese.']]]];
        yield 'cartão sem dimensão' => [['cards' => [['dimension' => null] + self::CARD]]];
        yield 'critério inválido' => [['cards' => [['requirement' => 'optional'] + self::CARD]]];
        yield 'foco inválido' => [['focus' => 'users.primary-actors']];
        yield 'destino ausente' => [['progress' => [['status' => 'open']]]];
        yield 'oferta repetida' => [['offered' => ['/cards/users.primary-actors', '/cards/users.primary-actors']]];
        yield 'contexto nulo' => [['context' => null]];
    }

    #[DataProvider('invalidInputs')]
    public function test_entrada_invalida_interrompe_antes_do_transporte(array $override): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::never())->method('run');
        $this->expectException(InputValidationError::class);
        (new SpecialistExecutor(self::CATALOG, $backend))->run($this->request($override + self::INPUT));
    }

    public static function invalidOutputs(): iterable
    {
        yield 'tentativa de revisão' => [['changes' => []]];
        yield 'ação inválida' => [['action' => 'save']];
        yield 'alvo de esclarecimento inválido' => [['clarification' => 'actors']];
        yield 'seleção nula' => [['selected' => null]];
        yield 'citação vazia' => [['updates' => [['quote' => ' '] + self::PARTIAL]]];
        yield 'status de artefato' => [['updates' => [['status' => 'confirmed'] + self::PARTIAL]]];
        yield 'promoção textual' => [['updates' => [['promote' => 'false'] + self::PARTIAL]]];
        yield 'campo obrigatório ausente' => [['updates' => [array_diff_key(self::PARTIAL, ['impact' => true])]]];
        foreach (array_keys(self::COVERAGE_NOTE) as $field) {
            yield "observação sem {$field}" => [['coverageNote' => array_diff_key(self::COVERAGE_NOTE, [$field => true])]];
        }
        foreach (['quote', 'decision', 'reason', 'impact'] as $field) {
            foreach (['nulo' => null, 'em branco' => ' ', 'longo' => str_repeat('á', 401)] as $case => $value) {
                yield "observação com {$field} {$case}" => [['coverageNote' => [$field => $value] + self::COVERAGE_NOTE]];
            }
        }
        foreach ([
            'campo adicional' => ['turn' => 1],
            'lista nula' => ['candidates' => null],
            'identificador em vez de caminho' => ['candidates' => ['users.primary-actors']],
            'caminho incompleto' => ['candidates' => ['/cards/foo/bar']],
            'quatro candidatos' => ['candidates' => ['/cards/users.primary-actors', '/cards/vision.value-proposition', '/cards/vision.project-purpose', '/cards/constraints.operating-cost']],
        ] as $case => $override) {
            yield "observação com {$case}" => [['coverageNote' => $override + self::COVERAGE_NOTE]];
        }
        yield 'múltiplas antecipações' => [['urgency' => [self::URGENCY, self::URGENCY]]];
        foreach (array_keys(self::URGENCY) as $field) {
            yield "antecipação sem {$field}" => [['urgency' => array_diff_key(self::URGENCY, [$field => true])]];
        }
        foreach ([
            'alvo fora dos cartões' => ['path' => '/projects/actors'],
            'tópico aninhado' => ['path' => '/cards/users.primary-actors/nested'],
            'canal incompleto' => ['path' => '/cards/foo/bar'],
            'canal sem identificador' => ['path' => '/cards/'],
            'escape inválido' => ['path' => '/cards/app~x'],
            'posição zero' => ['turn' => 0],
            'posição fracionada' => ['turn' => 1.5],
            'citação vazia' => ['quote' => ' '],
            'citação nula' => ['quote' => null],
            'impacto vazio' => ['impact' => ''],
            'promoção indevida' => ['promote' => true],
        ] as $case => $override) {
            yield "antecipação com {$case}" => [['urgency' => $override + self::URGENCY]];
        }
        yield 'episódio sem sondagem explícita' => [['scenario' => ['steps' => []]]];
        yield 'sondagem sem retrato' => [['scenario' => ['probe' => self::PROBE]]];
        yield 'alteração de decisões dentro do episódio' => [['scenario' => ['steps' => [], 'probe' => null, 'updates' => []]]];
        $step = ['kind' => 'actor', 'turn' => 1, 'quote' => 'A equipe'];
        foreach ([
            'tipo inválido' => ['kind' => 'decision'],
            'posição zero' => ['turn' => 0],
            'posição fracionada' => ['turn' => 1.5],
            'citação em branco' => ['quote' => ' '],
            'citação nula' => ['quote' => null],
            'metadado adicional' => ['status' => 'resolved'],
        ] as $case => $override) {
            yield $case => [['scenario' => ['steps' => [$override + $step], 'probe' => null]]];
        }
        foreach ([
            'alvo de canal' => ['path' => '/cards/test..x'],
            'alvo aninhado' => ['path' => '/cards/users.primary-actors/detail'],
            'alvo inválido' => ['path' => '/cards/actor~s'],
            'lacuna vazia' => ['gap' => ''],
            'impacto vazio' => ['impact' => ' '],
            'promoção em sondagem' => ['promote' => true],
        ] as $case => $override) {
            yield $case => [['scenario' => ['steps' => [], 'probe' => $override + self::PROBE]]];
        }
    }

    #[DataProvider('invalidOutputs')]
    public function test_saida_incompativel_com_o_plano(array $override): void
    {
        $this->expectException(OutputValidationError::class);
        $this->transport($override + self::OUTPUT)->run($this->request(self::INPUT));
    }

    public function test_plano_interno_nao_pode_encerrar_o_trabalho_de_entrevista(): void
    {
        $request = $this->request([
            'request' => 'Rever os atores.', 'project' => 'Recepção', 'revision' => str_repeat('a', 64),
            'reference' => null, 'cards' => [], 'scope' => 'Primeira entrega.',
        ], 'discovery-briefing');
        $this->expectException(OutputValidationError::class);
        $this->transport(self::OUTPUT)->run($request);
    }
}
