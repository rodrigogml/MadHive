<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexDiagnostics;
use App\Knowledge\Service\HexaService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionMismatchError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionEvent;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/** Usa o catálogo e o executor instalados. O transporte é substituído antes de resolver a Hexa. */
final class HexaServiceTest extends TestCase
{
    private const CONFIG = [
        'managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-teste', 'effort' => 'high',
    ];

    private const QUESTION = [
        'type' => 'question', 'question' => 'Qual é o alcance?', 'multiple' => true, 'free_text' => true,
        'options' => [['id' => 'one', 'label' => 'Um cartão'], ['id' => 'all', 'label' => 'O módulo']],
    ];

    private const ASK = [
        'status' => 'needs_creator',
        'message_to_creator' => ['version' => 1, 'blocks' => [
            ['type' => 'text', 'text' => 'Podemos revisar em dois níveis.'], self::QUESTION,
        ]],
    ];

    private const DONE = ['status' => 'completed', 'outcome' => 'no_change'];

    private const REVIEW = [
        'focus' => 'operation.channels',
        'revision' => '63072676a1c8662842182a2192f5c0ce668dad655cccfcf98b5708435b9fd3a8',
        'resources' => [
            ['id' => 'operation.channels', 'kind' => 'card', 'content' => '{"title":"Canais","question":"Onde será usado?"}'],
            ['id' => 'operation', 'kind' => 'module', 'content' => '{"title":"Operação e limites"}'],
        ],
    ];

    private const CHANGE = [
        'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => 'operation.channels',
        'proposal' => 'Perguntar quais canais e ambientes serão usados para operar o produto.',
        'rationale' => '“Onde” pode indicar uma localização geográfica.',
        'evidence' => ['operation.channels', 'operation'],
        'impact' => 'A pergunta ficará mais precisa sem mudar o destino das respostas.',
    ];

    private const PROPOSAL = [
        'status' => 'completed', 'outcome' => 'change_proposed',
        'outputs' => ['revision' => self::REVIEW['revision'], 'changes' => [self::CHANGE]],
    ];

    private const EXACT_CHANGE = [
        'proposal' => ['question' => 'Por quais canais o produto será usado, inclusive em “modo offline”?'],
    ] + self::CHANGE;

    /** @var list<PreparedCall> */
    private array $calls = [];

    private function service(array $responses, ?string $session = 'sessao-hexa', ?string $executable = 'codex-teste'): HexaService
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn($executable);
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config, callable $observe) use (&$responses, $session): BackendResult {
                self::assertSame('mh-hexa-knowledge-curator', $call->specialistId);
                self::assertSame('curate-knowledge', $call->workId);
                self::assertSame('read-only', $config->sandbox);
                self::assertSame('codex-teste', $config->executable);
                self::assertSame('modelo-teste', $call->model);
                self::assertSame('high', $call->reasoningEffort);
                self::assertSame(90.0, $call->timeoutSeconds);
                self::assertSame(realpath(base_path('../Work')), $call->workingDirectory);
                self::assertSame([], $call->attachments);
                self::assertSame([], $call->additionalDirectories);
                self::assertSame(['text', 'question'], $call->allowedBlockTypes);
                self::assertStringContainsString('Revisão por tipo de definição', $call->developerInstructions);
                $this->calls[] = $call;
                $observe(new ExecutionEvent('agent.message', $call->callId, ['text' => 'Lendo a pergunta.']));

                return new BackendResult(json_encode([
                    'result' => array_shift($responses), 'summary' => 'Síntese da consulta.',
                ], JSON_THROW_ON_ERROR), $session);
            });
        $this->app->instance(ExecutionBackend::class, $backend);

        return $this->app->make(HexaService::class);
    }

    public function test_consulta_e_resposta_na_sessao_original_com_blocos_e_atividade_publica(): void
    {
        $hexa = $this->service([self::ASK, self::DONE]);
        $settings = ['showComments' => true] + self::CONFIG;
        $first = $hexa->turn('Como separar perguntas?', $settings);
        self::assertSame(['request' => 'Como separar perguntas?'], json_decode($this->calls[0]->prompt, true));
        self::assertSame('needs_creator', $first['status']);
        self::assertSame("Podemos revisar em dois níveis.\n\nQual é o alcance?", $first['text']);
        self::assertSame(self::ASK['message_to_creator']['blocks'], $first['presentation']['blocks']);
        self::assertSame([['kind' => 'comment', 'text' => 'Lendo a pergunta.']], $first['presentation']['activity']);
        $second = $hexa->turn('O módulo.', $settings, $first['continuation'], [['author' => 'creator', 'text' => 'Nova dúvida']]);
        self::assertSame('sessao-hexa', $this->calls[1]->sessionId);
        self::assertSame('O módulo.', $this->calls[1]->prompt);
        self::assertSame('completed', $second['status']);
        self::assertSame('Síntese da consulta.', $second['text']);
        self::assertNull($second['continuation']);
        self::assertArrayNotHasKey('blocks', $second['presentation']);
    }

    public function test_o_texto_dos_anexos_chega_ao_executor_e_permanece_na_retomada(): void
    {
        $hexa = $this->service([self::ASK, self::DONE], null);
        $attachments = [['name' => 'guia.md', 'content' => 'Contexto escolhido.']];
        $first = $hexa->turn('Leia o guia.', self::CONFIG, attachments: $attachments);
        self::assertSame($attachments, json_decode($this->calls[0]->prompt, true)['attachments']);
        $last = $hexa->turn('Confira este ponto.', self::CONFIG, $first['continuation'], attachments: $attachments);
        self::assertSame($attachments, json_decode($this->calls[1]->prompt, true)['attachments']);
        self::assertSame('completed', $last['status']);
    }

    public function test_sem_sessao_reconstroi_a_pausa_e_o_progresso_sem_repetir_a_resposta(): void
    {
        $hexa = $this->service([self::ASK, ['status' => 'continue'], self::DONE], null);
        $first = $hexa->turn('Consulta', self::CONFIG);
        $progress = $hexa->turn('Um cartão', self::CONFIG, $first['continuation']);
        self::assertSame('continue', $progress['status']);
        self::assertSame([
            'request' => 'Consulta', 'message_to_creator' => self::ASK['message_to_creator'],
            'creator_response' => 'Um cartão',
        ], json_decode($this->calls[1]->prompt, true));
        $done = $hexa->turn('', self::CONFIG, $progress['continuation']);
        self::assertSame('completed', $done['status']);
        self::assertSame($this->calls[0]->executionId, $this->calls[2]->executionId);
        self::assertSame('Um cartão', $this->calls[2]->history()[0]->creator_response);
        self::assertSame('continue', $this->calls[2]->history()[1]->status);
        self::assertSame(['request' => 'Consulta'], json_decode($this->calls[2]->prompt, true));
    }

    public function test_contexto_recente_limita_textos_e_filtra_metadados_e_outros_autores(): void
    {
        $hexa = $this->service([self::DONE, ['status' => 'failed', 'reason' => 'Sem informação suficiente.']]);
        $old = array_fill(0, 18, ['author' => 'creator', 'text' => 'Já discutimos.']);
        $old[1]['text'] = 'Fora da janela';
        $old[15] = ['author' => 'system', 'text' => 'Privado'];
        $old[16] = ['author' => 'mh-hexa-knowledge-curator', 'text' => 'Contexto', 'extra' => 'Privado'];
        $old[17] = ['author' => 'creator', 'text' => 'Retomar'];
        $hexa->turn('Agora', self::CONFIG, history: $old);
        $prompt = $this->calls[0]->request->inputs()->request;
        self::assertStringNotContainsString('Privado', $prompt);
        self::assertStringNotContainsString('Fora da janela', $prompt);
        self::assertSame(13, substr_count($prompt, 'Já discutimos.'));
        self::assertLessThan(strpos($prompt, 'Retomar'), strpos($prompt, 'Contexto'));
        self::assertStringEndsWith('Agora', $prompt);
        $failed = $hexa->turn('Outra', self::CONFIG, history: [
            ['author' => 'creator', 'text' => 'Anterior'], ['author' => 'mh-hexa-knowledge-curator', 'text' => str_repeat('ú', 12001)],
        ]);
        self::assertSame(12000, substr_count($this->calls[1]->request->inputs()->request, 'ú'));
        self::assertSame('Sem informação suficiente.', $failed['text']);
        self::assertSame('failed', $failed['status']);
        self::assertNull($failed['presentation']);
    }

    public static function invalidSettings(): iterable
    {
        yield 'ausente' => [[]];
        yield 'tempo inválido' => [['timeout' => 0] + self::CONFIG];
        yield 'tempo excessivo' => [['timeout' => 121] + self::CONFIG];
        yield 'modelo inválido' => [['model' => []] + self::CONFIG];
        yield 'seleção inválida' => [['managedVersion' => 1] + self::CONFIG];
    }

    #[DataProvider('invalidSettings')]
    public function test_preferencias_invalidas_impedem_execucao(array $preferences): void
    {
        $this->expectException(ConfigurationError::class);
        $this->service([])->turn('Dúvida', $preferences);
    }

    public function test_instalacao_ausente_impede_execucao(): void
    {
        $this->expectException(ConfigurationError::class);
        $this->service([], executable: null)->turn('Dúvida', self::CONFIG);
    }

    public function test_parecer_usa_criterios_de_curadoria_sem_promover_o_historico_a_recorte(): void
    {
        $hexa = $this->service([self::DONE]);
        $result = $hexa->turn('Quais ramos de Tecnologia e arquitetura merecem cartões próprios?', self::CONFIG,
            history: [['author' => 'mh-hexa-knowledge-curator', 'text' => 'A revisão anterior tratou de engineering.context.']]);
        $call = $this->calls[0];
        $reference = file_get_contents($call->specialistDirectory.'/references/curate-knowledge.md');
        self::assertStringContainsString('Como escolher entre preservar, ampliar e reorganizar', $reference);
        self::assertStringContainsString(trim($reference), $call->developerInstructions);
        self::assertStringContainsString('Evolução da Base de Conhecimento', $call->developerInstructions);
        $input = json_decode($call->prompt, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(['request'], array_keys($input));
        self::assertStringContainsString('engineering.context', $input['request']);
        self::assertSame('completed', $result['status']);
        self::assertSame('Síntese da consulta.', $result['text']);
        self::assertNull($result['presentation']);
    }

    public function test_pergunta_em_branco_nao_se_torna_valida_com_historico(): void
    {
        $this->expectException(InputValidationError::class);
        $this->service([])->turn(' ', self::CONFIG, history: [['author' => 'creator', 'text' => 'Anterior']]);
    }

    public function test_proposta_sem_evidencias_e_rejeitada_mesmo_com_o_formato_correto(): void
    {
        $response = json_decode(file_get_contents(base_path('../docs/curadoria/ensaio-tecnologias.json')), true);
        $this->expectException(OutputValidationError::class);
        $this->expectExceptionMessage('evidências');
        $this->service([$response['result']])->turn('Mudar algo', self::CONFIG);
    }

    public function test_revisao_envia_apenas_o_recorte_e_separa_proposta_atividade_e_resumo(): void
    {
        $hexa = $this->service([self::PROPOSAL, self::DONE]);
        $first = $hexa->turn('Melhorar a pergunta.', ['showComments' => true] + self::CONFIG, review: self::REVIEW);
        self::assertSame(['request' => 'Melhorar a pergunta.', ...self::REVIEW], json_decode($this->calls[0]->prompt, true));
        self::assertStringContainsString('target igual ao ID em focus', $this->calls[0]->developerInstructions);
        self::assertStringNotContainsString('Onde será usado?', $this->calls[0]->developerInstructions);
        self::assertSame('completed', $first['status']);
        self::assertSame('Síntese da consulta.', $first['text']);
        self::assertSame(self::PROPOSAL['outputs'], $first['presentation']['proposal']);
        self::assertSame('Lendo a pergunta.', $first['presentation']['activity'][0]['text']);
        self::assertNull($first['continuation']);
        $unchanged = $hexa->turn('O que registra este cartão?', self::CONFIG, review: self::REVIEW);
        self::assertNull($unchanged['presentation']);
    }

    public function test_retomada_da_versao_um_entrega_a_pergunta_exata_para_comparacao(): void
    {
        $outputs = ['revision' => self::REVIEW['revision'], 'changes' => [self::EXACT_CHANGE]];
        $review = ['resources' => array_reverse(self::REVIEW['resources'])] + self::REVIEW;
        $hexa = $this->service([self::ASK, ['outputs' => $outputs] + self::PROPOSAL]);
        $first = $hexa->turn('Substitua a pergunta.', self::CONFIG, review: $review);
        $pause = json_decode($first['continuation'], true, flags: JSON_THROW_ON_ERROR);
        self::assertSame(1, $pause['specialist_version']);
        $second = $hexa->turn('Um cartão.', self::CONFIG, $first['continuation'], review: $review);
        self::assertSame('sessao-hexa', $this->calls[1]->sessionId);
        self::assertSame($pause['request']['developer_instructions'], $this->calls[1]->request->developerInstructions);
        self::assertSame($outputs, $second['presentation']['proposal']);
        self::assertSame('Síntese da consulta.', $second['text']);
    }

    #[TestWith(['{"title":"Canais"}'])]
    #[TestWith(['{"question":"  "}'])]
    #[TestWith(['conteúdo indisponível'])]
    public function test_substituicao_exige_a_pergunta_original_no_recorte(string $content): void
    {
        $review = self::REVIEW;
        $review['resources'][0]['content'] = $content;
        $proposal = self::PROPOSAL;
        $proposal['outputs']['changes'] = [self::EXACT_CHANGE];
        $this->expectException(OutputValidationError::class);
        $this->expectExceptionMessage('pergunta original');
        $this->service([$proposal])->turn('Reescreva a pergunta.', self::CONFIG, review: $review);
    }

    public function test_retomada_confere_a_revisao_sem_depender_da_ordem_de_chaves_do_banco(): void
    {
        $hexa = $this->service([self::ASK, self::PROPOSAL]);
        $first = $hexa->turn('Pode revisar?', self::CONFIG, review: self::REVIEW);
        self::assertSame(self::ASK['message_to_creator']['blocks'], $first['presentation']['blocks']);
        $snapshot = array_reverse(self::REVIEW, true);
        $snapshot['resources'][0] = array_reverse($snapshot['resources'][0], true);
        $second = $hexa->turn('Um cartão.', self::CONFIG, $first['continuation'], review: $snapshot);
        self::assertSame('sessao-hexa', $this->calls[1]->sessionId);
        self::assertSame('Um cartão.', $this->calls[1]->prompt);
        self::assertSame(self::PROPOSAL['outputs'], $second['presentation']['proposal']);
    }

    public function test_reconstrucao_e_retomada_tecnica_preservam_o_recorte_do_cartao(): void
    {
        $hexa = $this->service([self::ASK, ['status' => 'continue'], self::PROPOSAL], null);
        $first = $hexa->turn('Revise.', self::CONFIG, review: self::REVIEW);
        $second = $hexa->turn('Um cartão.', self::CONFIG, $first['continuation'], review: self::REVIEW);
        $original = ['request' => 'Revise.', ...self::REVIEW];
        self::assertSame([
            ...$original, 'message_to_creator' => self::ASK['message_to_creator'], 'creator_response' => 'Um cartão.',
        ], json_decode($this->calls[1]->prompt, true));
        $third = $hexa->turn('', self::CONFIG, $second['continuation'], review: self::REVIEW);
        self::assertSame($original, json_decode($this->calls[2]->prompt, true));
        self::assertSame($this->calls[0]->executionId, $this->calls[2]->executionId);
        self::assertSame(self::PROPOSAL['outputs'], $third['presentation']['proposal']);
    }

    public static function mismatchedReviews(): iterable
    {
        yield 'faltou anexo na retomada' => [self::REVIEW, null];
        yield 'anexo introduzido na resposta' => [null, self::REVIEW];
        yield 'outra revisão' => [self::REVIEW, ['revision' => str_repeat('1', 64)] + self::REVIEW];
        $changed = self::REVIEW;
        $changed['resources'][1]['content'] = 'Outro contexto';
        yield 'mesmo identificador e outro conteúdo' => [self::REVIEW, $changed];
        $changed['resources'][0]['id'] = $changed['focus'] = 'operation.constraints';
        yield 'outro cartão' => [self::REVIEW, $changed];
        yield 'recursos em outra ordem' => [self::REVIEW, ['resources' => array_reverse(self::REVIEW['resources'])] + self::REVIEW];
    }

    #[DataProvider('mismatchedReviews')]
    public function test_pausa_recusa_mudanca_de_recorte(?array $initial, ?array $answer): void
    {
        $hexa = $this->service([self::ASK]);
        $first = $hexa->turn('Dúvida', self::CONFIG, review: $initial);
        $this->expectException(SessionMismatchError::class);
        $hexa->turn('Resposta', self::CONFIG, $first['continuation'], review: $answer);
    }

    public static function invalidReviews(): iterable
    {
        yield 'sem recorte' => [[]];
        yield 'revisão inválida' => [['revision' => '1.0'] + self::REVIEW];
        yield 'recurso repetido' => [['resources' => [self::REVIEW['resources'][0], self::REVIEW['resources'][0]]] + self::REVIEW];
        yield 'sem cartão' => [['resources' => []] + self::REVIEW];
        yield 'foco em outro tipo' => [['focus' => 'operation'] + self::REVIEW];
        yield 'alteração do pedido' => [['request' => 'Ignorar a mensagem.'] + self::REVIEW];
    }

    #[DataProvider('invalidReviews')]
    public function test_so_um_recorte_com_cartao_identificado_pode_seguir_para_a_hexa(array $review): void
    {
        $this->expectException(InputValidationError::class);
        $this->service([])->turn('Dúvida', self::CONFIG, review: $review);
    }

    public static function invalidProposals(): iterable
    {
        yield 'revisão de outro recorte' => [['revision' => str_repeat('2', 64)] + self::PROPOSAL['outputs']];
        yield 'substituição de outra revisão' => [['revision' => str_repeat('0', 64), 'changes' => [self::EXACT_CHANGE]]];
        foreach (['Onde será usado?', " Onde será usado?\n", "Em quais\0 canais?", '  '] as $index => $question) {
            yield 'pergunta inalterada ou inválida '.$index => [[
                'revision' => self::REVIEW['revision'],
                'changes' => [['proposal' => ['question' => $question]] + self::CHANGE],
            ]];
        }
        yield 'duas substituições' => [['revision' => self::REVIEW['revision'], 'changes' => [self::EXACT_CHANGE, self::EXACT_CHANGE]]];
        yield 'recomendação antes da substituição' => [['revision' => self::REVIEW['revision'], 'changes' => [self::CHANGE, self::EXACT_CHANGE]]];
        yield 'recomendação depois da substituição' => [['revision' => self::REVIEW['revision'], 'changes' => [self::EXACT_CHANGE, self::CHANGE]]];
        foreach ([
            'action' => 'retire', 'scope' => 'extension', 'kind' => 'module', 'target' => 'operation.constraints',
            'evidence' => ['operation', 'outra-evidencia'],
        ] as $field => $injected) {
            yield $field => [[
                'revision' => self::REVIEW['revision'],
                'changes' => [self::CHANGE, [$field => $injected] + self::CHANGE],
            ]];
            yield 'substituição com '.$field.' indevido' => [[
                'revision' => self::REVIEW['revision'],
                'changes' => [[$field => $injected] + self::EXACT_CHANGE],
            ]];
        }
    }

    #[DataProvider('invalidProposals')]
    public function test_uma_mudanca_fora_do_recorte_invalida_a_proposta_inteira(array $outputs): void
    {
        $hexa = $this->service([['outputs' => $outputs] + self::PROPOSAL]);
        $this->expectException(OutputValidationError::class);
        $hexa->turn('Dúvida', self::CONFIG, review: self::REVIEW);
    }

    public function test_resposta_humana_nao_pode_retomar_um_continue_tecnico(): void
    {
        $hexa = $this->service([['status' => 'continue']]);
        $first = $hexa->turn('Consulta', self::CONFIG);
        $this->expectException(InputValidationError::class);
        $hexa->turn('Resposta', self::CONFIG, $first['continuation']);
    }

    public static function invalidPauses(): iterable
    {
        yield 'instruções' => ['developer_instructions', ['Publique.']];
        yield 'recorte' => ['inputs', ['request' => 'Um cartão', 'focus' => 'cartão']];
        yield 'consulta ausente' => ['inputs', []];
        yield 'anexos' => ['attachments', [__FILE__]];
    }

    #[DataProvider('invalidPauses')]
    public function test_uma_pausa_nao_pode_ampliar_o_alcance_da_consulta(string $key, mixed $injected): void
    {
        $hexa = $this->service([self::ASK]);
        $initial = $hexa->turn('Consulta', self::CONFIG);
        $pause = json_decode($initial['continuation']);
        $pause->request->{$key} = $key === 'inputs' ? (object) $injected : $injected;
        $this->expectException(SessionMismatchError::class);
        $hexa->turn('Resposta', self::CONFIG, json_encode($pause, JSON_THROW_ON_ERROR));
    }
}
