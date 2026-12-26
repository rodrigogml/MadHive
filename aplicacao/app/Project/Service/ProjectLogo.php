<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use Illuminate\Validation\ValidationException;

/** O cliente pode manter a imagem atual, removê-la ou enviar pixels. Nenhum endereço recebido é consultado. */
final class ProjectLogo
{
    private const MAX_BYTES = 1_048_576;

    private const MAX_SIDE = 4096;

    public function apply(Project $project, ?string $logo): void
    {
        if ($logo === $project->logo) {
            return;
        }
        if ($logo === null) {
            $project->logo = null;
            $project->logo_data = null;

            return;
        }

        if (! preg_match('~\Adata:(image/(?:png|jpeg|webp));base64,~D', $logo, $matches)) {
            throw ValidationException::withMessages(['logo' => 'Escolha uma imagem PNG, JPEG ou WebP.']);
        }

        $base64 = substr($logo, strlen($matches[0]));
        if (strlen($base64) > 4 * (int) ceil(self::MAX_BYTES / 3)) {
            throw ValidationException::withMessages(['logo' => 'A imagem deve ter no máximo 1 MiB.']);
        }
        $bytes = base64_decode($base64, true);
        if ($bytes === false || $bytes === '' || base64_encode($bytes) !== $base64) {
            throw ValidationException::withMessages(['logo' => 'Não foi possível ler a imagem enviada.']);
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw ValidationException::withMessages(['logo' => 'A imagem deve ter no máximo 1 MiB.']);
        }
        $info = @getimagesizefromstring($bytes);
        if (! $info || $info['mime'] !== $matches[1]) {
            throw ValidationException::withMessages(['logo' => 'O conteúdo da imagem não corresponde ao formato informado.']);
        }
        if ($info[0] > self::MAX_SIDE || $info[1] > self::MAX_SIDE) {
            throw ValidationException::withMessages(['logo' => 'A imagem deve ter no máximo 4096 pixels de largura e altura.']);
        }
        if (! function_exists('imagecreatefromstring')) {
            abort(503, 'O servidor precisa da extensão GD do PHP para validar imagens.');
        }
        if (! @imagecreatefromstring($bytes)) {
            throw ValidationException::withMessages(['logo' => 'A imagem está incompleta ou corrompida. Escolha outra imagem.']);
        }

        $project->logo = '/api/projects/'.$project->id.'/logo?v='.hash('sha256', $bytes);
        $project->logo_data = $logo;
    }
}
