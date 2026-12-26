<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Codex\Service\CodexAuthSession;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Autoriza apenas a conta do executor selecionado. A sessão web do MadHive permanece independente. */
final readonly class CodexAuthController
{
    public function __construct(private CodexAuthSession $session) {}

    public function start(Request $request): JsonResponse
    {
        return response()->json($this->session->start((string) $request->user()->getAuthIdentifier(), $this->installation($request)), 202);
    }

    public function show(Request $request, string $id): JsonResponse
    {
        return response()->json($this->session->status((string) $request->user()->getAuthIdentifier(), $id));
    }

    public function cancel(Request $request, string $id): JsonResponse
    {
        return response()->json($this->session->status((string) $request->user()->getAuthIdentifier(), $id, cancel: true));
    }

    public function logout(Request $request): JsonResponse
    {
        set_time_limit(120);

        return response()->json($this->session->logout($this->installation($request)));
    }

    private function installation(Request $request): string
    {
        return $request->validate(['installationId' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D']])['installationId'];
    }
}
