<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\DatabaseExplorer\Service\DatabaseSessions;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

final class SessionController
{
    public function create(): Response
    {
        return response()->view('auth.login')->withHeaders([
            'Cache-Control' => 'no-store, private',
            'X-Frame-Options' => 'DENY',
        ]);
    }

    /** Limita falhas por endereço de origem sem revelar se o e-mail tem cadastro. */
    public function store(Request $request): RedirectResponse
    {
        $input = $request->validate([
            'email' => ['bail', 'required', 'string', 'max:254', 'email'],
            'password' => ['bail', 'required', 'string', 'max:1024'],
            'remember' => ['sometimes', 'boolean'],
        ], [
            'email.*' => 'Informe um e-mail válido.',
            'password.*' => 'Informe sua senha.',
            'remember.boolean' => 'Confira a opção de manter o acesso.',
        ]);
        $key = 'login:'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return to_route('login')->onlyInput('email', 'remember')->withErrors([
                'email' => 'Muitas tentativas. Tente novamente em um minuto.',
            ]);
        }

        $credentials = ['email' => Str::lower($input['email']), 'password' => $input['password']];
        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, 60);

            return to_route('login')->onlyInput('email', 'remember')->withErrors([
                'email' => 'E-mail ou senha incorretos.',
            ]);
        }

        RateLimiter::clear($key);

        return redirect()->intended(route('home'));
    }

    /** Uma página restaurada só pode continuar na sessão em que foi aberta. */
    public function check(Request $request): Response
    {
        abort_unless(hash_equals($request->session()->token(), (string) $request->header('X-CSRF-TOKEN')), 419);

        return response()->noContent();
    }

    public function destroy(Request $request, DatabaseSessions $connections): RedirectResponse
    {
        // A indisponibilidade do cache não pode impedir a invalidação da sessão.
        rescue($connections->clear(...));
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login');
    }
}
