<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFilePreview;
use App\Project\Service\ProjectFileWriter;
use App\Project\Service\ProjectTextEditor;
use App\Project\Service\ProjectTextPreview;

/**
 * Muda o índice ou restaura a cópia de trabalho depois de conferir a seleção na raiz bloqueada.
 * O preparo parcial grava o blob diretamente, sem substituir a cópia de trabalho por um arquivo temporário.
 */
final class GitIndex
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitComparison $comparison,
        private readonly ProjectFilePreview $preview,
        private readonly ProjectTextEditor $editor,
        private readonly ProjectTextPreview $texts,
        private readonly GitLfsObjects $lfs,
    ) {}

    /** Confere todos os bytes do destino antes de substituir ou excluir, inclusive arquivos grandes ou ignorados. */
    public function diskReview(GitReader $git, mixed $paths): string
    {
        validator(['paths' => $paths], [
            'paths' => ['required', 'list', 'min:1', 'max:3000'],
            'paths.*' => ['required', 'string', 'max:4096'],
        ])->validate();
        $hash = hash_init('sha256');
        hash_update($hash, $git->directory);
        foreach ($paths as $path) {
            $this->checkPath($git, $path, 'restore');
            $file = $git->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
            $digest = file_exists($file) ? @hash_file('sha256', $file) : null;
            if ($digest === false) {
                throw new GitReadException('Não foi possível conferir o conteúdo de '.$path.'.');
            }
            hash_update($hash, serialize([$path, $digest]));
        }

        return hash_final($hash);
    }

    /**
     * @throws GitReadException Quando a seleção está desatualizada ou a operação não pode preservar as demais versões.
     */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $status): array
    {
        if ($git->bare) {
            throw new GitReadException('O repositório não possui cópia de trabalho.');
        }
        if ($action === 'disk-review') {
            return ['diskVersion' => $this->diskReview($git, $input['paths'] ?? null)];
        }
        if (in_array($action, ['restore', 'restore-text'], true) && ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confirme a substituição das alterações no disco.');
        }
        // Uma exclusão preparada e um arquivo recriado podem aparecer no status como D. e ?? no mesmo caminho.
        $staged = $action === 'unstage' || ($action === 'index-text' && ($input['source'] ?? null) === 'staged');
        $changes = [];
        foreach ($status['changes'] as $change) {
            if ($staged ? ! in_array($change['x'], ['.', '!', '?'], true) : ! in_array($change['y'], ['.', '!'], true)) {
                $changes[$change['path']] = $change;
            }
        }

        if ($action === 'index-text' || $action === 'restore-text') {
            return $this->partial($git, $action, $input, $project, $status['head'], $changes);
        }

        $data = validator($input, [
            'paths' => ['required', 'list', 'min:1', 'max:3000'],
            'paths.*' => ['required', 'string', 'max:4096'],
            'from' => ['sometimes', 'string', 'max:64'],
        ], [
            'paths.*' => 'Selecione de 1 a 3.000 arquivos.',
            'paths.*.*' => 'Informe um caminho relativo válido para cada arquivo.',
            'from.*' => 'Informe o commit de origem.',
        ])->validate();

        $source = isset($data['from']) ? $git->commitId($data['from']) : null;
        if ($source && ($action !== 'restore' || count($data['paths']) !== 1)) {
            throw new GitReadException('Selecione um arquivo para recuperar de uma revisão.');
        }
        $paths = [];
        foreach (array_unique($data['paths']) as $path) {
            $this->checkPath($git, $path, $action);
            $change = $changes[$path] ?? null;
            if (! $source) {
                $this->checkChange($change, $action, $path);
            }
            if ($source) {
                $entry = $git->read(['ls-tree', '-z', '--full-tree', $source, '--', $path]);
                if (! preg_match('/\A100(?:644|755) blob [a-f0-9]+\t/', $entry)
                    || ! str_ends_with($entry, "\t".$path."\0")) {
                    throw new GitReadException('O arquivo não existe como arquivo regular na revisão selecionada.');
                }
            }
            $paths[] = $path;
            // Um rename em Preparados e uma edição em No disco podem ter o mesmo destino.
            if ($action === 'unstage' && $change['x'] === 'R') {
                $this->checkPath($git, $change['oldPath'], $action);
                $paths[] = $change['oldPath'];
            }
        }

        // O Git recebe somente os caminhos individuais, mesmo ao selecionar pastas ou grupos filtrados.
        $paths = array_values(array_unique($paths));
        $this->checkSelection($status['changes'], $paths);
        if ($action === 'stage') {
            $this->lfs->guardStage($git, array_filter($paths, fn ($path) => $changes[$path]['y'] !== 'D'));
        }
        $arguments = match ($action) {
            'stage' => ['add', '-A'],
            'unstage' => ['reset', '--quiet'],
            'restore' => ['restore', '--worktree', '--overlay', ...($source ? ['--source='.$source] : [])],
        };
        $git->write([...$arguments, '--pathspec-from-file=-', '--pathspec-file-nul'], implode("\0", $paths)."\0");

        return ['message' => match ($action) {
            'stage' => 'Alterações preparadas.',
            'unstage' => 'Alterações retiradas do preparo.',
            'restore' => 'Versão restaurada no disco.',
        }];
    }

    private function checkChange(?array $change, string $action, string $path): void
    {
        if (! $change || $change['conflict'] || ($action === 'restore' && ! in_array($change['y'], ['M', 'D'], true))) {
            throw new GitReadException('A alteração em '.$path.' não está disponível para essa operação. Atualize o painel.');
        }
        if ($action !== 'unstage' && in_array($change['mode'] ?? '', ['symlink', 'type', 'submodule'], true)) {
            throw new GitReadException('O arquivo '.$path.' envolve links, submódulos ou troca de tipo. Confira-o separadamente.');
        }
    }

    /** Mesmo um pathspec literal pode incluir os filhos da antiga pasta ao preparar um arquivo com o mesmo nome. */
    private function checkSelection(array $changes, array $paths): void
    {
        $selected = array_fill_keys($paths, true);
        foreach ($changes as $change) {
            $path = $change['path'];
            if (isset($selected[$path])) {
                continue;
            }
            while (($separator = strrpos($path, '/')) !== false) {
                $path = substr($path, 0, $separator);
                if (isset($selected[$path])) {
                    throw new GitReadException('A alteração em '.$path.' afetaria outros arquivos. Confira a troca entre pasta e arquivo.');
                }
            }
        }
    }

    private function checkPath(GitReader $git, string $path, string $action): void
    {
        $this->repositories->validatePath($path);
        if ($action !== 'unstage' && $this->preview->reader(basename($path), false, true)[0] === null) {
            throw new GitReadException('O arquivo '.$path.' é protegido pelo MadEditor.');
        }
        $file = $git->directory;
        foreach (explode('/', $path) as $part) {
            if ($action === 'restore' && file_exists($file) && ! is_dir($file)) {
                throw new GitReadException('A restauração de '.$path.' exigiria substituir outro arquivo por uma pasta.');
            }
            $file .= DIRECTORY_SEPARATOR.$part;
            if (is_link($file) || (file_exists($file) && realpath($file) !== $file)) {
                throw new GitReadException('O caminho de '.$path.' contém redirecionamentos.');
            }
        }
        if (is_dir($file)) {
            throw new GitReadException('A operação só aceita caminhos individuais de arquivos.');
        }
        if ($action === 'restore' && (ProjectFileWriter::protectedWebFile(dirname($file), basename($file))
            || (file_exists($file) && ! ProjectFileWriter::canReplace($file)))) {
            throw new GitReadException('O arquivo '.$path.' não pode ser substituído com segurança.');
        }
    }

    /** A versão intermediária vem da margem do diff ou do editor do índice. Confere os dois textos antes de escrever. */
    private function partial(GitReader $git, string $action, array $input, Project $project, ?string $head, array $changes): array
    {
        $content = ['present', 'nullable', 'string'];
        $data = validator($input, [
            'path' => ['required', 'string', 'max:4096'],
            'source' => ['required', 'in:disk,staged'],
            'base' => $content, 'current' => $content, 'text' => $content,
        ], ['*' => 'Informe um arquivo, a origem e os textos completos da comparação.'])->validate();
        $path = $data['path'];
        $restore = $action === 'restore-text';
        $staged = $data['source'] === 'staged';
        $target = $restore ? 'restore' : ($staged ? 'unstage' : 'stage');
        $this->checkPath($git, $path, $target);
        $change = $changes[$path] ?? null;
        $this->checkChange($change, $target, $path);
        if (! $restore) {
            $this->lfs->guardStage($git, [$path]);
        }

        $sides = $this->comparison->pair($git, [
            'path' => $path,
            'oldPath' => $staged ? $change['oldPath'] : null,
            'from' => $staged ? ($head ?? 'empty') : 'index',
            'to' => $staged ? 'index' : 'disk',
        ]);
        if (isset($sides['before']['notice']) || isset($sides['after']['notice'])
            || $this->preview->reader(basename($path), true)[0] === null) {
            throw new GitReadException('Selecione um arquivo de texto em UTF-8 que possa ser comparado por inteiro.');
        }
        if ($data['base'] !== $sides['before']['text'] || $data['current'] !== $sides['after']['text']) {
            throw new GitReadException('Uma versão mudou após a abertura. Abra a comparação novamente antes de aplicar o trecho.');
        }
        $text = $data['text'];
        if ($text !== null && (strlen($text) > min(2097152, (int) config('madhive.preview.text'))
            || str_contains($text, "\0") || ! mb_check_encoding($text, 'UTF-8'))) {
            throw new GitReadException('O novo conteúdo excede o limite de texto ou contém dados binários.');
        }
        if ($restore) {
            if ($staged || $data['base'] === null || $data['current'] === null || $text === null) {
                throw new GitReadException('Restaure trechos de um arquivo modificado no disco usando a versão preparada.');
            }
            $relative = ($input['root'] ?? '') === '' ? $path : $input['root'].'/'.$path;
            $folder = dirname($relative);
            $filename = $git->directory.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path);
            $version = $this->texts->editVersion($project, $filename, $data['current']);
            // O MadEditor recoloca a marca original no salvamento.
            if (str_starts_with($data['current'], "\u{FEFF}")) {
                if (! str_starts_with($text, "\u{FEFF}")) {
                    throw new GitReadException('Para alterar a marca UTF-8, restaure o arquivo inteiro.');
                }
                $text = substr($text, 3);
            }
            $response = $this->editor->save($project, $folder === '.' ? '' : $folder, basename($path), $text, $version, true);
            if (! $response->isSuccessful()) {
                throw new GitReadException($response->getData(true)['message'] ?? 'Não foi possível restaurar o trecho.');
            }

            return ['message' => 'Trecho restaurado no disco.'];
        }
        if ($text === null) {
            if (($staged ? $data['base'] : $data['current']) !== null) {
                throw new GitReadException('Selecione a alteração inteira para preparar uma exclusão.');
            }
            $git->write(['update-index', '--force-remove', '--', $path]);

            return ['message' => $staged ? 'Arquivo retirado do preparo.' : 'Exclusão preparada.'];
        }

        $entry = $git->read(['ls-files', '--stage', '-z', '--', $path]);
        if ($entry === '' && $staged && $head) {
            $entry = $git->read(['ls-tree', '-z', $head, '--', $path]);
        }
        $mode = $entry === '' ? (PHP_OS_FAMILY !== 'Windows' && is_executable($git->directory.'/'.$path) ? '100755' : '100644')
            : substr($entry, 0, 6);
        if (! in_array($mode, ['100755', '100644'], true)) {
            throw new GitReadException('Selecione um arquivo regular para preparar trechos.');
        }
        $oid = trim($git->write(['hash-object', '-w', '--stdin', '--path='.$path], $text));
        $git->write(['update-index', '-z', '--index-info'], $mode.' '.$oid."\t".$path."\0");

        return ['message' => 'Versão preparada atualizada. O disco e o rascunho foram preservados.'];
    }
}
