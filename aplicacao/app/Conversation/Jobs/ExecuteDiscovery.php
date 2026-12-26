<?php

declare(strict_types=1);

namespace App\Conversation\Jobs;

use App\Briefing\Service\CalculatorBriefing;
use App\Discovery\Service\BriefingReviewService;
use App\Discovery\Service\DiscoveryFactory;
use App\Discovery\Service\DiscoveryService;
use BigHeads\Executor\Exception\OutputValidationError;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/** O job transporta apenas o recibo. Após uma interrupção, o transporte exige conferência manual. */
final class ExecuteDiscovery implements ShouldQueue
{
    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public readonly string $receiptId) {}

    public function handle(DiscoveryFactory $factory, CalculatorBriefing $briefing): void
    {
        $query = DB::table('turns')->where('receipt_id', $this->receiptId);
        $claimed = (clone $query)->where('state', 'queued')->update(['state' => 'running', 'updated_at' => now()]);
        if (! $claimed) {
            return;
        }

        $turn = $query->firstOrFail();
        if (! DB::table('conversations')->where('id', $turn->conversation_id)
            ->where('transport', $turn->transport)->where('project', CalculatorBriefing::PROJECT)->exists()
            || $turn->revision !== $briefing->revision) {
            throw new RuntimeException('A configuração do turno mudou antes de sua execução.');
        }
        $pause = null;
        if ($turn->reply_to !== null) {
            $encrypted = DB::table('turns')->where('conversation_id', $turn->conversation_id)
                ->where('specialist', $turn->specialist)->where('transport', $turn->transport)->where('revision', $turn->revision)
                ->where('state', 'needs_creator')->where('response_id', $turn->reply_to)->value('continuation');
            $pause = Crypt::decryptString($encrypted);
        }
        $text = $turn->message;
        if ($turn->specialist === DiscoveryService::SPECIALIST && $turn->reference !== null) {
            $card = json_encode($briefing->card($turn->reference), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
            $text .= "\n\nReferência no Briefing da calculadora ($turn->reference)\n".$card;
        }

        $briefing->prepareWorkspace();
        $discovery = $factory->forTurn($turn->transport, $turn->executor_config, $turn->specialist, $briefing);
        if ($discovery instanceof BriefingReviewService) {
            try {
                $result = $discovery->turn($text, $pause, $turn->reference);
            } catch (OutputValidationError $error) {
                // Houve resposta do modelo. Não repetir a chamada nem publicar conteúdo rejeitado.
                Log::warning('Resposta do Discovery recusada.', ['receipt' => $this->receiptId, 'error' => $error::class]);
                $this->publish('invalid', 'A resposta do Discovery não passou na verificação. O Briefing permanece intacto. Você pode iniciar uma nova entrevista.', null);

                return;
            }
        } else {
            $result = $discovery->turn($text, $pause);
        }
        $presentation = $result['presentation'] ?? [];
        if ($activity = $factory->activity()) {
            $presentation['activity'] = $activity;
        }
        $this->publish($result['status'], $result['text'], $result['continuation'], $presentation ?: null);
    }

    public function failed(?Throwable $error): void
    {
        Log::warning('Conferir entrega do Discovery.', [
            'receipt' => $this->receiptId, 'error' => $error ? $error::class : null,
        ]);
        $this->publish('uncertain', 'A execução foi interrompida. Confira o resultado antes de iniciar outra conversa. Recibo '.$this->receiptId.'.', null);
    }

    private function publish(string $state, string $text, ?string $continuation, ?array $presentation = null): void
    {
        DB::table('turns')->where('receipt_id', $this->receiptId)->whereIn('state', ['queued', 'running'])->update([
            'state' => $state, 'response' => $text, 'response_id' => (string) Str::uuid(),
            'presentation' => $presentation === null ? null : json_encode($presentation, JSON_THROW_ON_ERROR),
            'continuation' => $continuation === null ? null : Crypt::encryptString($continuation), 'updated_at' => now(),
        ]);
    }
}
