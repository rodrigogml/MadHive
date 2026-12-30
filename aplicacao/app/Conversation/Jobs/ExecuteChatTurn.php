<?php

declare(strict_types=1);

namespace App\Conversation\Jobs;

use App\Knowledge\Service\HexaService;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\ExecutableNotFoundError;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionMismatchError;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** Cada chamada tem uma única tentativa. Uma continuação técnica mantém o recibo e ganha sua própria reserva. */
final class ExecuteChatTurn implements ShouldQueue
{
    public int $tries = 1;

    public int $timeout = 150;

    private const MAX_CONTINUATIONS = 2;

    public function __construct(public readonly string $receiptId, public readonly int $step = 0) {}

    private function turn(): Builder
    {
        return DB::table('turns')->where('receipt_id', $this->receiptId)->where('continuation_step', $this->step)
            ->where('specialist', HexaService::SPECIALIST)->where('transport', 'codex')
            ->whereIn('conversation_id', DB::table('conversations')->select('id')
                ->whereNotNull('user_id')->whereNull('project')->where('transport', 'codex'));
    }

    public function handle(HexaService $hexa): void
    {
        if (! $this->turn()->where('state', 'queued')->update(['state' => 'running', 'updated_at' => now()])) {
            return;
        }

        $turn = $this->turn()->firstOrFail();
        try {
            $pause = $this->continuation($turn);
            $result = $hexa->turn(
                $this->step === 0 ? $turn->message : '',
                json_decode($turn->executor_config, true, flags: JSON_THROW_ON_ERROR),
                $pause, $pause === null ? $this->history($turn) : [],
                $this->review($turn),
                $this->attachments($turn),
            );
        } catch (InputValidationError|SessionMismatchError|DecryptException) {
            $this->publish('invalid', 'Não foi possível confirmar o contexto da consulta. Inicie uma nova conversa com a Hexa.');

            return;
        } catch (OutputValidationError) {
            $this->publish('invalid', 'A resposta da Hexa não passou na verificação. Nenhuma alteração foi aplicada.');

            return;
        } catch (ConfigurationError|ExecutableNotFoundError) {
            $this->publish('failed', 'Não foi possível iniciar a Hexa. Confira a instalação e as preferências em Configurações → Executor.');

            return;
        } catch (Throwable $error) {
            $this->failed($error);

            return;
        }

        $state = $result['status'];
        $continuation = $result['continuation'] ?? null;
        if (in_array($state, ['continue', 'needs_creator'], true) && ! $continuation) {
            $this->publish('invalid', 'A Hexa não devolveu os dados necessários para retomar esta consulta.');

            return;
        }
        if ($state === 'continue') {
            if ($this->step >= self::MAX_CONTINUATIONS) {
                $this->publish('failed', 'A Hexa não concluiu a consulta após duas retomadas automáticas. Tente uma pergunta mais específica.');

                return;
            }
            $this->resumeLater($continuation);

            return;
        }
        if (! in_array($state, ['completed', 'needs_creator', 'failed'], true)) {
            $this->publish('invalid', 'O estado da resposta da Hexa não foi reconhecido.');

            return;
        }
        $this->publish($state, $result['text'], $turn->specialist,
            $state === 'needs_creator' ? $continuation : null, $result['presentation'] ?? null);
    }

    /** Uma retomada usa o mesmo conteúdo de arquivo congelado no turno que abriu a consulta. */
    private function attachments(object $turn): array
    {
        $snapshot = $turn->reply_to === null ? $turn->file_snapshot : DB::table('turns')
            ->where('conversation_id', $turn->conversation_id)->where('id', '<', $turn->id)
            ->whereNull('reply_to')->latest('id')->value('file_snapshot');

        return $snapshot === null ? [] : json_decode(Crypt::decryptString($snapshot), true, flags: JSON_THROW_ON_ERROR);
    }

    /** As respostas da mesma execução usam a única cópia guardada no envio inicial. */
    private function review(object $turn): ?array
    {
        if ($turn->revision === null) {
            return null;
        }
        $origin = $turn->reply_to === null ? $turn : DB::table('turns')
            ->where('conversation_id', $turn->conversation_id)->where('id', '<', $turn->id)
            ->whereNull('reply_to')->latest('id')->firstOrFail(['reference', 'review_snapshot']);
        if ($origin->review_snapshot === null) {
            throw new InputValidationError('Recorte da revisão ausente.');
        }
        $snapshot = json_decode(Crypt::decryptString($origin->review_snapshot), true, flags: JSON_THROW_ON_ERROR);
        if ($snapshot['focus'] !== $origin->reference || $snapshot['revision'] !== $turn->revision) {
            throw new InputValidationError('Recorte de outra revisão.');
        }

        return $snapshot;
    }

    /** Uma resposta humana usa a pausa da pergunta original. Uma retomada técnica usa a do próprio turno. */
    private function continuation(object $turn): ?string
    {
        if ($this->step > 0) {
            return Crypt::decryptString($turn->continuation);
        }
        if ($turn->reply_to === null) {
            return null;
        }
        $pause = DB::table('turns')->where('conversation_id', $turn->conversation_id)
            ->where('response_author', $turn->specialist)->where('transport', $turn->transport)
            ->where('state', 'needs_creator')->where('response_id', $turn->reply_to)->value('continuation');
        if ($pause === null) {
            throw new RuntimeException('A pausa da pergunta não está disponível.');
        }

        return Crypt::decryptString($pause);
    }

    /** Só mensagens públicas recentes da mesma conversa acompanham uma nova consulta. */
    private function history(object $turn): array
    {
        $previous = DB::table('turns')->where('conversation_id', $turn->conversation_id)
            ->where('id', '<', $turn->id)->where('response_author', $turn->specialist)
            ->whereIn('state', ['completed', 'needs_creator'])->latest('id')->limit(8)
            ->get(['message', 'response_author', 'response'])->reverse();
        $messages = [];
        foreach ($previous as $item) {
            $messages[] = ['author' => 'creator', 'text' => $item->message];
            $messages[] = ['author' => $item->response_author, 'text' => $item->response];
        }

        return $messages;
    }

    private function resumeLater(string $continuation): void
    {
        DB::transaction(function () use ($continuation) {
            $next = $this->step + 1;
            if ($this->turn()->where('state', 'running')->update([
                'state' => 'queued', 'continuation_step' => $next,
                'continuation' => Crypt::encryptString($continuation), 'updated_at' => now(),
            ])) {
                Queue::connection('database')->push(new self($this->receiptId, $next));
            }
        });
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('Conferir entrega do Chat.', [
            'receipt' => $this->receiptId, 'step' => $this->step, 'error' => $error ? $error::class : null,
        ]);
        $this->publish('uncertain', 'Não foi possível confirmar a execução. Confira o recibo '.$this->receiptId.' antes de iniciar outra conversa.');
    }

    private function publish(
        string $state, string $text, string $author = 'system', ?string $continuation = null, ?array $presentation = null,
    ): void {
        $this->turn()->whereIn('state', ['queued', 'running'])->update([
            'state' => $state, 'response' => $text, 'response_id' => (string) Str::uuid(),
            'response_author' => $author, 'updated_at' => now(),
            'presentation' => $presentation === null ? null : json_encode($presentation, JSON_THROW_ON_ERROR),
            'continuation' => $continuation === null ? null : Crypt::encryptString($continuation),
        ]);
    }
}
