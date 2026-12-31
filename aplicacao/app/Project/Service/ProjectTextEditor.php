<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use Illuminate\Http\JsonResponse;

/** Substitui um texto integral já existente sob o bloqueio de arquivos do projeto. */
final class ProjectTextEditor
{
    private const BOM = "\u{FEFF}";

    public function __construct(
        private ProjectFilePreview $files,
        private ProjectTextPreview $texts,
        private ProjectFileAccess $access,
    ) {}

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
            if (max(strlen($text), $stat['size']) > $limit) {
                return $this->tooLarge();
            }
            $original = @stream_get_contents($source, $limit + 1, 0);
            if ($original === false || strlen($original) !== $stat['size']) {
                return $this->changed();
            }
            if (! $this->texts->editableText($original) || ! $this->texts->editableText($text)) {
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
            $response = $this->texts->document($path, $kind, $text);
            $response->headers->set('X-Edit-Version', $this->texts->editVersion($project, $file, $text));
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
                if (! $this->stage($output, $temporary, $text) || ! $staged) {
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
        } finally {
            if (is_resource($source)) {
                fclose($source);
            }
        }
    }

    /** O arquivo foi criado em modo exclusivo na mesma pasta, para que a publicação use uma única troca de nome. */
    private function stage($output, string $temporary, string $text): bool
    {
        try {
            $complete = (PHP_OS_FAMILY === 'Windows' || @chmod($temporary, 0600))
                && @fwrite($output, $text) === strlen($text) && @fsync($output);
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
