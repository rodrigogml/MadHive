<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFilePreview;

/**
 * Fornece dois conteúdos integrais ao MadEditor, sem aplicar filtros nem transformar quebras de linha.
 * Uma versão ausente tem texto nulo. Uma recusa de visualização também traz um aviso.
 */
final class GitComparison
{
    private const STAGES = ['index' => '0', 'base' => '1', 'ours' => '2', 'theirs' => '3'];

    public function __construct(
        private readonly ProjectFilePreview $preview,
        private readonly ProjectDirectory $directories,
        private readonly GitLocalRefs $refs,
    ) {}

    public function pair(GitReader $git, array $input): array
    {
        return [
            'before' => $this->version($git, $input['from'], $input['oldPath'] ?? $input['path']),
            'after' => $this->version($git, $input['to'], $input['path']),
        ];
    }

    private function version(GitReader $git, string $version, string $path): array
    {
        if ($version === 'empty') {
            return ['text' => null];
        }
        // A consulta histórica respeita inclusive as restrições que impedem a abertura hexadecimal.
        if ($this->preview->reader(basename($path), asText: false, asHex: true)[0] === null) {
            return ['text' => null, 'notice' => 'O MadEditor bloqueia a leitura deste arquivo.'];
        }
        $limit = min(2097152, max(0, (int) config('madhive.preview.text')));
        if ($version === 'disk') {
            return $this->disk($git, $path, $limit);
        }

        if (isset(self::STAGES[$version])) {
            if ($git->bare) {
                throw new GitReadException('Este repositório não tem área de preparação.');
            }
            $raw = $git->read(['ls-files', '-z', '--stage', '--', $path]);
            $blob = null;
            foreach (explode("\0", $raw) as $entry) {
                if ($entry === '') {
                    continue;
                }
                [$header, $name] = explode("\t", $entry, 2);
                [$mode, $oid, $stage] = explode(' ', $header);
                if ($name === $path && $stage === self::STAGES[$version]) {
                    $blob = $oid;
                    break;
                }
            }
            if ($blob === null) {
                return ['text' => null];
            }
        } else {
            $commit = str_starts_with($version, 'stash:')
                ? $this->refs->stashVersion($git, $version, $path)
                : $git->commitId($version);
            $raw = $git->read(['ls-tree', '-z', '--full-tree', $commit, '--', $path]);
            if ($raw === '') {
                return ['text' => null];
            }
            [$header, $name] = explode("\t", rtrim($raw, "\0"), 2);
            [$mode, , $blob] = explode(' ', $header);
            if ($name !== $path) {
                throw new GitReadException('Escolha um arquivo desta revisão.');
            }
        }
        if ($mode === '160000') {
            return ['text' => null, 'notice' => 'Submódulo na revisão '.$blob.'.'];
        }
        if (! in_array($mode, ['100644', '100755'], true)) {
            return ['text' => null, 'notice' => 'A comparação não segue links nem abre pastas.'];
        }
        $size = (int) trim($git->read(['cat-file', '-s', $blob]));
        if ($size > $limit) {
            return $this->tooLarge($size);
        }

        return $this->text($git->read(['cat-file', 'blob', $blob]));
    }

    private function disk(GitReader $git, string $path, int $limit): array
    {
        if ($git->bare) {
            throw new GitReadException('Este repositório não tem cópia de trabalho.');
        }
        $parts = explode('/', $path);
        $name = array_pop($parts);
        $parent = $git->directory;
        foreach ($parts as $part) {
            $parent = rtrim($parent, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$part;
            if (is_link($parent) || (is_dir($parent) && realpath($parent) !== $parent)) {
                throw new GitReadException('Não é possível seguir links no caminho do arquivo.');
            }
            if (! is_dir($parent)) {
                return ['text' => null];
            }
        }
        $file = rtrim($parent, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name;
        clearstatcache(true);
        if (is_link($file) || is_dir($file)) {
            return ['text' => null, 'notice' => 'A comparação não segue links nem abre pastas.'];
        }
        if (! file_exists($file)) {
            return ['text' => null];
        }
        if (PHP_OS_FAMILY === 'Windows') {
            $this->directories->validate($parent);
        }
        if (! is_file($file) || realpath($file) !== $file || ! is_readable($file)) {
            throw new GitReadException('O arquivo não está disponível para leitura.');
        }
        $size = @filesize($file);
        if ($size > $limit) {
            return $this->tooLarge($size);
        }
        $text = @file_get_contents($file, length: $limit + 1);
        if ($text === false || strlen($text) > $limit || strlen($text) !== $size) {
            throw new GitReadException('O arquivo mudou ou ficou indisponível. Atualize e tente novamente.');
        }

        return $this->text($text);
    }

    private function text(string $text): array
    {
        $size = strlen($text);
        if (str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8')) {
            // Apenas formatos raster identificados pelo conteúdo. Um SVG continua como texto inerte.
            $dimensions = @getimagesizefromstring($text);
            if ($dimensions && in_array($dimensions['mime'], ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/bmp'], true)
                && $dimensions[0] * $dimensions[1] <= 16000000) {
                return ['text' => null, 'size' => $size, 'notice' => 'Imagem binária.',
                    'image' => 'data:'.$dimensions['mime'].';base64,'.base64_encode($text)];
            }

            return ['text' => null, 'size' => $size, 'notice' => 'Arquivo binário ou texto em outra codificação.'];
        }

        return compact('text', 'size');
    }

    private function tooLarge(int $size): array
    {
        return ['text' => null, 'size' => $size, 'notice' => 'Arquivo acima do limite para comparação integral.'];
    }
}
