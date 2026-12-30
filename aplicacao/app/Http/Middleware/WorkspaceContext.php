<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** A rota escolhe o transporte do especialista. A sessão define o acesso à área de trabalho. */
final class WorkspaceContext
{
    public function handle(Request $request, Closure $next, ?string $transport = null): Response
    {
        $transport ??= config('madhive.transport');
        if (! $request->isMethodSafe() && ($transport === 'codex' || $request->is('api/projects', 'api/projects/*', 'api/project-folders/*'))) {
            if ($request->routeIs('projects.files.upload')) {
                $type = explode(';', $request->header('Content-Type', ''), 2)[0];
                abort_unless(strtolower(trim($type)) === 'multipart/form-data', 415, 'Use o formulário de envio de arquivos.');
            } else {
                abort_unless($request->isJson(), 415, 'A operação requer uma solicitação em JSON.');
            }
            abort_if($request->headers->has('Origin')
                && $request->headers->get('Origin') !== $request->getSchemeAndHttpHost(),
                403, 'A origem da solicitação difere do endereço do MadHive. Confira o endereço de acesso e a configuração do proxy.');
        }
        $request->attributes->set('transport', $transport);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Frame-Options', 'DENY');

        return $response;
    }
}
