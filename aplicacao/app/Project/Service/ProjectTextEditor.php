<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use Illuminate\Http\JsonResponse;
use UnexpectedValueException;

/** Cria ou substitui um texto integral sob o bloqueio de arquivos do projeto. */
final class ProjectTextEditor
{
    private const BOM = "\u{FEFF}";

    public function __construct(
        private ProjectFilePreview $files,
        private ProjectTextPreview $texts,
        private ProjectFileAccess $access,
        private ProjectFileWriter $writer,
    ) {}

    /**
     * Cria sem substituir outro item. O texto já inclui a marca UTF-8 quando fornecida.
     * Uma colisão com arquivo editável permite confirmar a substituição por uma chamada separada a save.
     */
    public function create(Project $project, string $path, string $name, string $text, bool $asText): JsonResponse
    {
        $file = $this->writer->destination($project->path, $path, $name);
        [$kind, $limit] = $this->files->reader($name, $asText);
        if (! in_array($kind, ['text', 'markdown'], true)) {
            return $this->unsupported();
        }
        if (strlen($text) > $limit) {
            return $this->tooLarge();
        }
        if (! $this->texts->editableText($text)) {
            return $this->unsupported();
        }
        clearstatcache(true);
        if (@lstat($file) !== false) {
            return $this->collision($project, $path, $name, $limit);
        }
        $response = $this->document($project, $file, $path, $kind, $text)->setStatusCode(201);
        $folder = dirname($file);
        clearstatcache(true);
        if (@realpath($folder) !== $folder || ! (@fileperms($folder) & 0222) || ! is_writable($folder)) {
            return $this->denied();
        }
        // A reserva exclusiva impede substituir inclusive um item criado após a consulta inicial.
        $output = @fopen($file, 'xb');
        if (! $output) {
            clearstatcache(true);

            return @lstat($file) !== false ? $this->collision($project, $path, $name, $limit) : $this->denied();
        }
        $created = fstat($output);
        if (! $this->writeExclusive($output, $file, $text, $created)) {
            if ($created && $this->sameFile($file, $created)) {
                @unlink($file);
            }

            return $this->denied();
        }

        return $response;
    }

    /** Nunca envia o conteúdo do destino. Só uma leitura integral sob bloqueio pode oferecer a substituição. */
    private function collision(Project $project, string $path, string $name, int $limit): JsonResponse
    {
        $message = 'Já existe um item com esse nome na pasta.';
        try {
            $file = $this->access->paths($project, $path, [$name])[$name];
            $result = $this->withOriginal($file, $limit, function (string $original) use ($project, $file, $message) {
                return response()->json(['message' => $message, 'bom' => str_starts_with($original, self::BOM)], 409, [
                    'X-Edit-Version' => $this->texts->editVersion($project, $file, $original),
                ]);
            });
            if ($result->headers->has('X-Edit-Version')) {
                return $result;
            }
        } catch (UnexpectedValueException) {
            // Uma pasta, um link ou outro item inacessível também reserva o nome, sem permitir substituição.
        }

        return response()->json(['message' => $message], 409);
    }

    /**
     * Conserva a marca UTF-8 e as quebras recebidas. Recusa conteúdo parcial ou grande (413),
     * binário ou incompatível (415), alteração concorrente (409) e arquivo protegido (403).
     * A resposta é preparada antes da troca para que uma falha de renderização preserve o original.
     */
    public function save(Project $project, string $path, string $name, string $text, string $version, bool $asText): JsonResponse
    {
        [$file, $kind, $limit] = $this->files->resolve($project, $path, $name, $asText);
        if (! in_array($kind, ['text', 'markdown'], true)) {
            return $this->unsupported();
        }

        return $this->withOriginal($file, $limit, function (string $original, $source, array $stat) use (
            $project, $path, $name, $file, $kind, $limit, $version, $text
        ) {
            if (strlen($text) > $limit) {
                return $this->tooLarge();
            }
            if (! $this->texts->editableText($text)) {
                return $this->unsupported();
            }
            if (! hash_equals($this->texts->editVersion($project, $file, $original), $version)) {
                return $this->changed();
            }
            // O editor enviou o conteúdo sem a marca original. Um U+FEFF digitado faz parte do texto.
            if (str_starts_with($original, self::BOM)) {
                $text = self::BOM.$text;
            }
            if (strlen($text) > $limit) {
                return $this->tooLarge();
            }
            $response = $this->document($project, $file, $path, $kind, $text);
            if ($text === $original) {
                return $response;
            }

            $temporary = dirname($file).DIRECTORY_SEPARATOR.'.mh-'.bin2hex(random_bytes(16)).'.tmp';
            $output = @fopen($temporary, 'xb');
            if (! $output) {
                return $this->denied();
            }
            $published = false;
            $staged = fstat($output);
            try {
                if (! $this->writeExclusive($output, $temporary, $text, $staged)) {
                    return $this->denied();
                }
                // Repete a validação da árvore, inclusive junções no Windows, depois de gravar o temporário.
                if ($this->access->paths($project, $path, [$name])[$name] !== $file
                    || ! $this->sameFile($temporary, $staged) || @file_get_contents($temporary, length: strlen($text) + 1) !== $text
                    || ! ProjectFileWriter::canReplace($file) || @stream_get_contents($source, $limit + 1, 0) !== $original) {
                    return $this->changed();
                }
                if (PHP_OS_FAMILY === 'Windows') {
                    // O PHP abre o arquivo sem compartilhamento para exclusão. O bloqueio do projeto continua ativo.
                    fclose($source);
                } elseif (! @chmod($temporary, $stat['mode'] & 0777)) {
                    return $this->denied();
                }
                if (! $this->sameFile($file, $stat) || @filesize($file) !== $stat['size']) {
                    return $this->changed();
                }
                $published = @rename($temporary, $file);

                return $published ? $response : $this->denied();
            } finally {
                if (! $published && $staged && $this->sameFile($temporary, $staged)) {
                    @unlink($temporary);
                }
            }
        });
    }

    private function document(Project $project, string $file, string $path, string $kind, string $text): JsonResponse
    {
        $response = $this->texts->document($path, $kind, $text);
        $response->headers->set('X-Edit-Version', $this->texts->editVersion($project, $file, $text));

        return $response;
    }

    /** Compartilha a verificação de substituição com a confirmação de colisão. */
    private function withOriginal(string $file, int $limit, callable $operation): JsonResponse
    {
        if (! ProjectFileWriter::canReplace($file)) {
            return $this->denied();
        }
        $source = @fopen($file, 'r+b');
        if (! $source) {
            return $this->denied();
        }
        try {
            if (! @flock($source, LOCK_EX | LOCK_NB)) {
                return response()->json(['message' => 'O arquivo está em uso. Aguarde e tente salvar novamente.'], 409);
            }
            $stat = fstat($source);
            if (! $stat || ! $this->sameFile($file, $stat)) {
                return $this->changed();
            }
            if ($stat['size'] > $limit) {
                return $this->tooLarge();
            }
            $original = @stream_get_contents($source, $limit + 1, 0);
            if ($original === false || strlen($original) !== $stat['size']) {
                return $this->changed();
            }
            if (! $this->texts->editableText($original)) {
                return $this->unsupported();
            }

            return $operation($original, $source, $stat);
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }

    /** O destino recém-criado e o temporário da substituição exigem escrita integral e sincronização em disco. */
    private function writeExclusive($output, string $file, string $text, array|false $created): bool
    {
        try {
            $complete = $created && $this->sameFile($file, $created) && @flock($output, LOCK_EX | LOCK_NB)
                && (PHP_OS_FAMILY === 'Windows' || @chmod($file, 0600))
                && @fwrite($output, $text) === strlen($text) && @fsync($output) && $this->sameFile($file, $created);
        } finally {
            $closed = @fclose($output);
        }

        return $complete && $closed;
    }

    private function sameFile(string $file, array $opened): bool
    {
        clearstatcache(true);
        $current = @lstat($file);

        return $current && $current['nlink'] === 1 && @realpath($file) === $file && ! is_link($file)
            && $opened['dev'] === $current['dev'] && $opened['ino'] === $current['ino'];
    }

    private function changed(): JsonResponse
    {
        return response()->json(['message' => 'O arquivo mudou desde a abertura. Confira a versão atual antes de salvar novamente.'], 409);
    }

    private function unsupported(): JsonResponse
    {
        return response()->json(['message' => 'Só é possível salvar documentos de texto e Markdown completos em UTF-8.'], 415);
    }

    private function tooLarge(): JsonResponse
    {
        return response()->json(['message' => 'O arquivo excede o limite de edição integral deste formato.'], 413);
    }

    private function denied(): JsonResponse
    {
        return response()->json(['message' => 'Não foi possível salvar. Confira as permissões do arquivo e da pasta.'], 403);
    }
}
