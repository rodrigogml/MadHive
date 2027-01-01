<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;

/** Recupera os bytes de um arquivo regular sem preparar o resultado nem seguir redirecionamentos. */
final class GitFileRecovery
{
    private const LIMIT = 2097152;

    public function __construct(
        private readonly GitReviewedPatch $patches,
        private readonly GitRepositories $repositories,
        private readonly ProjectFilePreview $preview,
        private readonly ProjectFileWriter $writer,
    ) {}

    /** Guarda uma cópia independente de commits, da preparação e dos salvamentos posteriores. */
    public function snapshot(GitReader $git, GitShelfStore $store, string $path, string $name): string
    {
        $this->patches->guardPaths($git, [$path]);
        $body = $this->read($this->destination($git, $path));
        if ($body === null) {
            throw new GitReadException('Selecione um arquivo existente para guardar o instantâneo.');
        }

        return $store->put('snapshot', $name, [$path], base64_encode($body));
    }

    /**
     * @throws GitReadException Se o destino reservado como cópia já existir ou a prévia deixar de representar os bytes.
     */
    public function recover(GitReader $git, GitShelfStore $store, array $data, bool $save): array
    {
        $path = $data['path'];
        $this->repositories->validatePath($path);
        if ($this->preview->reader(basename($path), false, true)[0] === null) {
            throw new GitReadException('A origem está protegida pelo MadEditor.');
        }
        if (isset($data['id'])) {
            $item = $store->get($data['id']);
            if ($item['kind'] !== 'snapshot' || $item['paths'] !== [$path]) {
                throw new GitReadException('Selecione o instantâneo do arquivo indicado.');
            }
            $bytes = base64_decode($item['body'], true);
            $origin = $item['name'];
        } else {
            $hash = $git->commitId($data['hash']);
            $row = $git->read(['ls-tree', '-z', '--full-tree', $hash, '--', $path]);
            if (! preg_match('/\A100(?:644|755) blob ([a-f0-9]+)\t(.+)\x00\z/s', $row, $record) || $record[2] !== $path) {
                throw new GitReadException('A revisão escolhida não contém esse arquivo regular.');
            }
            if ((int) trim($git->read(['cat-file', '-s', $record[1]])) > self::LIMIT) {
                throw new GitReadException('A recuperação aceita arquivos de até 2 MiB.');
            }
            $bytes = $git->read(['cat-file', 'blob', $record[1]]);
            $origin = substr($hash, 0, 8);
        }

        $target = $data['copy'] ?? $path;
        $this->patches->guardPaths($git, [$target]);
        $destination = $this->destination($git, $target);
        $old = $this->read($destination);
        if (isset($data['copy']) && ($old !== null || $target === $path)) {
            throw new GitReadException('Escolha outro nome livre para a cópia.');
        }
        $review = hash('sha256', serialize([$origin, $path, $target, $old, $bytes]));
        if (! $save) {
            return [
                'paths' => [$target], 'review' => $review, 'exists' => $old !== null, 'same' => $old === $bytes,
                'before' => $this->describe($old, 'Disco'), 'after' => $this->describe($bytes, $origin),
            ];
        }
        if ($old === $bytes || ($data['review'] ?? null) !== $review || ($data['paths'] ?? null) !== [$target]) {
            throw new GitReadException('A prévia não corresponde à operação. Confira o arquivo novamente.');
        }
        $git->guardWrite();
        if ($old !== null) {
            $store->put('snapshot', 'Antes de recuperar · '.$origin, [$target], base64_encode($old));
        }
        $this->publish($git, $target, $destination, $bytes, $old);

        return ['message' => $old === null ? 'Arquivo recuperado em '.$target.'.'
            : 'Versão recuperada. O conteúdo anterior foi guardado na linha do tempo local.'];
    }

    private function describe(?string $bytes, string $label): array
    {
        $size = strlen($bytes ?? '');
        $content = ['label' => $label, 'size' => $size];
        if ($bytes !== null && (str_contains($bytes, "\0") || ! mb_check_encoding($bytes, 'UTF-8'))) {
            return $content + ['text' => null, 'notice' => 'Arquivo binário ou texto em outra codificação.'];
        }

        return $content + ['text' => $bytes];
    }

    private function destination(GitReader $git, string $target): string
    {
        $dir = dirname($target);

        return $this->writer->destination($git->directory, $dir === '.' ? '' : $dir, basename($target));
    }

    private function read(string $file): ?string
    {
        clearstatcache(true);
        if (@lstat($file) === false) {
            return null;
        }
        if (! ProjectFileWriter::canReplace($file) || ($bytes = @file_get_contents($file, length: self::LIMIT + 1)) === false
            || strlen($bytes) > self::LIMIT || strlen($bytes) !== @filesize($file)) {
            throw new GitReadException('Escolha um arquivo regular acessível com até 2 MiB.');
        }

        return $bytes;
    }

    /** Criação exclusiva para cópias. Uma restauração exige um temporário verificado e revalidação do original. */
    private function publish(GitReader $git, string $target, string $destination, string $bytes, ?string $old): void
    {
        $path = $old === null ? $destination : dirname($destination).DIRECTORY_SEPARATOR.'.mh-'.bin2hex(random_bytes(16)).'.tmp';
        $handle = @fopen($path, 'xb');
        if (! $handle) {
            throw new GitReadException('Não foi possível reservar o arquivo. Confira o nome e a permissão de escrita.');
        }
        $stat = fstat($handle);
        $done = false;
        try {
            $mode = $old === null ? 0600 : @fileperms($destination) & 0777;
            $written = $stat && @flock($handle, LOCK_EX | LOCK_NB)
                && (PHP_OS_FAMILY === 'Windows' || @chmod($path, $mode))
                && @fwrite($handle, $bytes) === strlen($bytes) && @fsync($handle);
            $done = @fclose($handle) && $written && $this->destination($git, $target) === $destination
                && $this->sameFile($path, $stat) && @file_get_contents($path, length: self::LIMIT + 1) === $bytes
                && ($old === null || ($this->read($destination) === $old && @rename($path, $destination)));
            if (! $done) {
                throw new GitReadException('A gravação foi interrompida. Confira se o destino mudou.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (! $done && $stat && $this->sameFile($path, $stat)) {
                @unlink($path);
            }
        }
    }

    private function sameFile(string $path, array $stat): bool
    {
        clearstatcache(true);
        $live = @lstat($path);

        return $live && $live['nlink'] === 1 && ! is_link($path) && realpath($path) === $path
            && $live['dev'] === $stat['dev'] && $live['ino'] === $stat['ino'];
    }
}
