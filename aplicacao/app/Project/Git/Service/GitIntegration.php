<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Support\Facades\Cache;

/**
 * Integra duas revisões disponíveis localmente, sempre após comparar a base comum com a entrada.
 * O Git controla a operação pendente. O servidor reconhece a sequência de rebase que ele próprio iniciou.
 */
final class GitIntegration
{
    public const QUERIES = ['integration-preview', 'conflict-detail'];

    public const ACTIONS = [...self::QUERIES, 'integrate', 'conflict-resolve', 'operation-continue', 'operation-abort', 'operation-skip'];

    private const OPTIONS = [
        '-c', 'rerere.enabled=false', '-c', 'rebase.updateRefs=false', '-c', 'rebase.autoStash=false',
        '-c', 'merge.autoStash=false', '-c', 'merge.conflictStyle=diff3',
    ];

    public function __construct(
        private readonly GitStatus $status,
        private readonly GitHistory $history,
        private readonly GitLocalRefs $refs,
        private readonly GitConflict $conflict,
    ) {}

    /** @throws GitReadException Se a prévia caducou, a operação é incompatível ou o disco não está seguro para a troca. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current): array
    {
        if ($git->bare) {
            throw new GitReadException('Selecione uma cópia de trabalho para integrar revisões.');
        }
        if (! in_array($action, self::QUERIES, true) && ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confirme a operação e o impacto sobre o índice e o disco.');
        }
        $state = $current ?? $this->status->snapshot($git, false);
        if ($action === 'conflict-detail' || $action === 'conflict-resolve') {
            return $this->conflict->execute($git, $action, $input, $project, $state);
        }
        if ($action === 'integrate' || $action === 'integration-preview') {
            $preview = $this->preview($git, $input, $state);
            if ($action === 'integration-preview') {
                return $preview;
            }
            if (! $preview['canIntegrate']) {
                throw new GitReadException($preview['reason']);
            }
            if ($preview['review'] !== ($input['review'] ?? null)) {
                throw new GitReadException('As revisões mudaram. Refaça a prévia da integração.');
            }

            return $this->start($git, $preview);
        }

        return $this->resume($git, $action, $state);
    }

    /** O conjunto de caminhos tocados pelos dois lados indica risco, não a certeza de conflito de linhas. */
    private function preview(GitReader $git, array $input, array $state): array
    {
        $data = validator($input, [
            'strategy' => ['required', 'in:ff,merge,rebase'], 'hash' => ['required', 'string', 'max:64'],
        ])->validate();
        if (! $state['head'] || $state['branch'] === null) {
            throw new GitReadException('A integração exige uma branch local com pelo menos um commit.');
        }
        $head = $state['head'];
        $strategy = $data['strategy'];
        $hash = $git->commitId($data['hash']);
        $base = trim($git->read(['merge-base', $head, $hash], optional: true) ?? '');
        if ($base === '') {
            throw new GitReadException('Não foi possível encontrar uma base comum no histórico disponível.');
        }
        [$ahead, $behind] = array_map('intval', explode("\t", trim($git->read(['rev-list', '--count', '--left-right', $head.'...'.$hash, '--']))));
        $fastForward = $base === $head;
        $incoming = $this->history->files($git, ['diff', $base, $hash]);
        $local = $fastForward ? ['files' => [], 'truncated' => false] : $this->history->files($git, ['diff', $base, $head]);
        $paths = static fn (array $diff) => array_unique(array_filter([...array_column($diff['files'], 'path'),
            ...array_column($diff['files'], 'oldPath')], static fn ($name) => $name !== null));
        $risks = array_values(array_intersect($paths($incoming), $paths($local)));
        $files = $incoming['files'];
        $truncated = $incoming['truncated'] || $local['truncated'];
        $reason = match (true) {
            $state['operation'] !== null => 'Conclua a operação em andamento antes de iniciar outra.',
            $state['changes'] !== [] => 'Faça commit ou guarde as alterações locais e os arquivos novos antes de integrar.',
            $behind === 0 => 'Esta branch já contém a revisão selecionada.',
            $strategy === 'ff' && ! $fastForward => 'As revisões divergiram. Escolha merge ou rebase.',
            $truncated => 'A lista de arquivos está incompleta. Não foi possível revisar a integração inteira.',
            default => '',
        };
        if ($reason === '') {
            $affected = implode("\0", [...$paths($incoming), ...$paths($local)]);
            if ($strategy === 'rebase' && ! $fastForward) {
                // Uma revisão intermediária pode alterar um caminho ausente na diferença líquida.
                $affected .= "\0".$git->read(['log', '--format=', '--no-renames', '--name-only', '--no-ext-diff', '--no-textconv',
                    '-z', $hash.'..'.$head, '--']);
            }
            try {
                $this->guard($git, $affected);
            } catch (GitReadException $failure) {
                $reason = $failure->getMessage();
            }
        }
        $canIntegrate = $reason === '';
        $review = hash('sha256', serialize([$state['branch'], $head, $hash, $strategy, $base, $risks, $canIntegrate]));

        return compact('head', 'hash', 'base', 'strategy', 'canIntegrate', 'reason', 'risks', 'files', 'truncated',
            'review', 'ahead', 'behind', 'fastForward');
    }

    /** O rebase faz checkouts intermediários. Não deixar um arquivo ignorado ocultar uma colisão de destino. */
    public function guard(GitReader $git, string $affected): void
    {
        $this->refs->guardPaths($git, $affected);
        $normalize = static fn (string $path) => PHP_OS_FAMILY === 'Windows' ? mb_strtolower($path) : $path;
        $paths = array_fill_keys(explode("\0", $normalize($affected)), true);
        $parents = [];
        foreach ($paths as $entry => $_) {
            $name = (string) $entry;
            while (($offset = strrpos($name, '/')) !== false) {
                $name = substr($name, 0, $offset);
                $parents[$name] = true;
            }
        }
        // Evita enumerar todos os arquivos em dependências ignoradas como vendor ou node_modules.
        $ignored = $git->read(['ls-files', '--others', '--ignored', '--exclude-standard', '--directory', '--no-empty-directory', '-z']);
        foreach (explode("\0", $normalize($ignored)) as $path) {
            $path = rtrim($path, '/');
            if ($path === '') {
                continue;
            }
            if (isset($parents[$path])) {
                throw new GitReadException('Uma pasta de destino está ocupada por um item ignorado. Mova-o antes de prosseguir.');
            }
            while (true) {
                if (isset($paths[$path])) {
                    throw new GitReadException('A integração pode substituir um arquivo ignorado. Mova-o antes de prosseguir.');
                }
                if (($offset = strrpos($path, '/')) === false) {
                    break;
                }
                $path = substr($path, 0, $offset);
            }
        }
    }

    /** Ao atualizar uma pilha, a mãe pode ter sido reescrita. Reaplique apenas os commits depois da antiga base da filha. */
    public function updateStack(GitReader $git, array $preview, string $base): array
    {
        if (! $preview['canIntegrate'] || $preview['strategy'] !== 'rebase'
            || $git->read(['merge-base', '--is-ancestor', $git->commitId($base), $preview['head']], true) === null) {
            throw new GitReadException('Não foi possível confirmar a base da pilha.');
        }

        return $this->start($git, $preview, $base);
    }

    private function start(GitReader $git, array $preview, ?string $stackBase = null): array
    {
        $hash = $preview['hash'];
        $rebase = $preview['strategy'] === 'rebase';
        if (! $rebase && $git->read(['config', '--local', '--get-regexp', '^branch\..*\.mergeoptions$'], optional: true) !== null) {
            throw new GitReadException('O repositório configura opções adicionais de merge. Revise-as antes de integrar.');
        }
        $args = $rebase
            ? ['rebase', '--merge', '--strategy=ort', '--no-autosquash', '--no-autostash', '--no-rebase-merges',
                '--no-update-refs', '--no-fork-point', '--no-gpg-sign', ...($stackBase ? ['--onto', $hash, $stackBase] : [$hash])]
            : ['merge', '--strategy=ort', '--no-edit', '--no-overwrite-ignore', '--no-autostash', '--no-gpg-sign',
                $preview['strategy'] === 'ff' ? '--ff-only' : '--no-ff', $hash];

        return $this->run($git, $args, 'Integração concluída.', $rebase);
    }

    /** Inicia somente um commit por vez. A retomada não aceita uma fila de instruções do repositório. */
    public function applyCommit(GitReader $git, string $kind, string $hash, ?int $parent): array
    {
        if (! in_array($kind, ['cherry-pick', 'revert'], true) || file_exists($git->metadata.'/sequencer')) {
            throw new GitReadException('Conclua a sequência pendente no ambiente de origem.');
        }
        $args = [$kind, '--no-edit', '--no-gpg-sign', ...($parent ? ['-m', (string) $parent] : []), $git->commitId($hash), '--'];

        return $this->run($git, $args, 'Commit aplicado em uma nova revisão.', false);
    }

    private function resume(GitReader $git, string $action, array $state): array
    {
        $operation = $state['operation'];
        $rebase = $operation === 'Rebase';
        $single = in_array($operation, ['Cherry-pick', 'Revert'], true);
        if (! $single && ! $rebase && $operation !== 'Merge') {
            throw new GitReadException('Não há uma operação de integração em andamento.');
        }
        if ($single && Cache::get($this->key($git).':single') !== $this->singleState($git, $operation)) {
            throw new GitReadException('A aplicação do commit foi iniciada ou alterada externamente. Conclua-a na origem.');
        }
        if ($rebase && Cache::get($this->key($git)) !== $this->rebaseState($git)) {
            throw new GitReadException('O rebase foi iniciado ou alterado externamente. Conclua-o no ambiente de origem.');
        }
        if ($action === 'operation-skip' && ! $rebase && ! $single) {
            throw new GitReadException('Não é possível pular um merge.');
        }
        if ($action === 'operation-continue' && $git->read(['ls-files', '--unmerged', '-z']) !== '') {
            throw new GitReadException('Resolva todos os arquivos em conflito antes de continuar.');
        }
        $command = match ($action) {
            'operation-continue' => '--continue',
            'operation-skip' => '--skip',
            'operation-abort' => '--abort',
        };
        if ($rebase) {
            if ($git->read(['ls-files', '--others', '--exclude-standard', '-z']) !== '') {
                throw new GitReadException('Mova os novos arquivos não rastreados antes de alterar a sequência de rebase.');
            }
            // O usuário pode ter criado arquivos ignorados enquanto resolvia os conflitos.
            $folder = $git->metadata.'/rebase-merge/';
            $start = trim((string) @file_get_contents($folder.'orig-head'));
            $onto = trim((string) @file_get_contents($folder.'onto'));
            if (! preg_match('/\A[a-f0-9]{40,64}\z/', $start) || ! preg_match('/\A[a-f0-9]{40,64}\z/', $onto)) {
                throw new GitReadException('Revisões da sequência de rebase inválidas.');
            }
            $this->guard($git, $git->read(['log', '--format=', '--no-renames', '--name-only', '--no-ext-diff', '--no-textconv',
                '-z', $onto.'...'.$start, '--']));
        }
        if ($single && $command !== '--continue') {
            if ($git->read(['ls-files', '--others', '--exclude-standard', '-z']) !== '') {
                throw new GitReadException('Mova arquivos novos antes de descartar a resolução.');
            }
            $this->guard($git, $git->read(['diff', '--name-only', '--no-renames', '--no-ext-diff', '--no-textconv', '-z', 'HEAD', '--']));
        }
        $args = [strtolower($operation), $command];
        $message = match ($command) {
            '--continue' => $operation.' concluído.',
            '--abort' => $operation.' cancelado.',
            '--skip' => $single ? 'Aplicação do commit cancelada.' : 'Commit pulado. Rebase retomado.',
        };

        return $this->run($git, $args, $message, $rebase);
    }

    /** Em caso de conflito o Git retorna erro, mas o novo estado do índice precisa chegar à interface. */
    private function run(GitReader $git, array $args, string $message, bool $rebase): array
    {
        $git->guardWrite();
        $env = ['GIT_EDITOR' => 'true'];
        foreach (['name', 'email'] as $field) {
            if (! trim($git->read(['config', '--local', '--get', 'user.'.$field], optional: true) ?? '')) {
                $env['GIT_COMMITTER_'.strtoupper($field)] = preg_replace('/[<>\x00-\x1f\x7f]/', '', auth()->user()->$field);
                if (! $rebase && $args[0] !== 'cherry-pick') {
                    $env['GIT_AUTHOR_'.strtoupper($field)] = $env['GIT_COMMITTER_'.strtoupper($field)];
                }
            }
        }
        $failure = null;
        try {
            $git->write([...self::OPTIONS, ...$args], env: $env);
        } catch (GitReadException $error) {
            $failure = $error;
        }
        $conflicts = $git->read(['ls-files', '--unmerged', '-z']) !== '';
        $operation = $this->status->snapshot($git, false)['operation'];
        if (in_array($args[0], ['cherry-pick', 'revert'], true)) {
            if ($operation === ucfirst($args[0])) {
                Cache::forever($this->key($git).':single', $this->singleState($git, $operation));
                if ($failure && ! $conflicts && ! in_array('--abort', $args, true)) {
                    return ['message' => 'Aplicação pausada. Revise o preparo ou pule o commit vazio em Alterações.', 'operation' => $operation, 'conflicts' => false];
                }
            } else {
                Cache::forget($this->key($git).':single');
            }
        }
        if ($rebase && $operation === 'Rebase') {
            Cache::forever($this->key($git), $this->rebaseState($git));
        } elseif ($rebase) {
            Cache::forget($this->key($git));
        }
        if ($failure) {
            if (! $conflicts || in_array('--abort', $args, true)) {
                throw $failure;
            }
            $message = 'Integração pausada. Resolva os conflitos antes de continuar.';
        }

        return compact('message', 'operation', 'conflicts');
    }

    private function key(GitReader $git): string
    {
        return 'git-rebase:'.hash('sha256', $git->metadata);
    }

    private function singleState(GitReader $git, string $operation): string
    {
        if (file_exists($git->metadata.'/sequencer')) {
            throw new GitReadException('A sequência mudou. Conclua a operação na origem.');
        }
        $ref = $operation === 'Revert' ? 'REVERT_HEAD' : 'CHERRY_PICK_HEAD';

        return hash('sha256', $git->read(['symbolic-ref', '--quiet', 'HEAD']).$git->read(['rev-parse', 'HEAD', $ref, '--']));
    }

    /** A sequência do Git pode conter instruções executáveis. Não retomar roteiros externos ou alterados entre etapas. */
    private function rebaseState(GitReader $git): string
    {
        $folder = $git->metadata.DIRECTORY_SEPARATOR.'rebase-merge';
        if (is_link($folder) || realpath($folder) !== $folder || ! is_dir($folder)) {
            throw new GitReadException('Não foi possível validar a sequência de rebase.');
        }
        $state = [];
        foreach (scandir($folder) as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $folder.DIRECTORY_SEPARATOR.$entry;
            if (is_link($path) || realpath($path) !== $path || ! is_file($path) || ! ($hash = @hash_file('sha256', $path))) {
                throw new GitReadException('Há arquivos inesperados na sequência de rebase.');
            }
            $state[$entry] = $hash;
        }

        return hash('sha256', serialize($state));
    }
}
