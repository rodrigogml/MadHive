<?php

declare(strict_types=1);

namespace Tests\Unit;

use BigHeads\Executor\BackendResult;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutorConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\HexaBriefing;

final class HexaContractTest extends TestCase
{
    private const CATALOG = __DIR__.'/../../../specialists';

    private function executor(?ExecutionBackend $backend = null): BigHeadsExecutor
    {
        return new BigHeadsExecutor(new ExecutorConfig(
            catalogPaths: [self::CATALOG],
            supportedBlockTypes: ['text', 'question'],
            sandbox: 'read-only',
            skipGitRepoCheck: true,
        ), $backend);
    }

    public function test_corporate_question_needs_no_project_or_card(): void
    {
        $call = $this->executor()->prepare(HexaBriefing::request(['request' => 'Quando vale dividir um cartão?']));
        self::assertSame('mh-hexa-knowledge-curator', $call->specialistId);
        self::assertSame('Hexa', $call->specialistName);
        self::assertSame(realpath(__DIR__.'/../../../Work'), $call->workingDirectory);
        self::assertSame(['text', 'question'], $call->allowedBlockTypes);
        self::assertStringContainsString('Assuma o papel do especialista Hexa (mh-hexa-knowledge-curator).', $call->developerInstructions);
        self::assertStringContainsString('Revisão por tipo de definição', $call->developerInstructions);
        self::assertSame(['request' => 'Quando vale dividir um cartão?'], json_decode($call->prompt, true));
        [$width, $height, $type] = getimagesize($call->specialistDirectory.'/profile.png');
        self::assertSame([300, 300, IMAGETYPE_PNG], [$width, $height, $type]);

        foreach ([
            ['status' => 'completed', 'outcome' => 'no_change'],
            ['status' => 'continue'],
            ['status' => 'failed', 'reason' => 'Recurso indisponível e sem canal de retomada.'],
            ['status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => [
                ['type' => 'text', 'text' => 'Que decisão o cartão deve esclarecer?'],
            ]]],
        ] as $result) {
            $response = $call->validate(json_encode(['result' => $result, 'summary' => 'Ensaio da Hexa.'], JSON_THROW_ON_ERROR));
            self::assertSame($result['status'], $response->result->status);
        }
    }

    public static function invalidInputs(): iterable
    {
        yield 'pedido ausente' => [[]];
        yield 'pedido nulo' => [['request' => null]];
        yield 'pedido vazio' => [['request' => '  ']];
        yield 'seleção sem recursos' => [['request' => 'Revisar', 'focus' => 'technology.resources']];
        yield 'recorte vazio' => [['request' => 'Revisar', 'revision' => 'v1', 'resources' => []]];
        yield 'recorte sem revisão' => [['request' => 'Revisar', 'resources' => [
            ['id' => 'technology.resources', 'kind' => 'card', 'content' => 'Tecnologia'],
        ]]];
        yield 'ordem de escrita' => [['request' => 'Revisar', 'write' => true]];
        yield 'resposta fora da retomada' => [['request' => 'Revisar', 'creator_response' => 'Sim']];
    }

    #[DataProvider('invalidInputs')]
    public function test_rejects_invalid_request_before_transport(array $inputs): void
    {
        $this->expectException(InputValidationError::class);
        $this->executor()->prepare(HexaBriefing::request($inputs));
    }

    private function question(): array
    {
        return ['version' => 1, 'blocks' => [
            ['type' => 'text', 'text' => 'Falta esclarecer em quais grupos o cartão deve aparecer.'],
            ['type' => 'question', 'question' => 'Qual é o alcance pretendido?', 'multiple' => false, 'free_text' => true,
                'options' => [['id' => 'local', 'label' => 'Somente MadHive'], ['id' => 'general', 'label' => 'Toda a empresa']]],
        ]];
    }

    public function test_resuming_keeps_the_snapshot_and_original_blocks_when_the_channel_changes(): void
    {
        $inputs = HexaBriefing::inputs();
        $message = $this->question();
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::once())->method('run')->willReturn(new BackendResult(json_encode([
            'result' => ['status' => 'needs_creator', 'message_to_creator' => $message],
            'summary' => 'Falta definir o alcance.',
        ], JSON_THROW_ON_ERROR), 'hexa-session'));
        $executor = $this->executor($backend);
        $response = $executor->execute(HexaBriefing::request($inputs));
        self::assertNotNull($response->continuation);
        $pause = ExecutionContinuation::fromJson($response->continuation->toJson());
        $answer = 'Somente MadHive. Preserve as decisões de outros produtos.';
        $resumed = $executor->prepareResume($pause, creatorResponse: $answer);
        self::assertSame('hexa-session', $resumed->sessionId);
        self::assertSame($answer, $resumed->prompt);

        $rebuilt = $executor->prepareResume($pause, creatorResponse: $answer, reconstruct: true, allowedBlockTypes: ['text']);
        self::assertNull($rebuilt->sessionId);
        self::assertSame(['text'], $rebuilt->allowedBlockTypes);
        $data = json_decode($rebuilt->prompt, true, flags: JSON_THROW_ON_ERROR);
        self::assertSame($inputs['revision'], $data['revision']);
        self::assertSame($message, $data['message_to_creator']);
        self::assertSame($answer, $data['creator_response']);
        self::assertSame($inputs['revision'], hash('sha256', json_encode($data['resources'], JSON_THROW_ON_ERROR)));

        $this->expectException(OutputValidationError::class);
        $rebuilt->validate(json_encode([
            'result' => ['status' => 'needs_creator', 'message_to_creator' => $message],
            'summary' => 'Pergunta com opções em canal de texto.',
        ], JSON_THROW_ON_ERROR));
    }

    /** A Hexa só recomenda ajustes no cartão em foco. A revisão precisa ser reproduzível a partir das evidências reais. */
    public function test_a_recomendacao_deve_ser_textual_e_referenciar_o_cartao_selecionado(): void
    {
        $inputs = HexaBriefing::inputs();
        $call = $this->executor()->prepare(HexaBriefing::request($inputs, ['text']));
        $proposal = $call->validate($this->recommendation('Distinguir o canal da plataforma nos exemplos.'))->result;
        self::assertSame('change_proposed', $proposal->outcome);
        self::assertSame($inputs['revision'], $proposal->outputs->revision);
        self::assertSame($inputs['focus'], $proposal->outputs->changes[0]->target);
        self::assertSame([$inputs['focus']], $proposal->outputs->changes[0]->evidence);
        self::assertIsString($proposal->outputs->changes[0]->proposal);
    }

    private function recommendation(mixed $proposal): string
    {
        $inputs = HexaBriefing::inputs();

        return json_encode([
            'result' => ['status' => 'completed', 'outcome' => 'change_proposed', 'outputs' => [
                'revision' => $inputs['revision'], 'changes' => [[
                    'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => $inputs['focus'],
                    'proposal' => $proposal, 'rationale' => 'Distinguir canal e ambiente.',
                    'evidence' => [$inputs['focus']], 'impact' => 'Mantém os vínculos atuais.',
                ]],
            ]],
            'summary' => 'Proposta para comparação.',
        ], JSON_THROW_ON_ERROR);
    }

    #[TestWith([null])]
    #[TestWith(['   '])]
    #[TestWith([false])]
    #[TestWith([['intent' => 'Outro objetivo']])]
    #[TestWith([['approved' => true]])]
    public function test_a_recomendacao_rejeita_conteudo_vazio_e_ordens_de_escrita(mixed $proposal): void
    {
        $call = $this->executor()->prepare(HexaBriefing::request());
        $this->expectException(OutputValidationError::class);
        $call->validate($this->recommendation($proposal));
    }

    public static function invalidResults(): iterable
    {
        yield 'publicação' => [['status' => 'completed', 'outcome' => 'published']];
        yield 'aprovação forjada' => [['status' => 'completed', 'outcome' => 'no_change', 'approved' => true]];
        yield 'proposta sem mudanças' => [['status' => 'completed', 'outcome' => 'change_proposed', 'outputs' => [
            'revision' => 'base', 'changes' => [],
        ]]];
        yield 'destino fora da curadoria' => [['status' => 'completed', 'outcome' => 'change_proposed', 'outputs' => [
            'revision' => 'base', 'changes' => [[
                'action' => 'revise', 'scope' => 'corporate', 'kind' => 'artifact', 'target' => 'briefing',
                'proposal' => 'Reescrever', 'rationale' => 'Pedido', 'evidence' => ['exemplo'], 'impact' => 'Altera o produto',
            ]],
        ]]];
        yield 'falha sem motivo' => [['status' => 'failed']];
    }

    #[DataProvider('invalidResults')]
    public function test_rejects_responses_outside_the_contract(array $result): void
    {
        $call = $this->executor()->prepare(HexaBriefing::request());
        $this->expectException(OutputValidationError::class);
        $call->validate(json_encode(['result' => $result, 'summary' => 'Fora do contrato.'], JSON_THROW_ON_ERROR));
    }
}
