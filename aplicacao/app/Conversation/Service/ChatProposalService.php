<?php

declare(strict_types=1);

namespace App\Conversation\Service;

use App\Knowledge\Service\HexaService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use JsonException;

/** Vincula a decisão do usuário à revisão e à recomendação exatas que ele leu. */
final readonly class ChatProposalService
{
    private const CHANGED = 'A comparação mudou. Reabra a proposta antes de decidir.';

    public function __construct(private CardProposalComparison $comparison) {}

    public function compare(int $userId, string $conversation, string $response): array
    {
        $turn = $this->turn($userId, $conversation, $response);
        $comparison = $this->comparison->compare($turn, $this->origin($turn));

        return [...$comparison, 'decision' => $this->decision($turn, $comparison)];
    }

    public function decide(int $userId, string $conversation, string $response, string $comparisonId, string $decision): array
    {
        abort_unless($decision === 'declined', 422, 'Informe uma decisão válida.');

        return DB::transaction(function () use ($userId, $conversation, $response, $comparisonId, $decision) {
            // O turno existe antes da primeira decisão. Seu bloqueio também serializa cliques simultâneos.
            $turn = $this->turn($userId, $conversation, $response, lock: true);
            $comparison = $this->comparison->compare($turn, $this->origin($turn));
            abort_unless(hash_equals($comparison['comparisonId'], $comparisonId), 409, self::CHANGED);
            $previous = $this->decision($turn, $comparison);
            if ($previous !== null) {
                abort_if($previous['state'] !== $decision, 409, 'Esta proposta já recebeu outra decisão. Reabra a comparação.');

                return [...$comparison, 'decision' => $previous];
            }

            $at = now('UTC')->format('Y-m-d H:i:s.u');
            DB::table('chat_proposal_decisions')->insert([
                'turn_id' => $turn->id, 'user_id' => $userId, 'comparison_id' => $comparisonId,
                'revision' => $turn->revision, 'state' => $decision, 'decided_at' => $at,
                'proposal' => json_encode($comparison['proposal'], JSON_THROW_ON_ERROR),
            ]);

            return [...$comparison, 'decision' => self::summary($decision, $at)];
        }, 5);
    }

    private function turn(int $userId, string $conversation, string $response, bool $lock = false): object
    {
        $query = DB::table('turns as t')->join('conversations as c', 'c.id', '=', 't.conversation_id')
            ->where('c.user_id', $userId)->whereNull('c.project')->where('c.transport', 'codex')
            ->where('t.conversation_id', $conversation)->where('t.response_id', $response)
            ->where('t.transport', 'codex')->where('t.specialist', HexaService::SPECIALIST)
            ->where('t.response_author', HexaService::SPECIALIST)->where('t.state', 'completed');
        if ($lock) {
            $query->lockForUpdate();
        }
        $turn = $query->first([
            't.id', 't.conversation_id', 't.response_id', 't.client_message_id', 't.reply_to',
            't.review_snapshot', 't.reference', 't.revision', 't.response', 't.presentation', 'c.user_id',
        ]);
        abort_unless($turn, 404);

        return $turn;
    }

    /** Segue apenas as pausas da própria consulta. Outra revisão do mesmo cartão não pode ceder seu recorte. */
    private function origin(object $turn): object
    {
        while ($turn->reply_to !== null) {
            $previous = DB::table('turns')->where('conversation_id', $turn->conversation_id)
                ->where('id', '<', $turn->id)->latest('id')->first([
                    'id', 'conversation_id', 'client_message_id', 'reply_to', 'response_id', 'review_snapshot',
                    'reference', 'revision', 'transport', 'specialist', 'response_author', 'state',
                ]);
            abort_unless($previous && $previous->response_id === $turn->reply_to && $previous->state === 'needs_creator'
                && $previous->specialist === HexaService::SPECIALIST && $previous->response_author === HexaService::SPECIALIST
                && $previous->transport === 'codex' && $previous->revision === $turn->revision, 409,
                'Não foi possível confirmar a pergunta de origem desta proposta. Solicite uma nova revisão.');
            $turn = $previous;
        }

        return $turn;
    }

    private function decision(object $turn, array $comparison): ?array
    {
        $row = DB::table('chat_proposal_decisions')->where('turn_id', $turn->id)->first();
        if (! $row) {
            return null;
        }
        abort_unless($row->user_id === $turn->user_id && $row->revision === $turn->revision
            && hash_equals($row->comparison_id, $comparison['comparisonId']), 409, self::CHANGED);
        try {
            $approved = json_decode($row->proposal, true, flags: JSON_THROW_ON_ERROR);
            abort_unless(self::ordered($approved) === self::ordered($comparison['proposal']), 409, self::CHANGED);
        } catch (JsonException) {
            abort(409, self::CHANGED);
        }

        return self::summary($row->state, $row->decided_at);
    }

    /** O MySQL pode reordenar chaves de objetos JSON. A ordem das listas e os tipos continuam significativos. */
    private static function ordered(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        if (! array_is_list($value)) {
            ksort($value);
        }

        return array_map(self::ordered(...), $value);
    }

    public static function summary(string $state, string $at): array
    {
        return ['state' => $state, 'at' => Carbon::parse($at, 'UTC')->toISOString()];
    }
}
