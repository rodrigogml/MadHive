<?php

declare(strict_types=1);

namespace App\Conversation\Service;

use App\Briefing\Service\CalculatorBriefing;
use App\Codex\Service\CodexSettings;
use App\Conversation\Jobs\ExecuteDiscovery;
use App\Discovery\Service\BriefingReviewService;
use App\Discovery\Service\DiscoveryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

final class ConversationService
{
    public function __construct(private CalculatorBriefing $briefing, private CodexSettings $codex) {}

    public function workspace(string $transport): array
    {
        $conversations = DB::table('conversations')
            ->whereNull('user_id')
            ->where('project', CalculatorBriefing::PROJECT)
            ->where('transport', $transport)
            ->orderByDesc('updated_at')->get(['id', 'title']);

        return [
            'briefing' => $this->briefing->document,
            'revision' => $this->briefing->revision,
            'transport' => $transport,
            'conversations' => $conversations,
        ];
    }

    public function history(string $id, string $transport): array
    {
        $thread = DB::table('conversations')->whereNull('user_id')
            ->where('project', CalculatorBriefing::PROJECT)->where('transport', $transport)->find($id);
        abort_if(! $thread, 404);
        $turns = DB::table('turns')->where('conversation_id', $id)->orderBy('id')
            ->get(['client_message_id', 'message', 'reference', 'reply_to', 'response_id', 'specialist',
                'state', 'response', 'presentation', 'created_at', 'updated_at']);
        $messages = [];
        foreach ($turns as $turn) {
            $messages[] = [
                'id' => $turn->client_message_id, 'author' => 'creator', 'text' => $turn->message,
                'reference' => $turn->reference, 'replyTo' => $turn->reply_to, 'createdAt' => $turn->created_at,
            ];
            if ($turn->response_id !== null) {
                $presentation = json_decode($turn->presentation ?? '{}', true, flags: JSON_THROW_ON_ERROR);
                $system = in_array($turn->state, ['uncertain', 'invalid'], true) || ($turn->state === 'continue' && $transport === 'simulated');
                $messages[] = [
                    'id' => $turn->response_id,
                    'author' => $system ? 'system' : 'discovery',
                    ...(! $system && $turn->specialist === BriefingReviewService::SPECIALIST ? ['authorName' => 'Flora'] : []),
                    'text' => $turn->response, 'reference' => null,
                    'replyTo' => $turn->client_message_id, 'createdAt' => $turn->updated_at,
                    ...array_intersect_key($presentation, ['blocks' => true, 'proposal' => true, 'activity' => true]),
                ];
            }
        }

        return ['id' => $id, 'title' => $thread->title, 'state' => $turns->last()?->state, 'messages' => $messages];
    }

    /** Serializa respostas à mesma pergunta e confirma o recibo junto com a entrega na fila. */
    public function submit(string $id, array $input, string $transport = 'simulated'): string
    {
        abort_unless(in_array($transport, ['simulated', 'codex'], true), 503);

        return DB::transaction(function () use ($id, $input, $transport) {
            $reference = $input['reference'] ?? null;
            $replyTo = $input['replyTo'] ?? null;
            $now = now();
            $threads = DB::table('conversations')->whereNull('user_id')->where('id', $id);
            DB::table('conversations')->insertOrIgnore([
                'id' => $id, 'project' => CalculatorBriefing::PROJECT, 'transport' => $transport,
                'title' => Str::limit($input['text'], 62),
                'created_at' => $now, 'updated_at' => $now,
            ]);
            $thread = $threads->lockForUpdate()->first();
            abort_unless($thread?->project === CalculatorBriefing::PROJECT && $thread->transport === $transport, 404);
            $turns = DB::table('turns')->where('conversation_id', $id);
            $previous = (clone $turns)->where('client_message_id', $input['clientMessageId'])->first();
            if ($previous) {
                abort_if($previous->message !== $input['text'] || $previous->revision !== $input['revision']
                    || $previous->reply_to !== $replyTo || $previous->reference !== $reference,
                    409, 'Este identificador já foi usado com outro conteúdo.');

                return $previous->receipt_id;
            }

            abort_if($input['revision'] !== $this->briefing->revision, 409, 'O Briefing mudou. Reabra a página para conferir a nova revisão.');
            $this->briefing->card($reference);
            $last = (clone $turns)->latest('id')->first();
            abort_if(in_array($last?->state, ['queued', 'running', 'uncertain'], true),
                409, 'A entrega anterior ainda precisa ser resolvida.');
            $pending = $last?->state === 'needs_creator';
            abort_if($replyTo !== ($pending ? $last->response_id : null)
                || ($pending && ($last->revision !== $input['revision'] || $last->transport !== $transport)),
                409, 'A pergunta ou a sessão mudou. Confira a conversa antes de responder.');

            $specialist = $pending ? $last->specialist
                : ($transport === 'codex' ? BriefingReviewService::SPECIALIST : DiscoveryService::SPECIALIST);
            if ($pending && $specialist === BriefingReviewService::SPECIALIST && $reference !== null) {
                $origin = $turns->whereNull('reply_to')->latest('id')->value('reference');
                abort_if($reference !== $origin, 409, 'Para revisar outro cartão durante esta pergunta, abra uma nova conversa.');
            }

            $receipt = (string) Str::uuid();
            $settings = null;
            if ($transport === 'codex') {
                $settings = $pending && $last->executor_config !== null
                    ? $last->executor_config
                    : json_encode($this->codex->preferences(), JSON_THROW_ON_ERROR);
            }
            DB::table('turns')->insert([
                'conversation_id' => $id, 'client_message_id' => $input['clientMessageId'], 'receipt_id' => $receipt,
                'message' => $input['text'], 'revision' => $input['revision'], 'reference' => $reference,
                'reply_to' => $replyTo, 'specialist' => $specialist,
                'transport' => $transport, 'executor_config' => $settings,
                'state' => 'queued', 'created_at' => $now, 'updated_at' => $now,
            ]);
            $threads->update(['updated_at' => $now]);
            Queue::connection('database')->push(new ExecuteDiscovery($receipt));

            return $receipt;
        }, 5);
    }
}
