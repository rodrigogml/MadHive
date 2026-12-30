<?php

declare(strict_types=1);

namespace App\Conversation\Service;

use App\Codex\Service\CodexSettings;
use App\Conversation\Jobs\ExecuteChatTurn;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\HexaService;
use App\Project\Service\ProjectFileAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/** O histórico é do usuário e do contexto de origem. A primeira entrada de envio é a consulta corporativa. */
final class ChatService
{
    public function __construct(private CodexSettings $codex, private CardReview $reviews, private ProjectFileAccess $files) {}

    private function threads(int $userId, ?string $project): Builder
    {
        return DB::table('conversations')->where('user_id', $userId)->where('project', $project)->where('transport', 'codex');
    }

    public function conversations(int $userId, ?string $project = null): array
    {
        return $this->threads($userId, $project)
            ->select(['id', 'title', 'updated_at as updatedAt'])
            ->selectSub(DB::table('turns')->select('state')->whereColumn('conversation_id', 'conversations.id')
                ->latest('id')->limit(1), 'state')
            ->orderByDesc('updated_at')->orderByDesc('id')->get()->all();
    }

    public function history(int $userId, string $id, ?string $project = null): array
    {
        $thread = $this->threads($userId, $project)->find($id, ['id', 'title']);
        abort_if(! $thread, 404);
        $turns = DB::table('turns')->where('conversation_id', $id)->orderBy('turns.id')
            ->leftJoin('chat_proposal_decisions as d', function ($join) use ($userId) {
                $join->on('d.turn_id', '=', 'turns.id')->on('d.revision', '=', 'turns.revision')->where('d.user_id', $userId);
            })
            ->leftJoin('chat_proposal_publications as p', function ($join) {
                $join->on('p.turn_id', '=', 'd.turn_id')->on('p.user_id', '=', 'd.user_id')
                    ->on('p.comparison_id', '=', 'd.comparison_id')->where('d.state', 'approved');
            })
            ->get(['client_message_id', 'message', 'reply_to', 'response_id', 'response_author',
                'turns.state', 'response', 'presentation', 'created_at', 'updated_at', 'reference', 'reference_title', 'turns.revision',
                'file_attachments',
                'd.state as decision', 'd.decided_at', 'd.proposal as decided_proposal', 'p.published_at', 'p.revision as published_revision']);
        $messages = [];
        foreach ($turns as $turn) {
            $messages[] = [
                'id' => $turn->client_message_id, 'author' => 'creator', 'text' => $turn->message,
                'replyTo' => $turn->reply_to, 'createdAt' => $turn->created_at,
                ...($turn->reference === null ? [] : ['reference' => [
                    'id' => $turn->reference, 'title' => $turn->reference_title, 'revision' => $turn->revision,
                ]]),
                ...($turn->file_attachments === null ? [] : ['attachments' => array_map(
                    static fn (array $file): array => ['name' => $file['name']],
                    json_decode($turn->file_attachments, true, flags: JSON_THROW_ON_ERROR),
                )]),
            ];
            if ($turn->response_id !== null) {
                $presentation = json_decode($turn->presentation ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $decision = null;
                if ($turn->decision !== null && $turn->response_author === HexaService::SPECIALIST && $turn->state === 'completed') {
                    // Mostra a redação efetivamente avaliada, sem atribuir a decisão a um conteúdo diferente.
                    $presentation['proposal'] = json_decode($turn->decided_proposal, true, flags: JSON_THROW_ON_ERROR);
                    $decision = ChatProposalService::summary($turn->decision, $turn->decided_at, $turn->published_at, $turn->published_revision);
                }
                $messages[] = [
                    'id' => $turn->response_id, 'author' => $turn->response_author, 'text' => $turn->response,
                    'replyTo' => $turn->client_message_id, 'createdAt' => $turn->updated_at,
                    ...array_intersect_key($presentation, ['blocks' => true, 'activity' => true, 'proposal' => true]),
                    ...($decision === null ? [] : ['decision' => $decision]),
                ];
            }
        }

        return ['id' => $id, 'title' => $thread->title, 'state' => $turns->last()?->state, 'messages' => $messages];
    }

    /** Reserva a pergunta e inclui o recibo na fila na mesma transação. Repetir uma entrega idêntica é seguro. */
    public function submit(
        int $userId, string $id, string $clientId, string $text, ?string $replyTo, ?array $reference = null, array $attachments = [],
    ): string {
        $attachments = array_map(static fn (array $file): array => [
            'project' => $file['project'], 'path' => $file['path'] ?? '', 'name' => $file['name'],
        ], $attachments);
        $fileSelection = $attachments === [] ? null : json_encode($attachments, JSON_THROW_ON_ERROR);
        return DB::transaction(function () use ($userId, $id, $clientId, $text, $replyTo, $reference, $attachments, $fileSelection) {
            $now = now()->format('Y-m-d H:i:s.u');
            DB::table('conversations')->insertOrIgnore([
                'id' => $id, 'user_id' => $userId, 'project' => null, 'transport' => 'codex',
                'title' => Str::limit(Str::squish($text), 62), 'created_at' => $now, 'updated_at' => $now,
            ]);
            $thread = $this->threads($userId, null)->where('id', $id);
            abort_unless((clone $thread)->lockForUpdate()->first(), 404);
            $turns = DB::table('turns')->where('conversation_id', $id);
            $existing = (clone $turns)->where('client_message_id', $clientId)->first();
            if ($existing) {
                abort_if($existing->message !== $text || $existing->reply_to !== $replyTo
                    || $existing->reference !== ($reference['id'] ?? null)
                    || $existing->file_attachments !== $fileSelection
                    || ($reference !== null && $existing->revision !== $reference['revision']),
                    409, 'Este envio já foi registrado com outro conteúdo. Confira o histórico.');

                return $existing->receipt_id;
            }

            $last = (clone $turns)->latest('id')->first();
            abort_if(in_array($last?->state, ['queued', 'running', 'uncertain'], true),
                409, 'Confira o andamento do envio anterior antes de enviar outra mensagem.');
            $pending = $last?->state === 'needs_creator';
            abort_if($replyTo !== ($pending ? $last->response_id : null),
                409, 'A pergunta pendente mudou. Confira a conversa antes de responder.');
            $recipient = $pending ? $last->response_author : HexaService::SPECIALIST;
            abort_unless($recipient === HexaService::SPECIALIST, 409, 'A pergunta pertence a outro especialista.');
            abort_if($pending && $reference !== null, 409, 'Responda à pergunta pendente ou revise o cartão em uma nova conversa.');
            abort_if($pending && $attachments !== [], 409, 'Responda à pergunta pendente ou anexe os arquivos em outra conversa.');

            // Reenvios confirmados preservam o recibo mesmo quando a definição já mudou.
            $review = $reference ? $this->reviews->resolve($reference['id'], $reference['revision']) : null;
            $title = null;
            if ($review !== null) {
                $source = array_column($review['resources'], 'content', 'id')[$review['focus']];
                $title = json_decode($source, true, flags: JSON_THROW_ON_ERROR)['title'];
            }
            try {
                $fileSnapshot = $attachments === [] ? null : Crypt::encryptString(
                    json_encode($this->files->chatSnapshot($attachments), JSON_THROW_ON_ERROR),
                );
            } catch (UnexpectedValueException $exception) {
                throw ValidationException::withMessages(['attachments' => $exception->getMessage()]);
            }

            $receipt = (string) Str::uuid();
            DB::table('turns')->insert([
                'conversation_id' => $id, 'client_message_id' => $clientId, 'receipt_id' => $receipt,
                'message' => $text, 'reply_to' => $replyTo, 'specialist' => $recipient,
                'reference' => $review['focus'] ?? null, 'reference_title' => $title,
                'revision' => $pending ? $last->revision : ($review['revision'] ?? null),
                'review_snapshot' => $review ? Crypt::encryptString(json_encode($review, JSON_THROW_ON_ERROR)) : null,
                'file_attachments' => $fileSelection, 'file_snapshot' => $fileSnapshot,
                'transport' => 'codex', 'executor_config' => $last?->executor_config
                    ?? json_encode($this->codex->preferences(), JSON_THROW_ON_ERROR),
                'state' => 'queued', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $thread->update(['updated_at' => $now]);
            Queue::connection('database')->push(new ExecuteChatTurn($receipt));

            return $receipt;
        }, 5);
    }
}
