<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Conversation\Service\ChatProposalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final readonly class ChatProposalController
{
    public function __construct(private ChatProposalService $proposals) {}

    public function show(Request $request, string $conversation, string $response): JsonResponse
    {
        return response()->json($this->proposals->compare(
            $request->user()->id, strtolower($conversation), strtolower($response),
        ));
    }

    public function decide(Request $request, string $conversation, string $response): JsonResponse
    {
        abort_if($request->query->count() || array_diff(array_keys($request->all()), ['comparisonId', 'decision']),
            422, 'Envie apenas o identificador da comparação e a decisão.');
        $input = $request->validate([
            'comparisonId' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
            'decision' => ['required', 'string', 'in:approved,declined'],
        ], [
            'comparisonId.*' => 'Reabra a comparação para confirmar a proposta.',
            'decision.*' => 'Informe se deseja aprovar ou recusar a proposta.',
        ]);

        return response()->json($this->proposals->decide(
            $request->user()->id, strtolower($conversation), strtolower($response),
            $input['comparisonId'], $input['decision'],
        ));
    }

    public function publish(Request $request, string $conversation, string $response): JsonResponse
    {
        abort_if($request->query->count() || array_keys($request->all()) !== ['comparisonId'],
            422, 'Envie apenas o identificador da comparação aprovada.');
        $input = $request->validate([
            'comparisonId' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
        ], ['comparisonId.*' => 'Reabra a comparação para confirmar a publicação.']);

        return response()->json($this->proposals->publish(
            $request->user()->id, strtolower($conversation), strtolower($response), $input['comparisonId'],
        ));
    }
}
