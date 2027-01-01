<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use JsonException;

/**
 * Guarda listas, patches e instantâneos privados fora do Git. Os registros são imutáveis e vinculados
 * à conta, ao projeto e à cópia de trabalho, inclusive dentro do conteúdo autenticado.
 */
final class GitShelfStore
{
    private readonly string $folder;

    public function __construct(string $project, GitReader $git)
    {
        $this->folder = 'git-shelves/'.hash('sha256', serialize([auth()->id(), $project, $git->directory]));
    }

    /** Retorna apenas o catálogo. A leitura integral de um item requer uma escolha explícita. */
    public function catalog(): array
    {
        $items = [];
        foreach ($this->keys() as $key) {
            $items[] = $this->get(basename($key), false);
        }
        usort($items, static fn ($a, $b) => strcmp($b['date'], $a['date']));

        return $items;
    }

    /** @throws GitReadException Se não houver espaço ou o servidor não conseguir persistir a entrada. */
    public function put(string $kind, string $name, array $paths, ?string $body = null): string
    {
        if (count($this->keys()) >= 50) {
            throw new GitReadException('O acervo atingiu 50 entradas. Exporte o que deseja conservar e remova uma entrada antes de prosseguir.');
        }
        $id = bin2hex(random_bytes(16));
        $date = now()->toISOString();
        $key = $this->folder.'/'.$id;
        $entry = compact('id', 'kind', 'date', 'name', 'paths');
        // Uma linha de catálogo permite listar a coleção sem ler nem decifrar até 50 arquivos inteiros.
        $contents = Crypt::encryptString(json_encode([$key, $entry], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR))."\n";
        if ($body !== null) {
            $contents .= Crypt::encryptString($key."\0".$body);
        }
        if (! Storage::disk('local')->put($key, $contents, 'private')) {
            throw new GitReadException('Não foi possível guardar a entrada no acervo privado.');
        }

        return $id;
    }

    /** @throws GitReadException Se a entrada tiver sido removida, alterada ou pertencer a outra conta ou pasta. */
    public function get(string $id, bool $includeBody = true): array
    {
        if (! preg_match('/\A[a-f0-9]{32}\z/', $id)) {
            throw new GitReadException('Escolha uma entrada do acervo.');
        }
        $key = $this->folder.'/'.$id;
        $stream = Storage::disk('local')->readStream($key);
        if (! $stream) {
            throw new GitReadException('A entrada não está mais disponível.');
        }
        try {
            $line = fgets($stream, 262144);
            if ($line && str_ends_with($line, "\n")) {
                [$scope, $entry] = json_decode(Crypt::decryptString(rtrim($line)), true, flags: JSON_THROW_ON_ERROR);
                if ($scope === $key && $entry['id'] === $id) {
                    if (! $includeBody || $entry['kind'] === 'list') {
                        return $entry;
                    }
                    $text = Crypt::decryptString(stream_get_contents($stream, 6291456) ?: '');
                    if (str_starts_with($text, $key."\0")) {
                        return $entry + ['body' => substr($text, strlen($key) + 1)];
                    }
                }
            }
        } catch (DecryptException|JsonException) {
            // Não incluir o registro nem as mensagens internas da criptografia na resposta.
        } finally {
            fclose($stream);
        }

        throw new GitReadException('Não foi possível conferir a procedência da entrada privada.');
    }

    public function delete(string $id): void
    {
        $this->get($id, false);
        if (! Storage::disk('local')->delete($this->folder.'/'.$id)) {
            throw new GitReadException('A entrada não pôde ser removida.');
        }
    }

    private function keys(): array
    {
        return array_values(array_filter(Storage::disk('local')->files($this->folder),
            static fn ($file) => preg_match('/\A[a-f0-9]{32}\z/', basename($file))));
    }
}
