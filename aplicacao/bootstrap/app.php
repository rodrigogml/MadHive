<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // O túnel local termina o HTTPS. Host e porta continuam vindo do Host original.
        $middleware->trustProxies(at: ['127.0.0.1', '::1'], headers: Request::HEADER_X_FORWARDED_PROTO);
        // Pastas, identificadores SQL, senhas e filtros podem conter espaços significativos.
        $middleware->trimStrings(except: [
            'attachments.*.path', 'attachments.*.name',
            fn (Request $request) => $request->is('api/projects/*/files', 'api/projects/*/files/*', 'api/projects/*/git/*', 'api/databases', 'api/databases/*'),
        ]);
        // Texto vazio e texto ausente têm significados diferentes no editor e nos filtros da grade.
        $middleware->convertEmptyStringsToNull(except: [
            fn (Request $request) => $request->is('api/projects/*/files/save', 'api/projects/*/files/create', 'api/projects/*/git/local/*', 'api/projects/*/git/remote/*', 'api/databases/*/rows'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
