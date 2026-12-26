<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Project\Service\ProjectDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Navegação e verificação explícita da pasta antes de salvar o projeto. */
final class ProjectDirectoryController
{
    public function browse(Request $request, ProjectDirectory $directory): JsonResponse
    {
        $input = $request->validate([
            'path' => ['nullable', 'string', 'max:4096'],
            'offset' => ['sometimes', 'integer:strict', 'min:0'],
        ], [
            'path.*' => 'Informe um caminho de pasta com até 4096 caracteres.',
            'offset.*' => 'A posição na lista de pastas é inválida.',
        ]);

        return response()->json($directory->browse($input['path'] ?? null, $input['offset'] ?? 0));
    }

    public function check(Request $request, ProjectDirectory $directory): JsonResponse
    {
        $input = $request->validate([
            'path' => ['required', 'string', 'max:4096'],
        ], ['path.*' => 'Informe o caminho da pasta no servidor.']);

        return response()->json(['path' => $directory->validate($input['path'])]);
    }
}
