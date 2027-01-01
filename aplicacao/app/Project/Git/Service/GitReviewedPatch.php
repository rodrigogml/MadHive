<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/**
 * Restringe patches ao formato unificado de arquivos regulares, com uma entrada por destino.
 * O próprio Git confere o formato, a lista de caminhos e a aplicabilidade antes de gravar no disco.
 */
final class GitReviewedPatch
{
    private const MAX_BYTES = 1048576;

    public function __construct(
        private readonly GitIndex $index,
        private readonly GitComparison $comparison,
    ) {}

    /** Produz uma diferença sem gravar blobs ou usar um índice temporário. */
    public function export(GitReader $git, array $paths, string $source): array
    {
        $this->guardPaths($git, $paths);
        $untracked = [];
        if ($source !== 'staged') {
            $untracked = array_filter(explode("\0", $git->read(['ls-files', '--others', '--exclude-standard', '-z', '--', ...$paths])),
                static fn ($item) => $item !== '');
        }
        $range = match ($source) {
            'staged' => ['--cached'],
            'total' => ['HEAD'],
            'disk' => [],
        };
        $patch = $git->read(['-c', 'core.quotePath=false', 'diff', '--no-color', '--no-ext-diff', '--no-textconv',
            '--no-renames', '--no-relative', '--src-prefix=a/', '--dst-prefix=b/', '--unified=3', ...$range, '--', ...$paths]);
        foreach ($untracked as $path) {
            if (! in_array($path, $paths, true)) {
                throw new GitReadException('Escolha arquivos individuais para guardar as alterações.');
            }
            $content = $this->comparison->pair($git, ['from' => 'empty', 'to' => 'disk', 'path' => $path])['after'];
            if ($content['text'] === null || $content['text'] === '') {
                throw new GitReadException('Escolha novos arquivos com conteúdo textual em UTF-8.');
            }
            $text = $content['text'];
            $count = substr_count($text, "\n") + (int) ! str_ends_with($text, "\n");
            $patch .= "diff --git a/$path b/$path\nnew file mode 100644\n--- /dev/null\n+++ b/$path\t\n@@ -0,0 +1,$count @@\n";
            $patch .= preg_replace('/^/m', '+', $text);
            if (! str_ends_with($text, "\n")) {
                $patch .= "\n\\ No newline at end of file\n";
            }
            $this->checkSize($patch);
        }
        if ($patch === '') {
            throw new GitReadException('Não há diferenças na origem selecionada.');
        }
        $files = $this->inspect($git, $patch);
        if (array_diff(array_column($files, 'path'), $paths)) {
            throw new GitReadException('A comparação envolve outros caminhos. Revise a seleção.');
        }

        return compact('patch', 'files');
    }

    /**
     * A lista recebida do Git deve coincidir com os cabeçalhos validados, inclusive a ordem.
     * Renomeações, cópias, links, binários e mudanças de modo exigem operações próprias.
     *
     * @throws GitReadException Para sintaxe ambígua, caminhos redirecionados ou um conjunto que exceda os limites.
     */
    public function inspect(GitReader $git, string $patch): array
    {
        $this->checkSize($patch);
        $parts = preg_split('/(?=^diff --git )/m', $patch, flags: PREG_SPLIT_NO_EMPTY);
        if (! $parts || count($parts) > 50 || ! str_ends_with($patch, "\n")) {
            throw new GitReadException('Informe de 1 a 50 arquivos em formato unificado e termine o patch com uma quebra de linha.');
        }
        $paths = [];
        $changes = [];
        foreach ($parts as $part) {
            $offset = strpos($part, "\n@@ ");
            if (! $offset || ! preg_match('~\A(?:diff --git ([^\n]+)\n)?(?:(new file|deleted file) mode 100644\n)?'
                .'(?:index [0-9a-f]+\.\.[0-9a-f]+(?: 100(?:644|755))?\n)?--- ([^\t\n]+)\t?\n\+\+\+ ([^\t\n]+)\t?\z~',
                substr($part, 0, $offset), $headers)) {
                throw new GitReadException('Use um patch unificado de texto, sem troca de modo, links, binários nem renomeações.');
            }
            [, $diff, $mode, $old, $new] = $headers;
            $path = substr($mode === 'new file' ? $new : $old, 2);
            if ($path === '' || trim($path) !== $path || strlen($path) > 4096
                || preg_match('/[\x00-\x1f\x7f"]/', $path) || ($diff !== '' && $diff !== "a/$path b/$path")
                || $old !== ($mode === 'new file' ? '/dev/null' : 'a/'.$path)
                || $new !== ($mode === 'deleted file' ? '/dev/null' : 'b/'.$path)
                || preg_match('/^(?!@@ |[ +\-]|\\\\ No newline at end of file$)./m', substr($part, $offset + 1))) {
                throw new GitReadException('Os destinos do patch não são compatíveis com uma alteração simples de arquivos.');
            }
            $paths[] = $path;
            $changes[] = match ($mode) {
                'new file' => 'create',
                'deleted file' => 'delete',
                default => 'modify',
            };
        }
        $this->guardPaths($git, $paths);
        $rows = $git->write(['apply', '--numstat', '-z', '-p1', '--whitespace=nowarn', '-'], $patch);
        $files = [];
        foreach (explode("\0", rtrim($rows, "\0")) as $item) {
            if (! preg_match('/\A(\d+)\t(\d+)\t(.+)\z/', $item, $record)) {
                throw new GitReadException('Não foi possível confirmar o impacto do patch de texto.');
            }
            $files[] = ['path' => $record[3], 'change' => $changes[count($files)] ?? null,
                'added' => (int) $record[1], 'removed' => (int) $record[2]];
        }
        if ($paths !== array_column($files, 'path')) {
            throw new GitReadException('O Git identificou alvos diferentes dos indicados no patch.');
        }

        return $files;
    }

    /** Recalcula a prévia sob bloqueio e exige correspondência de todos os destinos conferidos pelo usuário. */
    public function apply(GitReader $git, string $patch, bool $reverse, ?array $confirmation): array
    {
        $files = $this->inspect($git, $patch);
        $paths = array_column($files, 'path');
        $args = ['apply', '-p1', '--whitespace=nowarn', ...($reverse ? ['--reverse'] : [])];
        $git->write([...$args, '--check', '-'], $patch);
        $review = hash('sha256', serialize([$patch, $reverse, $this->index->diskReview($git, $paths)]));
        if ($confirmation === null) {
            return compact('review', 'files', 'paths', 'reverse');
        }
        if ($paths !== ($confirmation['paths'] ?? null) || ($confirmation['review'] ?? null) !== $review) {
            throw new GitReadException('O patch ou um dos arquivos mudou. Confira novamente os destinos.');
        }
        $git->write([...$args, '-'], $patch);

        return ['message' => $reverse ? 'Patch revertido no disco.' : 'Patch aplicado no disco.'];
    }

    private function checkSize(string $patch): void
    {
        if (strlen($patch) > self::MAX_BYTES || str_contains($patch, "\0") || ! mb_check_encoding($patch, 'UTF-8')) {
            throw new GitReadException('O patch deve ser um texto UTF-8 de até 1 MiB.');
        }
    }

    /** Uma subpasta com Git próprio deve ser aberta pelo seletor de repositórios. */
    public function guardPaths(GitReader $git, array $paths): void
    {
        $names = PHP_OS_FAMILY === 'Windows' ? array_map(mb_strtolower(...), $paths) : $paths;
        if (count(array_unique($names)) !== count($paths) || strlen(implode('', $paths)) > 12000) {
            throw new GitReadException('Reduza os caminhos ou remova os destinos repetidos.');
        }
        $this->index->diskReview($git, $paths);
        foreach ($paths as $path) {
            $folder = $git->directory;
            $parts = explode('/', $path);
            array_pop($parts);
            foreach ($parts as $part) {
                $folder .= DIRECTORY_SEPARATOR.$part;
                if (@lstat($folder.'/.git') || (is_file($folder.'/HEAD') && is_dir($folder.'/objects') && is_dir($folder.'/refs'))) {
                    throw new GitReadException('Abra o repositório interno para trabalhar neste caminho.');
                }
            }
        }
    }
}
