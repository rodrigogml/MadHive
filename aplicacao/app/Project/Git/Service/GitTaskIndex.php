<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/**
 * Monta uma única tarefa sobre HEAD em índice temporário. Só substitui o índice real após conferir
 * a versão de origem sob o bloqueio do Git e guardar os bytes exatos para a operação inversa.
 */
final class GitTaskIndex
{
    private const MAX_INDEX = 8388608;

    public function __construct(
        private readonly GitStatus $status,
        private readonly GitReviewedPatch $patches,
        private readonly GitLfsObjects $lfs,
    ) {}

    /** Uma nova edição no disco não impede a restauração do índice. Uma troca de HEAD ou índice impede. */
    public function restorePoint(GitReader $git, GitTaskStore $backup, array $state): ?array
    {
        $point = $backup->load();
        if (! $point || $point['branch'] !== $state['branch'] || $point['head'] !== $state['head'] || $state['operation']
            || $point['after'] !== @hash_file('sha256', $this->indexPath($git))) {
            return null;
        }

        return $point;
    }

    public function restore(GitReader $git, GitTaskStore $backup, array $state, string $token): array
    {
        $point = $this->restorePoint($git, $backup, $state);
        if (! $point || ! hash_equals($backup->revision($point), $token)) {
            throw new GitReadException('A branch ou o preparo mudou. Confira o índice antes de continuar.');
        }
        $original = base64_decode($point['before'], true);
        if (! $original) {
            throw new GitReadException('A cópia do índice está indisponível.');
        }
        $git->guardWrite();
        $this->replace($git, $state, $point['after'], $original);
        $backup->save([]);

        return ['message' => 'Preparo anterior restaurado. Os arquivos no disco foram preservados.'];
    }

    /** O conteúdo da tarefa é sempre reconstruído a partir dos trechos atuais selecionados no servidor. */
    public function build(GitReader $git, GitTaskStore $backup, array $state, string $task, string $patch, ?string $confirmed): array
    {
        if ($state['operation'] || $state['truncated'] || $state['branch'] === null || ! $state['head']) {
            throw new GitReadException('Escolha uma branch com histórico e conclua qualquer operação pendente.');
        }
        if ($this->restorePoint($git, $backup, $state)) {
            throw new GitReadException('Desfaça a montagem anterior ou conclua o commit antes de preparar outra tarefa.');
        }
        $previous = [];
        foreach ($state['changes'] as $file) {
            if ($file['conflict'] || $file['y'] === 'A' || $file['x'] === 'D' && is_file($git->directory.'/'.$file['path'])) {
                throw new GitReadException('Confira conflitos, exclusões recriadas e arquivos com intenção de preparo antes da montagem.');
            }
            if (! in_array($file['x'], ['.', '?', '!'], true)) {
                if ($file['y'] !== '.' || isset($file['mode']) || $file['oldPath']) {
                    throw new GitReadException('Há versões preparadas diferentes do disco, renomeações ou modos especiais. Guarde esse preparo antes de montar a tarefa.');
                }
                $previous[] = $file['path'];
            }
        }
        if (preg_match('/(?:^|\x00)[a-zS] /', $git->read(['ls-files', '-v', '-z']))
            || trim($git->read(['rev-parse', '--shared-index-path'])) !== '') {
            throw new GitReadException('Esta montagem requer índice completo, sem entradas ocultas nem índice dividido.');
        }
        $files = $this->patches->inspect($git, $patch);
        $paths = array_column($files, 'path');
        $this->lfs->guardStage($git, array_values(array_unique([...$paths, ...$previous])));
        $review = $backup->revision([$task, $state['version'], $patch, $previous]);
        $index = $this->indexPath($git);
        $before = @file_get_contents($index, length: self::MAX_INDEX + 1);
        if (! $before || strlen($before) > self::MAX_INDEX) {
            throw new GitReadException('A montagem requer um índice disponível de até 8 MiB.');
        }
        if ($confirmed !== null && ! hash_equals($review, $confirmed)) {
            throw new GitReadException('A seleção mudou. Confira novamente a prévia do índice.');
        }
        $after = $this->simulate($git, $state['head'], $patch, $confirmed !== null);
        if ($confirmed === null) {
            return compact('files', 'previous', 'review', 'task');
        }
        $point = [
            'task' => $task, 'previous' => $previous, 'head' => $state['head'], 'branch' => $state['branch'],
            'after' => hash('sha256', $after), 'before' => base64_encode($before),
        ];
        $this->replace($git, $state, hash('sha256', $before), $after, fn () => $backup->save($point));

        return ['message' => 'Somente os trechos da tarefa foram preparados. Confira o commit em Alterações.'];
    }

    private function indexPath(GitReader $git): string
    {
        $file = $git->metadata.DIRECTORY_SEPARATOR.'index';
        if (is_link($file) || ! is_file($file) || realpath($file) !== $file) {
            throw new GitReadException('O índice não é um arquivo local disponível.');
        }

        return $file;
    }

    /** A prévia usa apenas --check. Os blobs selecionados são gravados após a confirmação. */
    private function simulate(GitReader $git, string $head, string $patch, bool $apply): string
    {
        $dir = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh-task-'.bin2hex(random_bytes(16));
        if (! @mkdir($dir, 0700)) {
            throw new GitReadException('Não foi possível isolar a montagem da tarefa.');
        }
        $file = $dir.DIRECTORY_SEPARATOR.'index';
        $env = ['GIT_INDEX_FILE' => $file];
        try {
            $git->write(['-c', 'core.splitIndex=false', 'read-tree', $head], env: $env);
            $args = ['-c', 'core.splitIndex=false', 'apply', '--cached', '--whitespace=nowarn', '-p1'];
            $git->write([...$args, '--check', '-'], $patch, $env);
            if (! $apply) {
                return '';
            }
            $git->write([...$args, '-'], $patch, $env);
            $bytes = @file_get_contents($file, length: self::MAX_INDEX + 1);
            if (! $bytes || strlen($bytes) > self::MAX_INDEX) {
                throw new GitReadException('O índice resultante excede o limite de 8 MiB.');
            }

            return $bytes;
        } finally {
            @unlink($file);
            @unlink($file.'.lock');
            @rmdir($dir);
        }
    }

    /** O bloqueio index.lock segue o protocolo de escrita do Git e recusa edições concorrentes. */
    private function replace(GitReader $git, array $state, string $expected, string $bytes, ?callable $preserve = null): void
    {
        $index = $this->indexPath($git);
        $lock = $index.'.lock';
        $output = @fopen($lock, 'xb');
        if (! $output) {
            throw new GitReadException('O índice está ocupado. Aguarde a outra operação.');
        }
        $done = false;
        try {
            if (@hash_file('sha256', $index) !== $expected || $this->status->snapshot($git, false)['version'] !== $state['version']) {
                throw new GitReadException('O repositório mudou no decorrer da montagem. Confira o estado atual.');
            }
            if (@fwrite($output, $bytes) !== strlen($bytes) || ! @fflush($output)) {
                throw new GitReadException('Não foi possível gravar o preparo.');
            }
            fclose($output);
            if ($preserve) {
                $preserve();
            }
            if (! @rename($lock, $index)) {
                throw new GitReadException('O Git não pôde substituir o índice. A versão anterior foi preservada.');
            }
            $done = true;
        } finally {
            if (is_resource($output)) {
                fclose($output);
            }
            if (! $done) {
                @unlink($lock);
            }
        }
    }
}
