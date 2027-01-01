<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;
use Illuminate\Validation\ValidationException;

/**
 * Lê os ponteiros Git LFS v1 e verifica o conteúdo real por fluxo. Nenhum filtro do repositório
 * é executado. O índice guarda apenas o ponteiro e o objeto é compartilhado pelas worktrees.
 */
final class GitLfsObjects
{
    private const HEADER = "version https://git-lfs.github.com/spec/v1\n";

    private const PAGE = 1000;

    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly ProjectFilePreview $preview,
    ) {}

    public function limit(): int
    {
        return max(0, (int) config('madhive.git.lfs_bytes'));
    }

    /** Recusa inclusive um preparo em grupo antes que o git add possa incluir bytes reais no histórico. */
    public function guardStage(GitReader $git, array $paths): void
    {
        if (! $paths) {
            return;
        }
        if ($this->attributes($git, $paths) || $this->attributes($git, $paths, true)) {
            throw new GitReadException('Selecione os arquivos Git LFS separadamente em Arquivos grandes e SVN para preparar apenas o ponteiro.');
        }
    }

    private function attributes(GitReader $git, array $paths, bool $cached = false): array
    {
        $raw = $git->read(['check-attr', ...($cached ? ['--cached'] : []), '-z', '--stdin', 'filter'],
            input: implode("\0", $paths)."\0");
        $fields = explode("\0", $raw);
        $result = [];
        for ($i = 0; isset($fields[$i + 2]); $i += 3) {
            if ($fields[$i + 2] === 'lfs') {
                $result[$fields[$i]] = true;
            }
        }

        return $result;
    }

    /** A listagem evita calcular o hash dos objetos grandes. Essa verificação ocorre na inspeção individual. */
    public function inventory(GitReader $git, string $query, int $offset): array
    {
        $threshold = max(1, (int) config('madhive.preview.text'));
        $entries = [];
        $tracked = $git->read(['ls-files', '--stage', '-z']);
        $new = $git->read(['ls-files', '--others', '--exclude-standard', '-z']);
        foreach (explode("\0", $tracked) as $row) {
            if (preg_match('/\A100(?:644|755) ([a-f0-9]+) 0\t(.+)\z/s', $row, $match)) {
                $entries[$match[2]] = $match[1];
            }
        }
        foreach (explode("\0", $new) as $path) {
            if ($path !== '') {
                $entries[$path] = null;
            }
        }
        $paths = [];
        $skip = $offset;
        $more = false;
        foreach ($entries as $key => $oid) {
            $path = (string) $key;
            if (($query !== '' && mb_stripos($path, $query) === false) || ! mb_check_encoding($path, 'UTF-8')) {
                continue;
            }
            if ($skip-- > 0) {
                continue;
            }
            if (count($paths) === self::PAGE) {
                $more = true;
                break;
            }
            $paths[] = $path;
        }
        $attributes = $paths ? $this->attributes($git, $paths) : [];
        $pointers = $this->pointers($git, array_unique(array_filter(array_map(fn ($path) => $entries[$path], $paths))));
        $items = [];
        foreach ($paths as $path) {
            $pointer = $pointers[$entries[$path]] ?? null;
            $lfs = isset($attributes[$path]);
            try {
                $file = $this->disk($git, $path);
            } catch (GitReadException|ValidationException) {
                continue;
            }
            $bytes = is_file($file) ? @filesize($file) : null;
            if ($lfs || $pointer || $bytes >= $threshold) {
                $items[] = compact('path', 'bytes', 'lfs', 'pointer');
            }
        }

        return ['items' => $items, 'more' => $more, 'checked' => count($paths), 'threshold' => $threshold, 'limit' => $this->limit()];
    }

    /** Só lê blobs do tamanho permitido pelo formato de ponteiros. Não baixa objetos de clones parciais. */
    private function pointers(GitReader $git, array $ids): array
    {
        if (! $ids) {
            return [];
        }
        $sizes = $git->read(['cat-file', '--batch-check'], input: implode("\n", $ids)."\n");
        $candidates = [];
        foreach (explode("\n", $sizes) as $row) {
            if (preg_match('/^([a-f0-9]+) blob (\d+)$/', $row, $match) && $match[2] >= 120 && $match[2] <= 1024) {
                $candidates[] = $match[1];
            }
        }
        $result = [];
        if ($candidates) {
            $batch = $git->read(['cat-file', '--batch'], input: implode("\n", $candidates)."\n");
            $position = 0;
            foreach ($candidates as $hash) {
                $end = strpos($batch, "\n", $position);
                if ($end === false || ! preg_match('/^'.$hash.' blob (\d+)$/', substr($batch, $position, $end - $position), $match)) {
                    throw new GitReadException('Os objetos do índice mudaram. Atualize a consulta.');
                }
                $result[$hash] = $this->parse(substr($batch, $end + 1, (int) $match[1]));
                $position = $end + (int) $match[1] + 2;
            }
        }

        return $result;
    }

    private function parse(string $text): ?array
    {
        if (preg_match('~\Aversion https://git-lfs\.github\.com/spec/v1\noid sha256:([a-f0-9]{64})\nsize (0|[1-9][0-9]{0,17})\n\z~', $text, $match)) {
            return ['oid' => $match[1], 'size' => (int) $match[2]];
        }

        return null;
    }

    private function format(array $object): string
    {
        return self::HEADER.'oid sha256:'.$object['oid']."\nsize ".$object['size']."\n";
    }

    private function disk(GitReader $git, string $path): string
    {
        $this->repositories->validatePath($path);
        if ($path === '' || $this->preview->reader(basename($path), false, true)[0] === null) {
            throw new GitReadException('Escolha um arquivo permitido pelo MadEditor.');
        }
        $file = $git->directory;
        foreach (explode('/', $path) as $part) {
            if ($file !== $git->directory && (file_exists($file.'/.git') || ! is_dir($file))) {
                throw new GitReadException('Selecione um arquivo nesta cópia de trabalho.');
            }
            $file .= DIRECTORY_SEPARATOR.$part;
            if (is_link($file) || (file_exists($file) && realpath($file) !== $file)) {
                throw new GitReadException('O Git LFS não aceita caminhos redirecionados.');
            }
        }
        if (file_exists($file) && (! is_file($file) || ! is_readable($file) || (@lstat($file)['nlink'] ?? 0) !== 1)) {
            throw new GitReadException('Este item não é um arquivo regular disponível.');
        }

        return $file;
    }

    /** Vincula a prévia ao arquivo no disco, ao ponteiro preparado e à presença do objeto local. */
    public function inspect(GitReader $git, string $path): array
    {
        clearstatcache(true);
        $file = $this->disk($git, $path);
        $raw = $git->read(['ls-files', '--stage', '-z', '--', $path]);
        if ($raw !== '' && (! preg_match('/\A(100(?:644|755)) ([a-f0-9]+) 0\t(.+)\x00\z/s', $raw, $entry) || $entry[3] !== $path)) {
            throw new GitReadException('Selecione um arquivo regular sem conflito.');
        }
        if ($raw === '' && (! is_file($file) || $git->read(['ls-files', '--others', '--exclude-standard', '-z', '--', $path]) !== $path."\0")) {
            throw new GitReadException('O arquivo está ausente ou ignorado pelo Git.');
        }
        $mode = $entry[1] ?? (PHP_OS_FAMILY !== 'Windows' && is_executable($file) ? '100755' : '100644');
        $pointer = $raw === '' ? null : ($this->pointers($git, [$entry[2]])[$entry[2]] ?? null);
        $lfs = (bool) $this->attributes($git, [$path]);
        $bytes = is_file($file) ? @filesize($file) : null;
        $head = $bytes !== null ? @file_get_contents($file, length: 1025) : '';
        if ($head === false || $bytes === false) {
            throw new GitReadException('Não foi possível ler o arquivo.');
        }
        $onDisk = $this->parse($head);
        $irregular = str_starts_with($head, 'version https://git-lfs.github.com/') && ! $onDisk;
        $oid = $bytes !== null && ($onDisk || $bytes <= $this->limit()) ? @hash_file('sha256', $file) : null;
        if ($oid === false) {
            throw new GitReadException('Não foi possível conferir o conteúdo do arquivo.');
        }
        $object = $pointer && $pointer['size'] <= $this->limit() ? $this->location($git, $pointer['oid']) : null;
        $available = $object && $this->matches($object, $pointer);
        $corrupt = $object && ! $available && @lstat($object) !== false;
        $data = compact('path', 'mode', 'lfs', 'pointer', 'bytes', 'oid', 'onDisk', 'irregular', 'available', 'corrupt');
        $data['review'] = hash_hmac('sha256', serialize([auth()->id(), $git->directory, $raw, $data]), config('app.key'));
        $data['canStage'] = $lfs && $oid && $bytes > 0 && ! $onDisk && ! $irregular
            && ($oid !== ($pointer['oid'] ?? null) || (! $available && ! $corrupt));
        $data['canCheckout'] = $available && $pointer === $onDisk;
        $data['canCollapse'] = $available && $oid === $pointer['oid'] && $bytes === $pointer['size'];

        return $data;
    }

    /** Objetos só ocupam a árvore padrão do Git LFS, sem desvios definidos pela cópia de trabalho. */
    private function location(GitReader $git, string $oid, bool $create = false): string
    {
        if (! preg_match('/\A[a-f0-9]{64}\z/', $oid)) {
            throw new GitReadException('Identificador de objeto Git LFS inválido.');
        }
        $dir = $git->common ?? $git->metadata;
        foreach (['lfs', 'objects', substr($oid, 0, 2), substr($oid, 2, 2)] as $name) {
            $dir .= DIRECTORY_SEPARATOR.$name;
            if ($create && ! file_exists($dir) && ! @mkdir($dir, 0700)) {
                throw new GitReadException('Não foi possível reservar espaço para o objeto Git LFS.');
            }
            if (is_link($dir) || (file_exists($dir) && (realpath($dir) !== $dir || ! is_dir($dir)))) {
                throw new GitReadException('O armazenamento do Git LFS contém redirecionamentos.');
            }
        }

        return $dir.DIRECTORY_SEPARATOR.$oid;
    }

    private function matches(string $path, array $pointer): bool
    {
        clearstatcache(true);
        $stat = @lstat($path);

        return $stat && $stat['nlink'] === 1 && ! is_link($path) && is_file($path) && realpath($path) === $path
            && $stat['size'] === $pointer['size'] && @hash_file('sha256', $path) === $pointer['oid'];
    }

    /**
     * Confere novamente o próprio fluxo de envio após a negociação com o servidor.
     *
     * @return resource O chamador fecha o arquivo depois da transmissão.
     *
     * @throws GitReadException Se o objeto mudou durante a negociação.
     */
    public function openVerified(GitReader $git, array $pointer)
    {
        $path = $this->location($git, $pointer['oid']);
        $file = ! is_link($path) && is_file($path) && realpath($path) === $path ? @fopen($path, 'rb') : false;
        if ($file) {
            $info = fstat($file);
            $context = hash_init('sha256');
            if ($info && $info['nlink'] === 1 && $info['size'] === $pointer['size']
                && hash_update_stream($context, $file, $pointer['size'] + 1) === $pointer['size']
                && hash_final($context) === $pointer['oid'] && rewind($file)) {
                return $file;
            }
            fclose($file);
        }

        throw new GitReadException('O objeto Git LFS mudou durante a negociação. Atualize a consulta.');
    }

    /** Copia um fluxo sem carregar o arquivo inteiro na memória. O nome definitivo só é publicado após a verificação. */
    public function store(GitReader $git, array $pointer, callable $copy): void
    {
        $path = $this->location($git, $pointer['oid'], true);
        if ($this->matches($path, $pointer)) {
            return;
        }
        if (@lstat($path) !== false) {
            throw new GitReadException('O objeto local está corrompido ou inacessível. Confira o armazenamento Git LFS.');
        }
        $this->publish($path, $pointer, $copy, function () use ($git, $pointer, $path) {
            return $this->location($git, $pointer['oid']) === $path && @lstat($path) === false;
        });
    }

    public function change(GitReader $git, string $action, array $item): array
    {
        $git->guardWrite();
        $path = $item['path'];
        $file = $this->disk($git, $path);
        if ($action === 'large-stage') {
            if (! $item['canStage']) {
                throw new GitReadException('O arquivo não está disponível para preparo no Git LFS.');
            }
            $object = ['oid' => $item['oid'], 'size' => $item['bytes']];
            $this->store($git, $object, fn ($target) => $this->copy($file, $target, $object['size']));
            if (! $this->matches($file, $object)) {
                throw new GitReadException('O arquivo mudou durante o preparo. Confira a seleção.');
            }
            $hash = trim($git->write(['hash-object', '-w', '--stdin'], $this->format($object)));
            $git->write(['update-index', '-z', '--index-info'], $item['mode'].' '.$hash."\t".$path."\0");

            return ['message' => 'Ponteiro preparado. O conteúdo completo permanece no disco e no cache LFS.'];
        }
        $expand = $action === 'large-checkout';
        if (! ($expand ? $item['canCheckout'] : $action === 'large-collapse' && $item['canCollapse']) || ! ProjectFileWriter::canReplace($file)) {
            throw new GitReadException('O objeto ou o arquivo não está disponível para esta operação.');
        }
        $pointer = $item['pointer'];
        $text = $this->format($pointer);
        $desired = $expand ? $pointer : ['oid' => hash('sha256', $text), 'size' => strlen($text)];
        $source = $this->location($git, $pointer['oid']);
        $this->publish($file, $desired, fn ($target) => $expand ? $this->copy($source, $target, $pointer['size']) : fwrite($target, $text),
            fn () => $this->disk($git, $path) === $file && ProjectFileWriter::canReplace($file)
                && $this->matches($file, ['oid' => $item['oid'], 'size' => $item['bytes']]), @fileperms($file) & 0777);

        return ['message' => $expand ? 'Conteúdo do objeto recuperado no disco.' : 'Ponteiro restaurado no disco. O objeto está guardado no cache LFS.'];
    }

    private function copy(string $file, $target, int $size): void
    {
        $source = @fopen($file, 'rb');
        if (! $source) {
            throw new GitReadException('O arquivo de origem não está disponível.');
        }
        try {
            if (@stream_copy_to_stream($source, $target, $size + 1) !== $size) {
                throw new GitReadException('A cópia foi interrompida ou o arquivo mudou.');
            }
        } finally {
            fclose($source);
        }
    }

    private function publish(string $path, array $pointer, callable $copy, callable $current, int $mode = 0600): void
    {
        $tmp = dirname($path).DIRECTORY_SEPARATOR.'.mh-lfs-'.bin2hex(random_bytes(16));
        $stream = @fopen($tmp, 'xb');
        if (! $stream) {
            throw new GitReadException('Não foi possível criar o arquivo temporário.');
        }
        try {
            if (PHP_OS_FAMILY !== 'Windows' && ! @chmod($tmp, 0600)) {
                throw new GitReadException('Não foi possível proteger o arquivo temporário.');
            }
            $copy($stream);
            if (! @fflush($stream) || ! @fsync($stream)) {
                throw new GitReadException('Não foi possível concluir a gravação do objeto.');
            }
            fclose($stream);
            if ((PHP_OS_FAMILY !== 'Windows' && ! @chmod($tmp, $mode)) || ! $this->matches($tmp, $pointer)
                || ! $current() || ! @rename($tmp, $path)) {
                throw new GitReadException('O conteúdo não corresponde ao ponteiro ou o destino mudou. O arquivo anterior foi preservado.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
            if (is_file($tmp) && ! is_link($tmp)) {
                @unlink($tmp);
            }
        }
    }
}
