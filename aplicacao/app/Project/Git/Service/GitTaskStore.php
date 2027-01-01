<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use JsonException;

/**
 * Separa a organização da conta dos dados do Git. A árvore de dependências acompanha o repositório,
 * os trechos pertencem à branch de uma pasta e a cópia do índice pertence apenas àquela pasta.
 */
final class GitTaskStore
{
    private readonly string $key;

    public function __construct(string $project, string $directory, string $kind, ?string $branch = null)
    {
        $this->key = 'git-tasks/'.$kind.'/'.hash('sha256', serialize([auth()->id(), $project, $directory, $branch]));
    }

    public function load(array $empty = []): array
    {
        $disk = Storage::disk('local');
        if (! $disk->exists($this->key)) {
            return $empty;
        }
        try {
            [$scope, $data] = json_decode(Crypt::decryptString((string) $disk->get($this->key)), true, flags: JSON_THROW_ON_ERROR);
            if ($scope === $this->key && is_array($data)) {
                return $data;
            }
        } catch (DecryptException|JsonException) {
            // A mensagem de origem pode conter informações privadas do armazenamento.
        }

        throw new GitReadException('Não foi possível conferir os dados privados da tarefa.');
    }

    public function save(array $data): void
    {
        $encoded = Crypt::encryptString(json_encode([$this->key, $data], JSON_THROW_ON_ERROR));
        if (! Storage::disk('local')->put($this->key, $encoded, 'private')) {
            throw new GitReadException('Não foi possível guardar a organização das tarefas.');
        }
    }

    public function revision(array $data): string
    {
        return hash_hmac('sha256', serialize([$this->key, $data]), config('app.key'));
    }
}
