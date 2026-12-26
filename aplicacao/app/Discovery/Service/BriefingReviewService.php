<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Briefing\Service\BriefingProposal;
use App\Briefing\Service\CalculatorBriefing;
use App\Briefing\Service\DiscoveryRepertoire;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\Exception\BigHeadsError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionMismatchError;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutionRequest;
use stdClass;

/** Executa o curador do Briefing. O único produto de uma revisão é uma proposta no histórico. */
final readonly class BriefingReviewService
{
    public const SPECIALIST = 'mh-sdd-discovery-briefing';

    public function __construct(
        private BigHeadsExecutor $executor,
        private CalculatorBriefing $briefing,
        private DiscoveryRepertoire $repertoire,
        private BriefingProposal $proposal,
        private string $workspace,
    ) {}

    /**
     * Retoma somente perguntas da mesma sessão. O recorte e as sugestões da primeira
     * chamada ficam na pausa privada, mesmo que o repertório evolua durante a entrevista.
     *
     * @throws BigHeadsError Se a sessão, execução ou saída não respeitar o contrato.
     */
    public function turn(string $text, ?string $continuation, ?string $reference): array
    {
        if ($continuation === null) {
            $inputs = $this->repertoire->inputs($this->briefing->document, $this->briefing->revision, $reference, $text);
            $result = $this->executor->execute($this->request($inputs));
        } else {
            $pause = ExecutionContinuation::fromJson($continuation);
            $inputs = $this->resumeInputs($pause, $reference);
            $result = $this->executor->resume($pause, creatorResponse: $text);
        }

        $message = $result->status === 'failed' ? $result->reason : $result->summary;
        $presentation = null;
        if ($result->status === 'needs_creator') {
            if (! $result->continuation?->sessionId) {
                throw new SessionMismatchError('A pergunta exige uma sessão para retomar a entrevista.');
            }
            $blocks = $this->data($result->messageToCreator)['blocks'];
            $message = $this->questionText($blocks);
            $presentation = ['blocks' => $blocks];
        } elseif ($result->status === 'completed' && $result->outcome === 'revision_proposed') {
            $presentation = ['proposal' => $this->proposal->compare(
                $this->briefing, $inputs['cards'], $this->data($result->outputs),
            )];
        }

        return [
            'text' => $message, 'status' => $result->status, 'presentation' => $presentation,
            'continuation' => $result->continuation?->toJson(),
        ];
    }

    private function request(array $inputs): ExecutionRequest
    {
        return new ExecutionRequest(
            workId: 'discovery-briefing', specialistId: self::SPECIALIST,
            workingDirectory: $this->workspace, inputs: $inputs, allowedBlockTypes: ['text', 'question'],
        );
    }

    private function resumeInputs(ExecutionContinuation $pause, ?string $reference): array
    {
        $inputs = $this->data($pause->request->inputs());
        $actual = $pause->request->toArray();
        $expected = $this->request($inputs)->toArray();
        unset($actual['inputs'], $expected['inputs']);
        if ($pause->status !== 'needs_creator' || ! $pause->sessionId || $actual !== $expected
            || ($inputs['project'] ?? null) !== $this->briefing->document['project']
            || ($inputs['revision'] ?? null) !== $this->briefing->revision
            || ($reference !== null && $inputs['reference'] !== $reference)) {
            throw new SessionMismatchError('A pausa não pertence a esta revisão do Briefing.');
        }

        return $inputs;
    }

    private function data(mixed $object): array
    {
        if (! $object instanceof stdClass) {
            throw new OutputValidationError('O Discovery exige um objeto estruturado.');
        }

        return json_decode(json_encode($object, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }

    /** O compositor só permite uma resposta por turno. O texto também atende leitores sem controles. */
    private function questionText(array $blocks): string
    {
        $lines = [];
        foreach ($blocks as $index => $block) {
            if ($block['type'] === 'text') {
                $lines[] = $block['text'];

                continue;
            }
            $ids = array_column($block['options'], 'id');
            if ($index !== array_key_last($blocks) || count(array_unique($ids)) !== count($ids)) {
                throw new OutputValidationError('Envie uma única pergunta ao final e identifique cada opção uma vez.');
            }
            $lines[] = $block['question'];
        }

        return implode("\n\n", $lines);
    }
}
