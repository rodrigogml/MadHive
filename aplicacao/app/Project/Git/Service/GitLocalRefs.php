<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectFileWriter;

/**
 * Mantém as referências locais e a pilha de alterações. Recebe somente operações já autorizadas
 * para a raiz. As referências são revalidadas antes de atuar e as trocas nunca forçam o checkout.
 */
final class GitLocalRefs
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitHistory $history,
    ) {}

    /**
     * @throws GitReadException Se a revisão perdeu validade ou a operação puder sobrescrever trabalho local.
     */
    public function execute(GitReader $git, string $action, array $input): array
    {
        $name = ['required', 'string', 'max:240', 'not_regex:/[\x00-\x20\x7f]/'];
        $hash = ['required', 'string', 'regex:/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/'];
        $message = ['nullable', 'string', 'max:4000', 'not_regex:/\x00/'];
        $data = validator($input, match ($action) {
            'branch-create', 'branch-checkout', 'branch-delete', 'tag-delete', 'tag-verify' => ['name' => $name, 'hash' => $hash],
            'checkout' => ['branch' => ['sometimes', ...$name], 'hash' => $hash],
            'branch-rename' => ['name' => $name, 'newName' => $name, 'hash' => $hash],
            'tag-create' => ['name' => $name, 'hash' => $hash, 'kind' => ['required', 'in:light,annotated,signed'], 'message' => $message],
            'stash-push' => ['message' => $message, 'untracked' => ['sometimes', 'boolean:strict']],
            'stash-list' => [],
            'stash-branch' => [
                'index' => ['required', 'integer:strict', 'min:0', 'max:1000000'], 'hash' => $hash, 'name' => $name,
            ],
            'stash-files', 'stash-drop', 'stash-apply', 'stash-pop' => [
                'index' => ['required', 'integer:strict', 'min:0', 'max:1000000'], 'hash' => $hash,
                'restoreIndex' => ['sometimes', 'boolean:strict'],
            ],
            default => throw new GitReadException('Operação local desconhecida.'),
        }, [
            '*.required' => 'Preencha os campos da operação.',
            '*.not_regex' => 'Informe um nome ou uma mensagem válida.',
            'hash.*' => 'Selecione uma revisão disponível.',
            'index.*' => 'Escolha uma entrada válida da pilha.',
        ])->validate();

        if ($action === 'stash-list') {
            return ['entries' => $this->stashes($git)];
        }
        if ($action === 'stash-files') {
            return $this->stashFiles($git, $this->stash($git, $data));
        }
        if ($action === 'tag-verify') {
            $this->checkRef($git, 'tags', $data['name'], $data['hash']);
            $verified = $git->read(['verify-tag', '--', 'refs/tags/'.$data['name']], optional: true) !== null;

            return ['verified' => $verified, 'message' => $verified
                ? 'Assinatura da tag verificada.'
                : 'Assinatura não verificada. Confira se a tag foi assinada e a chave está disponível no servidor.'];
        }

        if ($git->bare) {
            throw new GitReadException('Escolha uma cópia de trabalho para alterar referências locais.');
        }
        $result = match ($action) {
            'branch-create', 'branch-checkout', 'checkout', 'branch-rename', 'branch-delete' => $this->branch($git, $action, $data),
            'tag-create', 'tag-delete' => $this->tag($git, $action, $data),
            'stash-push' => $this->saveStash($git, $data),
            default => $this->restoreStash($git, $action, $data),
        };

        if (in_array($action, ['stash-branch', 'stash-apply', 'stash-pop'], true)) {
            return ['message' => $result, 'conflicts' => $git->read(['ls-files', '-u', '-z']) !== ''];
        }

        return ['message' => $result];
    }

    private function validateName(GitReader $git, string $type, string $name): void
    {
        if (str_starts_with($name, '-') || in_array(strtoupper($name), ['HEAD', '@'], true)
            || $git->read(['check-ref-format', 'refs/'.$type.'/'.$name], optional: true) === null) {
            throw new GitReadException('Nome inválido. Evite espaços, caracteres reservados e hífen inicial.');
        }
    }

    private function checkRef(GitReader $git, string $type, string $name, string $hash): void
    {
        $this->validateName($git, $type, $name);
        $ref = 'refs/'.$type.'/'.$name;
        if (trim($git->read(['rev-parse', '--verify', $ref.'^{commit}'], optional: true) ?? '') !== $hash
            || $git->read(['symbolic-ref', '-q', $ref], optional: true) !== null) {
            throw new GitReadException('A referência mudou ou não está disponível. Atualize o painel.');
        }
    }

    private function branch(GitReader $git, string $action, array $data): string
    {
        $name = $data['name'] ?? $data['branch'] ?? null;
        $hash = $git->commitId($data['hash']);
        if ($name !== null) {
            if ($action === 'branch-create' || $action === 'branch-checkout') {
                $this->validateName($git, 'heads', $name);
            } else {
                $this->checkRef($git, 'heads', $name, $hash);
            }
        }
        if ($action === 'branch-create') {
            $git->write(['branch', '--no-track', '--', $name, $hash]);

            return 'Branch local criada. A branch atual foi mantida.';
        }
        if ($action === 'branch-rename') {
            $this->validateName($git, 'heads', $data['newName']);
            $git->write(['branch', '--move', '--', $name, $data['newName']]);

            return 'Branch local renomeada.';
        }
        if ($action === 'branch-delete') {
            if ($git->read(['merge-base', '--is-ancestor', $hash, 'HEAD'], optional: true) === null) {
                throw new GitReadException('A branch contém commits fora de HEAD. Integre o trabalho antes de excluí-la.');
            }
            $git->write(['branch', '--delete', '--', $name]);

            return 'Branch local excluída.';
        }

        $head = trim($git->read(['rev-parse', '--verify', 'HEAD'], optional: true) ?? '');
        if ($head !== $hash) {
            if ($git->read(['status', '--porcelain', '-z', '--untracked-files=normal', '--ignore-submodules=dirty']) !== '') {
                throw new GitReadException('Há alterações locais. Faça commit ou guarde as mudanças em stash antes de trocar de revisão.');
            }
            $paths = $head === '' ? ['ls-tree', '-r', '--name-only', '-z', $hash]
                : ['diff', '--name-only', '--no-renames', '--no-ext-diff', '--no-textconv', '-z', $head, $hash, '--'];
            $this->guardPaths($git, $git->read($paths));
        }
        $target = match (true) {
            $action === 'branch-checkout' => ['--no-track', '-b', $name, $hash],
            $name === null => ['--detach', $hash],
            default => [$name],
        };
        $git->write(['checkout', '--no-overwrite-ignore', '--no-guess', '--no-recurse-submodules', ...$target, '--']);

        return $name === null ? 'Revisão aberta com HEAD destacado.' : 'Branch ativa · '.$name;
    }

    private function tag(GitReader $git, string $action, array $data): string
    {
        $name = $data['name'];
        if ($action === 'tag-delete') {
            $this->checkRef($git, 'tags', $name, $data['hash']);
            $git->write(['tag', '--delete', '--', $name]);

            return 'Tag local removida.';
        }
        $this->validateName($git, 'tags', $name);
        $hash = $git->commitId($data['hash']);
        $options = match ($data['kind']) {
            'signed' => ['--sign', '-F', '-'],
            'annotated' => ['--no-sign', '--annotate', '-F', '-'],
            default => ['--no-sign'],
        };
        $message = $data['kind'] === 'light' ? null : trim($data['message'] ?? '');
        if ($message === '') {
            throw new GitReadException('Informe a mensagem da tag anotada ou assinada.');
        }
        $git->write(['-c', 'tag.gpgSign=false', '-c', 'tag.forceSignAnnotated=false', 'tag', ...$options, '--', $name, $hash], $message);

        return 'Tag local criada.';
    }

    private function saveStash(GitReader $git, array $data): string
    {
        if ($git->read(['rev-parse', '--verify', 'HEAD'], optional: true) === null) {
            throw new GitReadException('Crie o primeiro commit antes de usar o stash.');
        }
        $include = $data['untracked'] ?? false;
        $tracked = ['--name-only', '--no-renames', '--no-ext-diff', '--no-textconv', '-z', '--'];
        $paths = $git->read(['diff', ...$tracked]).$git->read(['diff', '--cached', ...$tracked]);
        if ($include) {
            $paths .= $git->read(['ls-files', '--others', '--exclude-standard', '-z']);
        }
        if ($paths === '') {
            throw new GitReadException('Não há mudanças para guardar. Confira a opção de incluir arquivos não rastreados.');
        }
        $this->guardPaths($git, $paths);

        // O próprio stash usa o pathspec :/ para limpar o que guardou. Nenhum caminho do cliente entra aqui.
        $args = ['--no-literal-pathspecs', 'stash', 'push'];
        if ($include) {
            $args[] = '--include-untracked';
        }
        if (($message = trim($data['message'] ?? '')) !== '') {
            array_push($args, '-m', $message);
        }
        // O stash cria commits internos. Em um projeto sem identidade local, use a conta autenticada.
        $env = [];
        if ($git->read(['config', '--local', '--get', 'user.email'], optional: true) === null
            || $git->read(['config', '--local', '--get', 'user.name'], optional: true) === null) {
            $account = auth()->user();
            $name = preg_replace('/[<>\x00-\x1f\x7f]/', '', $account->name);
            $email = preg_replace('/[<>\x00-\x1f\x7f]/', '', $account->email);
            $env = ['GIT_AUTHOR_NAME' => $name, 'GIT_COMMITTER_NAME' => $name,
                'GIT_AUTHOR_EMAIL' => $email, 'GIT_COMMITTER_EMAIL' => $email];
        }
        $git->write($args, env: $env);

        return 'Mudanças guardadas no stash.';
    }

    /** O hash do commit protege a escolha quando a posição mudou depois de abrir a pilha. */
    private function stash(GitReader $git, array $data): array
    {
        $entry = 'stash@{'.$data['index'].'}';
        if (trim($git->read(['rev-parse', '--verify', $entry], optional: true) ?? '') !== $data['hash']) {
            throw new GitReadException('A pilha mudou. Atualize e confira o stash antes de prosseguir.');
        }

        return $this->layers($git, $data['hash']);
    }

    private function layers(GitReader $git, string $hash): array
    {
        $parts = explode(' ', trim($git->read(['rev-list', '--parents', '--max-count=1', $hash, '--'])));
        if (! isset($parts[2])) {
            throw new GitReadException('O stash não contém uma base e uma versão preparada disponíveis.');
        }

        return ['disk' => $hash, 'base' => $parts[1], 'index' => $parts[2], 'new' => $parts[3] ?? null];
    }

    private function stashes(GitReader $git): array
    {
        $records = explode("\0", $git->read(['stash', 'list', '--no-show-signature', '-z', '--format=%H%x00%gs%x00%aI']));
        $stashes = [];
        for ($i = 0; isset($records[$i + 2]); $i += 3) {
            $stashes[] = ['index' => count($stashes), 'hash' => $records[$i], 'subject' => $records[$i + 1], 'date' => $records[$i + 2]];
        }

        return $stashes;
    }

    /** O MadEditor só pode consultar os commits internos de uma entrada ainda presente na pilha. */
    public function stashVersion(GitReader $git, string $version, string $path): string
    {
        if (! preg_match('/\Astash:([a-f0-9]{40}|[a-f0-9]{64}):(base|index|disk|new)\z/', $version, $matches)
            || ! in_array($matches[1], array_column($this->stashes($git), 'hash'), true)) {
            throw new GitReadException('O stash não está mais disponível.');
        }
        $this->repositories->validatePath($path);

        return $this->layers($git, $matches[1])[$matches[2]] ?? throw new GitReadException('A camada solicitada não existe neste stash.');
    }

    private function stashFiles(GitReader $git, array $layers): array
    {
        return [
            'staged' => $this->history->files($git, ['diff', $layers['base'], $layers['index']]),
            'disk' => $this->history->files($git, ['diff', $layers['index'], $layers['disk']]),
            'untracked' => $layers['new'] === null ? ['files' => [], 'truncated' => false]
                : $this->history->files($git, ['diff-tree', '--root', '-r', '--no-commit-id', $layers['new']]),
        ];
    }

    private function restoreStash(GitReader $git, string $action, array $data): string
    {
        $layers = $this->stash($git, $data);
        $entry = 'stash@{'.$data['index'].'}';
        if ($action === 'stash-drop') {
            $git->write(['stash', 'drop', $entry]);

            return 'Stash removido.';
        }
        if ($git->read(['status', '--porcelain', '-z', '--untracked-files=no', '--ignore-submodules=dirty']) !== '') {
            throw new GitReadException('Guarde ou faça commit das alterações atuais antes de aplicar o stash.');
        }
        foreach ($this->stashFiles($git, $layers) as $kind => $layer) {
            if ($layer['truncated']) {
                throw new GitReadException('A lista de arquivos está incompleta. Não foi possível validar todos os destinos.');
            }
            $this->guardPaths($git, implode("\0", [...array_column($layer['files'], 'path'), ...array_column($layer['files'], 'oldPath')]));
            if ($kind === 'untracked') {
                foreach ($layer['files'] as $file) {
                    $path = $git->directory.DIRECTORY_SEPARATOR.$file['path'];
                    if (file_exists($path) || is_link($path)) {
                        throw new GitReadException('Há um arquivo com o mesmo caminho de um item não rastreado no stash. Mova-o antes de aplicar.');
                    }
                }
            }
        }

        if ($action === 'stash-branch') {
            $this->validateName($git, 'heads', $data['name']);
            if ($git->read(['status', '--porcelain', '-z', '--untracked-files=normal', '--ignore-submodules=dirty']) !== '') {
                throw new GitReadException('Guarde também os arquivos novos antes de abrir uma branch do stash.');
            }
            $this->guardPaths($git, $git->read(['diff', '--name-only', '--no-renames', '--no-ext-diff', '--no-textconv', '-z', 'HEAD', $layers['base'], '--']));
            // O primeiro pai pode não pertencer mais a uma branch. Ele vem da entrada validada, nunca do formulário.
            $git->write(['checkout', '--no-overwrite-ignore', '--no-guess', '--no-recurse-submodules', '--no-track',
                '-b', $data['name'], $layers['base'], '--']);
            $data['restoreIndex'] = true;
        }

        // A aplicação separada da remoção permite conferir a pilha novamente antes de descartar a entrada.
        $args = ['--no-literal-pathspecs', '-c', 'stash.index=false', 'stash', 'apply'];
        if ($data['restoreIndex'] ?? false) {
            $args[] = '--index';
        }
        try {
            $git->write([...$args, $layers['disk']]);
        } catch (GitReadException $error) {
            if ($git->read(['ls-files', '-u', '-z']) !== '') {
                return 'Aplicação com conflitos. O stash foi mantido. Confira Alterações.';
            }
            if ($git->read(['status', '--porcelain', '-z', '--untracked-files=no']) !== '') {
                return 'Aplicação incompleta. O stash foi mantido. Revise as mudanças antes de continuar.';
            }
            if ($action === 'stash-branch') {
                return 'Branch criada, mas o stash não pôde ser aplicado. A entrada permanece guardada.';
            }
            throw $error;
        }
        if ($action === 'stash-branch') {
            return 'Branch criada na base original do stash. A preparação foi restaurada e a entrada foi mantida.';
        }
        if ($action === 'stash-pop') {
            try {
                $this->stash($git, $data);
                $git->write(['stash', 'drop', $entry]);
            } catch (GitReadException) {
                return 'Stash aplicado. Não foi possível remover a entrada. Confira a pilha antes de repetir.';
            }

            return 'Stash aplicado e removido.';
        }

        return 'Stash aplicado e mantido na pilha.';
    }

    /** Operações de disco não podem redirecionar a gravação ou substituir scripts da área pública do MadHive. */
    public function guardPaths(GitReader $git, string $paths): void
    {
        foreach (array_unique(explode("\0", $paths)) as $path) {
            if ($path === '') {
                continue;
            }
            $this->repositories->validatePath($path);
            $parts = explode('/', $path);
            $name = array_pop($parts);
            $parent = $git->directory;
            foreach ($parts as $part) {
                $parent .= DIRECTORY_SEPARATOR.$part;
                if (is_link($parent) || (is_dir($parent) && realpath($parent) !== $parent)) {
                    throw new GitReadException('A operação atravessaria uma pasta redirecionada.');
                }
            }
            if (ProjectFileWriter::protectedWebFile($parent, $name)) {
                throw new GitReadException('A operação afetaria um script ou uma configuração protegida do MadHive.');
            }
        }
    }
}
