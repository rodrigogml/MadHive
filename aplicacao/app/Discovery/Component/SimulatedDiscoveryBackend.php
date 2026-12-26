<?php

declare(strict_types=1);

namespace App\Discovery\Component;

use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;

/**
 * Reproduz a pergunta de espaçamento sem acessar um modelo ou editar a calculadora.
 * O Discovery v1 reserva completed para um Briefing salvo. A simulação para em
 * continue, com a resposta do criador preservada no histórico do executor.
 */
final class SimulatedDiscoveryBackend implements ExecutionBackend
{
    public static function sessionId(string $executionId): string
    {
        return 'simulated:'.$executionId;
    }

    public function run(
        PreparedCall $call,
        ExecutorConfig $config,
        ?callable $onEvent = null,
        ?callable $isCancelled = null,
    ): BackendResult {
        if ($call->sessionId === null) {
            $response = [
                'result' => [
                    'status' => 'needs_creator',
                    'message_to_creator' => 'Na primeira abertura da janela, você prefere o espaçamento compacto ou confortável?',
                ],
                'summary' => 'Aguardando a preferência de espaçamento da calculadora.',
            ];
        } else {
            $response = [
                'result' => ['status' => 'continue'],
                'summary' => 'Ensaio encerrado. Sua resposta ficou registrada na conversa. O Briefing permanece sem alterações.',
            ];
        }

        return new BackendResult(
            rawResponse: json_encode($response, JSON_THROW_ON_ERROR),
            sessionId: self::sessionId($call->executionId),
        );
    }
}
