<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use JsonException;

/** Favoritos e perfis de autoria ficam privados por conta e projeto. Aplicar a identidade é uma ação separada. */
final class GitPortfolioPreferences
{
    public function __construct(private readonly GitRepositories $repositories) {}

    /** @throws GitReadException Em falha de armazenamento ou atualização concorrente das preferências. */
    public function settings(Project $project, ?array $input): array
    {
        $key = 'git-portfolio/'.hash('sha256', serialize([auth()->id(), $project->id, $project->path]));
        $storage = Storage::disk('local');
        $body = $storage->exists($key) ? $storage->get($key) : '';
        $token = hash('sha256', serialize([$key, $body]));
        if ($input === null) {
            if ($body === '') {
                return ['favorites' => [], 'profiles' => [], 'token' => $token];
            }
            try {
                [$scope, $values] = json_decode(Crypt::decryptString($body ?? ''), true, flags: JSON_THROW_ON_ERROR);
                if ($scope === $key) {
                    return $values + compact('token');
                }
            } catch (DecryptException|JsonException) {
                // Não repassar dados nem erros da cifra ao navegador.
            }
            throw new GitReadException('Não foi possível ler as preferências dos repositórios.');
        }
        $values = validator($input, [
            'favorites' => ['present', 'list', 'max:100'],
            'favorites.*' => ['string', 'distinct:strict', 'max:4096'],
            'profiles' => ['present', 'list', 'max:20'],
            'profiles.*' => ['array:label,name,email'],
            'profiles.*.label' => ['required', 'string', 'max:60', 'distinct:strict', 'not_regex:/[\p{Cc}]/u'],
            'profiles.*.name' => ['required', 'string', 'max:200', 'not_regex:/[\p{Cc}<>]/u'],
            'profiles.*.email' => ['required', 'string', 'max:254', 'regex:/\A[^\p{Cc}\s<>@]+@[^\p{Cc}\s<>@]+\z/u'],
        ], ['*' => 'Confira perfis e favoritos. Use até 20 perfis diferentes e 100 favoritos.'])->validate();
        if ($token !== ($input['token'] ?? null)) {
            throw new GitReadException('Outra sessão atualizou as preferências. Recarregue os repositórios.');
        }
        foreach ($values['favorites'] as $root) {
            $this->repositories->validatePath($root);
        }
        $next = Crypt::encryptString(json_encode([$key, $values], JSON_THROW_ON_ERROR));
        if (! $storage->put($key, $next, 'private')) {
            throw new GitReadException('Não foi possível salvar os perfis e os favoritos.');
        }

        return $values + ['token' => hash('sha256', serialize([$key, $next]))];
    }
}
