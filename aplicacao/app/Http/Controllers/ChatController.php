<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Conversation\Service\ChatService;
use App\Knowledge\Exception\CardReviewChanged;
use App\Project\Service\ProjectFileAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ChatController
{
    public function __construct(private ChatService $chat) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['conversations' => $this->chat->conversations($request->user()->id)]);
    }

    public function show(Request $request, string $conversation): JsonResponse
    {
        return response()->json($this->chat->history($request->user()->id, strtolower($conversation)));
    }

    public function submit(Request $request, string $conversation): JsonResponse
    {
        abort_if(array_diff(array_keys($request->all()), ['clientMessageId', 'text', 'replyTo', 'reference', 'attachments']),
            422, 'Envie a mensagem e, quando houver, referências ou anexos.');
        $input = $request->validate([
            'clientMessageId' => ['required', 'uuid'],
            'text' => ['required', 'string', 'max:8000', 'regex:/\S/u', 'not_regex:/\x00/'],
            'replyTo' => ['nullable', 'uuid'],
            'reference' => ['sometimes', 'array:id,revision', 'required_array_keys:id,revision'],
            'reference.id' => ['required_with:reference', 'string', 'max:180'],
            'reference.revision' => ['required_with:reference', 'string', 'regex:/^[0-9a-f]{64}$/D'],
            'attachments' => ['sometimes', 'array', 'list', 'min:1', 'max:'.ProjectFileAccess::CHAT_FILE_LIMIT],
            'attachments.*' => ['array:project,path,name', 'required_array_keys:project,path,name'],
            'attachments.*.project' => ['required', 'string', 'max:36'],
            'attachments.*.path' => ['nullable', 'string', 'max:4096'],
            'attachments.*.name' => ['required', 'string', 'max:4096'],
        ], [
            'text.required' => 'Escreva uma mensagem para a Hexa.',
            'text.regex' => 'Escreva uma mensagem para a Hexa.',
            'text.not_regex' => 'Remova o caractere nulo da mensagem.',
            'text.max' => 'A mensagem pode ter até 8.000 caracteres.',
            'reference.*' => 'Confira a referência do cartão antes de enviar.',
            'attachments.*' => 'Confira os anexos. O Chat aceita até 10 arquivos por envio.',
        ]);
        try {
            $receipt = $this->chat->submit(
                $request->user()->id, strtolower($conversation), strtolower($input['clientMessageId']),
                $input['text'], isset($input['replyTo']) ? strtolower($input['replyTo']) : null,
                $input['reference'] ?? null,
                $input['attachments'] ?? [],
            );
        } catch (CardReviewChanged $exception) {
            return response()->json(['code' => 'reference_changed', 'message' => $exception->getMessage()], 409);
        }

        return response()->json(['receiptId' => $receipt], 202);
    }
}
