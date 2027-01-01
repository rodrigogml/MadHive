<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFileWriter;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/** Mantém as cópias vinculadas dentro da raiz do projeto, sem executar tarefas ou agentes ao reservá-las. */
final class GitWorktrees
{
    public const QUERIES = ['workspace-info', 'worktree-preview', 'sparse-preview'];

    public const ACTIONS = [...self::QUERIES, 'worktree-create', 'worktree-lock', 'worktree-unlock', 'worktree-remove', 'sparse-apply'];

    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly ProjectDirectory $directories,
        private readonly GitStatus $status,
        private readonly GitSparse $sparse,
    ) {}

    /** @throws GitReadException Se a pasta, sua vinculação ou os dados revisados mudaram. */
    public function execute(GitReader $git, string $action, array $input, Project $project): array
    {
        if ($action === 'workspace-info') {
            $locations = $this->locations($git, $project->path);
            $info = $this->sparse->info($git);

            return $info + ['items' => array_values($locations), 'commands' => $git->diagnostics()];
        }
        if (str_starts_with($action, 'sparse-')) {
            return $this->sparse->execute($git, $input, $action === 'sparse-apply');
        }
        $data = validator($input, [
            'target' => 'required|string|max:4096', 'reason' => ['nullable', 'string', 'max:140', 'not_regex:/[\x00-\x1f\x7f]/'],
        ])->validate();
        $target = $data['target'];
        $this->repositories->validatePath($target);
        if ($action !== 'worktree-preview' && ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confira o destino antes de confirmar a operação.');
        }
        if ($action === 'worktree-create') {
            return $this->create($git, $project, $input, $target, trim($data['reason'] ?? ''));
        }
        $item = $this->locations($git, $project->path)[$target] ?? null;
        if (! $item || $item['main']) {
            throw new GitReadException('Selecione uma cópia vinculada dentro do projeto.');
        }
        $other = $this->repositories->open($project->path, $target);
        if ($other->common !== $git->common || $other->metadata === $git->common || $other->bare) {
            throw new GitReadException('A pasta selecionada não pertence mais ao mesmo repositório.');
        }
        if ($action === 'worktree-lock' || $action === 'worktree-unlock') {
            if ($item['locked'] !== ($action === 'worktree-unlock') || $item['token'] !== ($input['token'] ?? null)) {
                throw new GitReadException('A reserva mudou. Atualize a lista antes de continuar.');
            }
            $args = $item['locked'] ? ['unlock'] : ['lock', '--reason', trim($data['reason'] ?? '') ?: 'Uso reservado pelo MadHive'];
            $git->write(['worktree', ...$args, '--', $other->directory]);

            return ['message' => $item['locked'] ? 'Cópia desbloqueada.' : 'Cópia bloqueada contra remoção.'];
        }

        $review = $this->removal($git, $other, $item);
        if ($action === 'worktree-preview') {
            return $review;
        }
        if (($input['typed'] ?? null) !== $target || ($input['review'] ?? null) !== $review['review']) {
            throw new GitReadException('Confira novamente os arquivos e digite o caminho exato da cópia.');
        }
        // Não usar --force. O próprio Git faz uma última verificação da cópia antes de removê-la.
        $git->write(['worktree', 'remove', '--', $other->directory]);

        return ['message' => 'Pasta removida. As branches foram preservadas.'];
    }

    /** A saída contém apenas pastas canônicas cujo ponteiro volta a este repositório. */
    public function locations(GitReader $git, string $project): array
    {
        $items = [];
        $base = rtrim(str_replace(DIRECTORY_SEPARATOR, '/', $project), '/');
        $raw = $git->read(['worktree', 'list', '--porcelain', '-z']);
        foreach (explode("\0\0", $raw) as $record) {
            $fields = [];
            foreach (explode("\0", $record) as $field) {
                [$key, $value] = array_pad(explode(' ', $field, 2), 2, '');
                $fields[$key] = $value;
            }
            $path = $fields['worktree'] ?? '';
            if (($path !== $base && ! str_starts_with($path, $base.'/')) || isset($fields['bare']) || isset($fields['prunable'])) {
                continue;
            }
            $root = substr($path, strlen($base) + 1);
            try {
                $active = $path === str_replace(DIRECTORY_SEPARATOR, '/', $git->directory);
                $other = $active ? $git : $this->repositories->open($project, $root);
                if ($other->bare || $other->common !== $git->common) {
                    continue;
                }
            } catch (GitReadException|UnexpectedValueException|ValidationException) {
                continue;
            }
            $main = $other->metadata === $git->common;
            $branch = isset($fields['branch']) ? substr($fields['branch'], 11) : null;
            $hash = $fields['HEAD'] ?? '';
            $locked = isset($fields['locked']);
            $reason = $fields['locked'] ?? '';
            $token = hash('sha256', $record.$other->metadata);
            $items[$root] = compact('root', 'main', 'active', 'hash', 'branch', 'locked', 'reason', 'token');
            if (count($items) >= 33) {
                break;
            }
        }

        return $items;
    }

    private function create(GitReader $git, Project $project, array $input, string $target, string $reason): array
    {
        $data = validator($input, [
            'kind' => 'required|in:new,existing,detached',
            'hash' => 'required|string|max:64',
            'branch' => ['required_unless:kind,detached', 'string', 'max:240', 'not_regex:/[\x00-\x20\x7f]/'],
            'reserve' => 'sometimes|boolean:strict', 'agent' => 'sometimes|boolean:strict',
        ])->validate();
        $path = $this->directories->projectFolder($project->path, $target);
        if ($this->directories->validate(dirname($path)) !== dirname($path) || file_exists($path) || is_link($path)
            || ProjectFileWriter::protectedWebFile($path, 'index.php')) {
            throw new GitReadException('Use uma pasta nova, fora da área pública, em um diretório existente do projeto.');
        }
        if ($git->bare || ($git->common === $git->metadata && is_file($git->directory.DIRECTORY_SEPARATOR.'.git'))) {
            throw new GitReadException('Selecione uma cópia normal, fora de um submódulo.');
        }
        $hash = $git->commitId($data['hash']);
        $kind = $data['kind'];
        $branch = $data['branch'] ?? '';
        $args = ['worktree', 'add'];
        $agent = $data['agent'] ?? false;
        if ($agent || ($data['reserve'] ?? false) || $reason !== '') {
            $args = [...$args, '--lock', '--reason', ($agent ? 'Agente · ' : 'Tarefa · ').($reason ?: $target)];
        }
        if ($kind === 'detached') {
            $args[] = '--detach';
        } else {
            if (str_starts_with($branch, '-') || in_array(strtoupper($branch), ['HEAD', '@'], true)
                || $git->read(['check-ref-format', 'refs/heads/'.$branch], true) === null) {
                throw new GitReadException('Escolha um nome de branch válido.');
            }
            $tip = trim($git->read(['rev-parse', '--verify', 'refs/heads/'.$branch], true) ?? '');
            if ($kind === 'existing') {
                if ($hash !== $tip || $git->read(['show-ref', '--verify', 'refs/tags/'.$branch], true) !== null) {
                    throw new GitReadException('A ponta mudou ou há uma tag com esse nome. Confira a branch.');
                }
            } else {
                if ($tip !== '') {
                    throw new GitReadException('A branch já existe. Selecione a opção de usar uma branch existente.');
                }
                $args = [...$args, '-b', $branch];
            }
        }
        $git->write([...$args, '--', $path, $kind === 'existing' ? $branch : $hash]);

        return ['root' => $target, 'message' => 'Cópia criada com índice independente em '.$target.'.'];
    }

    private function removal(GitReader $git, GitReader $other, array $item): array
    {
        if ($item['active'] || $item['locked'] || $item['root'] === '') {
            throw new GitReadException('Troque de cópia e remova a reserva antes de excluir esta pasta.');
        }
        $state = $this->status->snapshot($other, true);
        if ($state['truncated'] || $state['changes'] || $state['operation'] || ! $state['head'] || $state['head'] !== $item['hash']) {
            throw new GitReadException('Há alterações, arquivos novos ou ignorados, ou uma operação pendente. Preserve o trabalho antes de remover a cópia.');
        }
        $head = $state['head'];
        if (! $other->read(['for-each-ref', '--count=1', '--contains='.$head, '--format=%(objectname)', 'refs/heads', 'refs/tags'])) {
            throw new GitReadException('Proteja a revisão em uma branch local ou tag antes de remover a cópia.');
        }
        $tracked = $other->read(['ls-files', '-v', '-z', '--stage']);
        if (preg_match('/(?:^|\x00)(?:[a-zS] |. 160000 )/', $tracked)) {
            throw new GitReadException('A cópia contém caminhos ocultos ou submódulos. Confira os arquivos no Git de origem.');
        }
        $files = $this->checkContents($other, $tracked);
        $review = hash_hmac('sha256', serialize([$git->metadata, auth()->id(), $item, $state['version'], $files]), config('app.key'));

        return compact('review', 'head', 'files');
    }

    /** A remoção é recursiva. Confere inclusive pastas vazias e junções que o status do Git pode omitir. */
    private function checkContents(GitReader $other, string $tracked): int
    {
        $paths = ['.git' => 'file'];
        $files = 0;
        foreach (explode("\0", $tracked) as $row) {
            if ($row === '') {
                continue;
            }
            [, $path] = explode("\t", $row, 2);
            $paths[$path] = 'file';
            $files++;
            while (($end = strrpos($path, '/')) !== false) {
                $path = substr($path, 0, $end);
                if (isset($paths[$path])) {
                    break;
                }
                $paths[$path] = 'directory';
            }
        }
        foreach ($this->directories->projectTree($other->directory, strict: true) as $entry) {
            $path = ($entry['path'] === '' ? '' : $entry['path'].'/').$entry['name'];
            if (($paths[$path] ?? null) !== $entry['type']) {
                throw new GitReadException('Há uma pasta ou arquivo fora do índice. Preserve o conteúdo antes de remover esta cópia.');
            }
            unset($paths[$path]);
        }
        if ($paths) {
            throw new GitReadException('Há caminhos ausentes. Verifique o conteúdo da cópia antes de removê-la.');
        }

        return $files;
    }
}
