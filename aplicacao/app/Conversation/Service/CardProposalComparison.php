<?php

declare(strict_types=1);

namespace App\Conversation\Service;

use App\Knowledge\Service\CardReview;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/** Reconstrói a comparação com as evidências da consulta original, mesmo se o catálogo já mudou. */
final readonly class CardProposalComparison
{
    private const INVALID = 'Não foi possível confirmar a proposta e sua revisão de origem. Solicite uma nova revisão à Hexa.';

    public function __construct(private CardReview $reviews) {}

    public function compare(object $turn, object $origin): array
    {
        try {
            $presentation = json_decode($turn->presentation ?? '{}', true, flags: JSON_THROW_ON_ERROR);
            abort_unless(isset($presentation['proposal']), 404);
            abort_unless(is_string($origin->review_snapshot) && is_string($origin->reference), 409, self::INVALID);
            $review = json_decode(Crypt::decryptString($origin->review_snapshot), true, flags: JSON_THROW_ON_ERROR);
            $resources = $review['resources'] ?? null;
            abort_unless(($review['focus'] ?? null) === $origin->reference && ($review['revision'] ?? null) === $turn->revision
                && $origin->revision === $turn->revision && is_array($resources) && array_is_list($resources)
                && hash('sha256', json_encode($resources, JSON_THROW_ON_ERROR)) === $turn->revision, 409, self::INVALID);

            $comparison = $this->project($review, $presentation['proposal']);
            // A vigência e a decisão são mutáveis. A identidade vincula a comparação à resposta exata.
            $comparisonId = hash('sha256', json_encode([
                $turn->conversation_id, $origin->client_message_id, $turn->response_id, $turn->response, $comparison,
            ], JSON_THROW_ON_ERROR));
        } catch (DecryptException|JsonException) {
            abort(409, self::INVALID);
        }

        return ['comparisonId' => $comparisonId, ...$comparison, 'current' => $this->current($review)];
    }

    private function project(array $review, mixed $proposal): array
    {
        $id = $review['focus'];
        $evidence = [];
        $consumers = [];
        $card = null;
        foreach ($review['resources'] as $resource) {
            $key = $resource['id'] ?? null;
            abort_unless(is_string($key) && ! isset($evidence[$key]) && is_string($resource['content'] ?? null)
                && is_string($resource['kind'] ?? null), 409, self::INVALID);
            $evidence[$key] = true;
            if ($key === $id) {
                $source = json_decode($resource['content'], true, flags: JSON_THROW_ON_ERROR);
                $field = isset($source['answer']) ? 'intent' : 'question';
                abort_unless($resource['kind'] === 'card' && ($source['id'] ?? null) === $id
                    && $this->text($source['title'] ?? null) && $this->text($source[$field] ?? null), 409, self::INVALID);
                $card = [
                    'id' => $id, 'title' => $source['title'], $field => $source[$field], 'revision' => $review['revision'],
                ];
            } elseif ($resource['kind'] === 'repertoire') {
                $work = json_decode($resource['content'], true, flags: JSON_THROW_ON_ERROR);
                abort_unless($this->text($work['work'] ?? null) && is_array($work['bindings'] ?? null), 409, self::INVALID);
                foreach ($work['bindings'] as $binding) {
                    $path = $binding['targets'][$id]['path'] ?? null;
                    if ($this->text($path)) {
                        $consumers[] = [
                            'work' => $work['work'],
                            'title' => $work['work'] === 'discovery-briefing' ? 'Discovery Briefing' : $work['work'],
                            'path' => $path,
                        ];
                    }
                }
            }
        }
        abort_unless($card !== null, 409, self::INVALID);
        $this->validateProposal($proposal, $card, $evidence);

        return ['card' => $card, 'consumers' => $consumers, 'proposal' => $proposal];
    }

    /** Recomendações textuais antigas podem coexistir. Uma redação final deve ser a única mudança. */
    private function validateProposal(mixed $proposal, array $card, array $evidence): void
    {
        abort_unless(is_array($proposal) && count($proposal) === 2
            && ($proposal['revision'] ?? null) === $card['revision']
            && is_array($proposal['changes'] ?? null) && array_is_list($proposal['changes']) && $proposal['changes'],
            409, self::INVALID);
        foreach ($proposal['changes'] as $change) {
            abort_unless(is_array($change) && count($change) === 8 && ($change['action'] ?? null) === 'revise'
                && ($change['scope'] ?? null) === 'corporate' && ($change['kind'] ?? null) === 'card'
                && ($change['target'] ?? null) === $card['id'] && $this->text($change['rationale'] ?? null)
                && $this->text($change['impact'] ?? null) && is_array($change['evidence'] ?? null)
                && array_is_list($change['evidence']) && $change['evidence'], 409, self::INVALID);
            foreach ($change['evidence'] as $key) {
                abort_unless(is_string($key) && isset($evidence[$key]), 409, self::INVALID);
            }
            $value = $change['proposal'] ?? null;
            if ($this->text($value)) {
                continue;
            }
            abort_unless(isset($card['question']) && count($proposal['changes']) === 1 && is_array($value) && array_keys($value) === ['question']
                && $this->text($value['question']) && mb_trim($value['question']) !== mb_trim($card['question']),
                409, self::INVALID);
        }
    }

    private function text(mixed $value): bool
    {
        return is_string($value) && mb_trim($value) !== '' && ! str_contains($value, "\0");
    }

    private function current(array $review): bool
    {
        try {
            $this->reviews->resolve($review['focus'], $review['revision']);

            return true;
        } catch (HttpException $exception) {
            if (! in_array($exception->getStatusCode(), [409, 422], true)) {
                throw $exception;
            }

            return false;
        }
    }
}
