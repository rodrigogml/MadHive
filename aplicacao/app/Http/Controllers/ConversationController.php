<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Conversation\Service\ConversationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ConversationController
{
    public function __construct(private ConversationService $service) {}

    public function workspace(Request $request): JsonResponse
    {
        return response()->json($this->service->workspace($request->attributes->get('transport')));
    }

    public function show(Request $request, string $conversation): JsonResponse
    {
        return response()->json($this->service->history($conversation, $request->attributes->get('transport')));
    }

    public function submit(Request $request, string $conversation): JsonResponse
    {
        abort_unless($request->isJson(), 415);
        $input = $request->validate([
            'clientMessageId' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:4000'],
            'revision' => ['required', 'string', 'regex:/^[0-9a-f]{64}$/D'],
            'reference' => ['nullable', 'string', 'max:180'],
            'replyTo' => ['nullable', 'uuid'],
        ]);

        $receipt = $this->service->submit($conversation, $input, $request->attributes->get('transport'));

        return response()->json(['receiptId' => $receipt], 202);
    }
}
