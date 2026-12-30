<?php

declare(strict_types=1);

namespace App\Conversation\Service;

use App\Knowledge\Exception\CardReviewChanged;
use App\Knowledge\Service\CardModuleWriter;
use App\Knowledge\Service\CardQuestionPublication;
use App\Knowledge\Service\CardReview;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/** O registro prévio permite retomar a operação se o processo parar entre a troca do JSON e a confirmação no banco. */
final readonly class ApprovedCardPublication
{
    public function __construct(
        private CardQuestionPublication $questions,
        private CardModuleWriter $writer,
        private CardReview $reviews,
    ) {}

    /** Chamado com o turno bloqueado, depois de conferir a autoria e a íntegra da decisão. */
    public function reserve(object $turn, array $comparison): array
    {
        $card = $comparison['card'];
        $changes = $comparison['proposal']['changes'];
        $question = $changes[0]['proposal']['question'] ?? null;
        abort_unless(count($changes) === 1 && is_string($question), 409, 'A proposta precisa conter uma única pergunta final.');

        $pending = DB::table('chat_proposal_publications')->where('turn_id', $turn->id)->lockForUpdate()->first();
        if (! $comparison['current']) {
            // Uma repetição após a troca pode concluir o recibo, sem reescrever o módulo.
            if (! $pending || $pending->card_id !== $card['id']) {
                throw new CardReviewChanged;
            }
            $this->checkRevision($card['id'], $pending->revision, $question);

            return ['nextRevision' => $pending->revision];
        }

        $plan = $this->questions->prepare($card['id'], $card['revision'], $card['question'], $question);
        if ($pending) {
            if ($pending->card_id !== $card['id'] || $pending->revision !== $plan['nextRevision']) {
                throw new CardReviewChanged;
            }
        } else {
            DB::table('chat_proposal_publications')->insert([
                'turn_id' => $turn->id, 'user_id' => $turn->user_id, 'comparison_id' => $comparison['comparisonId'],
                'card_id' => $card['id'], 'module' => $plan['module'], 'module_version' => $plan['version'],
                'revision' => $plan['nextRevision'], 'started_at' => now('UTC')->format('Y-m-d H:i:s.u'),
            ]);
        }

        return $plan;
    }

    public function apply(object $turn, array $comparison, array $plan): void
    {
        $receipt = DB::table('chat_proposal_publications')->where('turn_id', $turn->id)
            ->where('comparison_id', $comparison['comparisonId'])->where('revision', $plan['nextRevision'])
            ->whereNull('published_at');
        $card = $comparison['card'];
        if (isset($plan['replacement'])) {
            try {
                $this->checkRevision($card['id'], $card['revision'], $card['question']);
                $question = $comparison['proposal']['changes'][0]['proposal']['question'];
                $this->writer->replace($plan, fn () => $this->checkRevision($card['id'], $plan['nextRevision'], $question));
            } catch (Throwable $exception) {
                $receipt->delete();
                throw $exception;
            }
        }

        // Falhas a partir daqui mantêm a reserva. Uma nova confirmação verifica a revisão já escrita.
        abort_unless($receipt->update(['published_at' => now('UTC')->format('Y-m-d H:i:s.u')]) === 1,
            409, 'O registro de publicação mudou. Reabra a comparação.');
    }

    private function checkRevision(string $id, string $revision, string $question): void
    {
        try {
            $snapshot = $this->reviews->resolve($id, $revision);
        } catch (HttpException $exception) {
            // O cartão existia na aprovação. Sua remoção também é um conflito de publicação.
            throw $exception->getStatusCode() === 422 ? new CardReviewChanged : $exception;
        }
        $resource = array_find($snapshot['resources'], fn ($item) => $item['kind'] === 'card' && $item['id'] === $id);
        if (! $resource || json_decode($resource['content'], true, flags: JSON_THROW_ON_ERROR)['question'] !== $question) {
            throw new CardReviewChanged;
        }
    }
}
