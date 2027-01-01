<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use Illuminate\Support\Facades\Cache;

/**
 * Prepara e aplica operações locais sobre o histórico. A confirmação vincula a conta à prévia revista.
 * O desfazer fica disponível somente para resultados cuja inversão pode reconstituir as três camadas.
 */
final class GitRecovery
{
    public const QUERIES = ['recovery-info', 'recovery-sequence', 'recovery-preview'];

    public const ACTIONS = [...self::QUERIES, 'recovery-apply'];

    public function __construct(
        private readonly GitStatus $status,
        private readonly GitHistory $history,
        private readonly GitIntegration $integration,
        private readonly GitLocalRefs $refs,
        private readonly GitRewrite $rewrite,
        private readonly GitBisect $bisect,
        private readonly GitFlow $flow,
        private readonly GitIndex $index,
        private readonly GitCommit $commit,
    ) {}

    /** @throws GitReadException Quando a origem não é verificável ou o resultado da prévia mudou. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        $state = $current ?? $this->status->snapshot($git, false);
        if ($git->bare || ! $state['head']) {
            throw new GitReadException('Escolha uma cópia de trabalho com pelo menos um commit.');
        }
        if ($action === 'recovery-info') {
            $entries = $this->reflog($git, $state, $input['logRef'] ?? '');
            $undo = $this->undo($git, $state);
            $bisect = $this->bisect->info($git, $state);
            $parent = trim($git->read(['rev-parse', '--verify', 'HEAD^1'], optional: true) ?? '');

            return compact('entries', 'undo', 'bisect', 'parent');
        }
        if ($action === 'recovery-sequence') {
            $hash = validator($input, ['hash' => ['required', 'string', 'max:64']])->validate()['hash'];
            $items = $this->rewrite->entries($git, $hash, $state['head']);

            return ['items' => array_values(array_map(static fn ($item) => array_intersect_key($item, array_flip(['hash', 'subject', 'message'])), $items))];
        }
        $data = $this->validate($input);
        $plan = $this->plan($git, $state, $data);
        $review = hash_hmac('sha256', serialize([$project->id, auth()->id(), $state['version'], $data, $plan]), config('app.key'));
        if ($action === 'recovery-preview') {
            return compact('review') + array_intersect_key($plan, array_flip(['title', 'effects', 'paths', 'confirmation', 'stash']));
        }
        if (($input['confirmed'] ?? null) !== true || ! is_string($input['review'] ?? null) || ! hash_equals($review, $input['review'])
            || ($plan['confirmation'] !== '' && $plan['confirmation'] !== ($input['typed'] ?? null))) {
            throw new GitReadException('Confira novamente a prévia e confirme o destino exato da operação.');
        }

        return $this->apply($git, $state, $plan);
    }

    private function validate(array $input): array
    {
        $kind = validator($input, [
            'kind' => ['required', 'string', 'in:reset,recover,undo,revert,cherry-pick,rebase,fixup,bisect,flow-start,flow-finish'],
        ])->validate()['kind'];
        $hash = ['required', 'string', 'regex:/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/'];
        $name = ['required', 'string', 'max:220', 'not_regex:/[\x00-\x20\x7f]/'];
        $message = ['nullable', 'string', 'max:65536', 'not_regex:/\x00/'];
        $rules = match ($kind) {
            'recover' => ['hash' => $hash, 'name' => $name, 'logRef' => ['nullable', 'string', 'max:240']],
            'reset' => ['hash' => $hash, 'mode' => ['required', 'string', 'in:soft,mixed,hard']],
            'revert', 'cherry-pick' => ['hash' => $hash, 'parent' => ['sometimes', 'integer:strict', 'min:1']],
            'rebase' => [
                'hash' => $hash, 'steps' => ['required', 'list', 'min:1', 'max:30'],
                'steps.*' => ['required', 'array:hash,step,message,second,paths'],
                'steps.*.hash' => $hash, 'steps.*.step' => ['required', 'string', 'in:pick,edit,squash,fixup,drop,split'],
                'steps.*.message' => $message, 'steps.*.second' => $message,
                'steps.*.paths' => ['sometimes', 'list', 'max:3000'],
                'steps.*.paths.*' => ['required', 'string', 'max:4096'],
            ],
            'bisect' => ['bisect' => ['required', 'string', 'in:start,good,bad,skip,reset'], 'hash' => ['sometimes', ...$hash]],
            'flow-start', 'flow-finish' => ['flow' => ['required', 'string', 'in:feature,release,hotfix'], 'name' => $name, 'main' => $name, 'develop' => $name],
            'fixup' => ['hash' => $hash],
            'undo' => [],
        };

        return ['kind' => $kind] + validator($input, $rules + ['stash' => ['sometimes', 'boolean:strict']], [
            'hash.*' => 'Selecione uma revisão válida.',
            'name.*' => 'Informe um nome de referência sem espaços.',
            'steps.*' => 'Confira a ordem, os arquivos e a ação de cada commit.',
        ])->validate();
    }

    private function plan(GitReader $git, array $state, array $data): array
    {
        $kind = $data['kind'];
        $head = $state['head'];
        $branch = $state['branch'];
        $confirmation = '';
        $paths = $effects = [];
        $hash = $data['hash'] ?? null;
        $stash = ($data['stash'] ?? false) && (bool) $state['changes'];
        if ($state['operation'] !== null && ! ($kind === 'bisect' && $state['operation'] === 'Bisect')) {
            throw new GitReadException('Conclua a operação em andamento antes de mudar o histórico.');
        }
        if ($branch === null && ! in_array($kind, ['bisect', 'recover', 'flow-start'], true)) {
            throw new GitReadException('Entre em uma branch local ou recupere a revisão em uma nova branch.');
        }
        if ($state['truncated'] || array_filter($state['changes'], fn ($row) => $row['conflict'])) {
            throw new GitReadException('Confira as mudanças locais e resolva os conflitos antes de prosseguir.');
        }
        if (file_exists($git->metadata.'/sequencer') || is_link($git->metadata.'/sequencer')) {
            throw new GitReadException('Conclua a sequência de commits no Git de origem.');
        }
        if ($stash && ! in_array($kind, ['cherry-pick', 'revert', 'rebase', 'flow-start'], true)) {
            throw new GitReadException('Guarde as alterações em stash separadamente antes desta operação.');
        }
        if (! $stash && $state['changes'] && ! in_array($kind, ['recover', 'undo', 'fixup', 'reset', 'flow-finish'], true)) {
            throw new GitReadException('Faça commit ou guarde as mudanças em stash primeiro.');
        }
        if ($hash !== null && ! in_array($kind, ['recover', 'bisect'], true)) {
            $git->commitId($hash);
        }
        $work = array_column($state['changes'], 'path');
        if ($stash || $kind === 'reset') {
            if ($work && ($stash || $data['mode'] === 'hard')) {
                $data['disk'] = $this->index->diskReview($git, $work);
            }
            $paths = [...$work, ...array_column($state['changes'], 'oldPath')];
        }
        if ($stash) {
            $effects[] = 'Guarda as alterações e arquivos novos em stash. Tenta restaurá-los com o preparo original quando a operação terminar sem conflitos.';
        }
        switch ($kind) {
            case 'undo':
            case 'reset':
                if ($kind === 'undo') {
                    $undo = $this->undo($git, $state) ?? throw new GitReadException('O estado mudou. Não é mais possível desfazer automaticamente.');
                    $hash = $undo['hash'];
                    $mode = $undo['mode'];
                    $title = 'Desfazer · '.$undo['title'];
                } else {
                    $mode = $data['mode'];
                    $title = 'Reset · '.$mode;
                    if ($mode === 'hard' && array_filter($state['changes'], fn ($row) => $row['x'] === '?')) {
                        throw new GitReadException('Guarde ou mova os arquivos novos antes do reset rígido.');
                    }
                }
                $paths = [...$paths, ...$this->changed($git, $head, $hash)];
                $effects[] = 'Branch '.$branch.' · '.substr($head, 0, 8).' → '.substr($hash, 0, 8);
                $effects[] = $mode === 'soft' ? 'Índice preservado.' : 'Índice substituído pela revisão de destino.';
                $effects[] = $mode === 'hard' ? 'Disco substituído. Alterações locais rastreadas serão descartadas.' : 'Disco preservado.';
                if ($mode === 'hard') {
                    $confirmation = $branch;
                }
                $data['mode'] = $mode;
                $data['hash'] = $hash;
                break;
            case 'recover':
                if (! in_array($hash, array_column($this->reflog($git, $state, $data['logRef'] ?? ''), 'hash'), true)) {
                    throw new GitReadException('A revisão não consta mais no reflog selecionado.');
                }
                if (str_starts_with($data['name'], '-') || strtoupper($data['name']) === 'HEAD'
                    || $git->read(['check-ref-format', 'refs/heads/'.$data['name']], optional: true) === null
                    || $git->read(['show-ref', '--verify', '--quiet', 'refs/heads/'.$data['name']], optional: true) !== null) {
                    throw new GitReadException('Escolha um nome válido e livre para a branch de recuperação.');
                }
                $title = 'Recuperar referência';
                $effects[] = 'Cria '.$data['name'].' em '.substr($hash, 0, 8).'. Mantém HEAD, índice e disco.';
                break;
            case 'cherry-pick':
            case 'revert':
                $parents = explode(' ', trim($git->read(['rev-list', '--parents', '-1', $hash, '--'])));
                array_shift($parents);
                $n = $data['parent'] ?? 1;
                if (($parents && ! isset($parents[$n - 1])) || (count($parents) > 1 && ! isset($data['parent']))) {
                    throw new GitReadException('Escolha o número do pai que serve de base para o merge.');
                }
                $data['parent'] = count($parents) > 1 ? $n : null;
                $files = $this->history->commit($git, $hash, $parents[$n - 1] ?? null);
                if ($files['truncated']) {
                    throw new GitReadException('A lista de alterações do commit está incompleta.');
                }
                $paths = [...$paths, ...array_column($files['files'], 'path'), ...array_column($files['files'], 'oldPath')];
                $title = ucfirst($kind).' · '.substr($hash, 0, 8);
                $effects[] = $kind === 'revert' ? 'Cria um commit que inverte as mudanças em '.$branch.'.' : 'Aplica as mudanças em um novo commit de '.$branch.'.';
                $effects[] = 'Atualiza índice e disco. Se houver conflitos, resolva-os em Alterações.';
                break;
            case 'fixup':
                if ($git->read(['merge-base', '--is-ancestor', $hash, $head], optional: true) === null) {
                    throw new GitReadException('Escolha um commit da história atual para corrigir.');
                }
                $preview = $this->commit->execute($git, 'commit-preview', []);
                if (! $preview['files']) {
                    throw new GitReadException('Prepare as alterações para o fixup.');
                }
                $title = 'Fixup · '.substr($hash, 0, 8);
                $effects = ['Cria um commit fixup! com todo o preparo. Use Organizar fixups no rebase para incorporá-lo.', ...$preview['warnings']];
                $paths = array_column($preview['files'], 'path');
                break;
            case 'rebase':
                $data['plan'] = $this->rewrite->plan($git, $hash, $head, $data['steps']);
                $title = 'Rebase interativo';
                $effects[] = 'Reescreve a sequência após '.substr($hash, 0, 8).'. Novos commits terão outros hashes e perderão as assinaturas originais.';
                $labels = ['pick' => 'Manter', 'edit' => 'Editar', 'squash' => 'Juntar', 'fixup' => 'Corrigir', 'drop' => 'Descartar', 'split' => 'Dividir'];
                foreach ($data['plan'] as $item) {
                    $effects[] = $labels[$item['step']].' · '.substr($item['hash'], 0, 8).' · '.strtok($item['message'], "\r\n");
                    if ($item['step'] === 'split') {
                        $effects[] = 'Primeira parte · '.implode(', ', $item['paths']);
                        $effects[] = 'Segunda parte · '.strtok($item['second'], "\r\n");
                    }
                }
                $paths = [...$paths, ...explode("\0", $git->read(['log', '--format=', '--no-renames', '--name-only', '--no-ext-diff',
                    '--no-textconv', '-z', $hash.'..'.$head, '--']))];
                $confirmation = $branch;
                break;
            case 'bisect':
                $title = 'Busca de regressão · bisect';
                $data['plan'] = $this->bisect->plan($git, $state, $data);
                $effects[] = match ($data['bisect']) {
                    'start' => 'Usa '.substr($hash, 0, 8).' como boa e HEAD como ruim.',
                    'reset' => 'Encerra a busca e restaura '.$data['plan']['saved']['branch'].'.',
                    'good' => 'Marca a revisão atual como boa.',
                    'bad' => 'Marca a revisão atual como ruim.',
                    'skip' => 'Pula a revisão atual. O resultado pode ficar ambíguo.',
                };
                $effects[] = 'O Git poderá trocar HEAD, índice e arquivos no disco.';
                break;
            case 'flow-start':
            case 'flow-finish':
                $flow = $data['plan'] = $this->flow->plan($git, $state, $data);
                $title = 'Gitflow · '.$flow['name'];
                foreach ($flow['targets'] as $name) {
                    $paths = [...$paths, ...$this->changed($git, $head, $flow['pending'][$name])];
                }
                if ($flow['start']) {
                    $effects[] = 'Cria e abre a branch de trabalho a partir de '.$flow['targets'][0].'. Atualiza o índice e os arquivos.';
                } else {
                    $effects[] = 'Integra em '.implode(' → ', $flow['targets']).'. Preserva a branch de trabalho, o índice e o disco.';
                    if ($flow['tag'] !== null) {
                        $effects[] = 'Cria a tag local '.$flow['tag'].' no merge da branch principal.';
                    }
                }
                break;
        }
        if (in_array($kind, ['reset', 'rebase'], true)
            && $git->read(['for-each-ref', '--format=%(refname)', '--count=1', '--contains='.$head, 'refs/remotes']) !== '') {
            $effects[] = 'Uma referência remota conhecida já contém a ponta atual. Confira o impacto antes de reescrever a história.';
        }
        $paths = array_values(array_unique(array_filter($paths, static fn ($path) => $path !== null && $path !== '')));
        if (count($paths) > 3000) {
            throw new GitReadException('A operação excede 3.000 caminhos. Escolha um intervalo menor.');
        }
        if (! in_array($kind, ['recover', 'fixup', 'flow-finish'], true) && ! in_array($data['mode'] ?? null, ['soft', 'mixed'], true)) {
            if (preg_match('/(?:^|\x00)[a-zS] /', $git->read(['ls-files', '-v', '-z']))) {
                throw new GitReadException('Há arquivos rastreados ocultos do status local. Confira a cópia de trabalho no Git de origem.');
            }
            $this->integration->guard($git, implode("\0", $paths));
        }
        if (! in_array($kind, ['recover', 'undo', 'reset', 'bisect', 'flow-start'], true)) {
            $effects[] = 'Os novos commits locais não executarão hooks nem receberão assinatura automática.';
        }

        return compact('title', 'effects', 'paths', 'confirmation', 'stash', 'data');
    }

    private function changed(GitReader $git, string $from, string $to): array
    {
        return explode("\0", $git->read(['diff', '--no-ext-diff', '--no-textconv', '--no-renames', '--name-only', '-z', $from, $to, '--']));
    }

    /** Só aceita hashes emitidos pelo reflog recente da própria cópia ou de uma branch local selecionada. */
    private function reflog(GitReader $git, array $state, mixed $ref): array
    {
        if (! is_string($ref) || ($ref !== '' && ! array_filter($state['refs'], fn ($item) => $item['type'] === 'local' && $item['name'] === $ref))) {
            throw new GitReadException('Escolha uma branch local para consultar o reflog.');
        }
        $target = $ref === '' ? 'HEAD' : 'refs/heads/'.$ref;
        $this->guardLog($git, $target);
        $rows = explode("\0", $git->read(['reflog', 'show', '--no-notes', '-100', '-z', '--date=iso-strict',
            '--format=%H%x00%gD%x00%gs', $target, '--']));
        $entries = [];
        for ($i = 0; isset($rows[$i + 2]); $i += 3) {
            [$hash, $selector, $subject] = array_slice($rows, $i, 3);
            $date = substr($selector, strlen($target) + 2, -1);
            // A mensagem de uma transferência externa pode trazer usuário, credencial ou endereço privado.
            $subject = preg_replace('~(?:[a-z][\w+.-]*://|[^@\s]+@[\w.-]+:)\S+~i', '[destino]', $subject);
            $entries[] = compact('hash', 'subject', 'date');
        }

        return $entries;
    }

    private function guardLog(GitReader $git, string $target): void
    {
        $path = $target === 'HEAD' ? $git->metadata : ($git->common ?? $git->metadata);
        foreach (explode('/', 'logs/'.$target) as $part) {
            $path .= DIRECTORY_SEPARATOR.$part;
            if (is_link($path) || (file_exists($path) && realpath($path) !== $path)) {
                throw new GitReadException('O reflog contém redirecionamentos. Confira os metadados do repositório.');
            }
        }
    }

    private function apply(GitReader $git, array $state, array $plan): array
    {
        $data = $plan['data'];
        $kind = $data['kind'];
        $head = $state['head'];
        $stash = null;
        $undoMode = null;
        $response = [];
        $git->guardWrite();
        if ($plan['stash']) {
            $this->refs->execute($git, 'stash-push', ['message' => 'MadHive · '.$plan['title'], 'untracked' => true]);
            $stash = trim($git->read(['rev-parse', '--verify', 'refs/stash']));
            $clean = $this->status->snapshot($git, false);
            if ($clean['changes'] || $clean['branch'] !== $state['branch'] || $clean['head'] !== $head) {
                throw new GitReadException('O estado mudou ao guardar as alterações. Confira o stash antes de continuar.');
            }
        }
        try {
            switch ($kind) {
                case 'undo':
                case 'reset':
                    $git->write(['reset', '--'.$data['mode'], $data['hash'], '--']);
                    $message = $kind === 'undo' ? 'Operação desfeita.' : 'Reset concluído.';
                    if ($kind === 'reset' && ! $state['changes'] && $head !== $data['hash']) {
                        $undoMode = $data['mode'];
                    }
                    break;
                case 'recover':
                    $git->write(['branch', '--no-track', '--', $data['name'], $data['hash']]);
                    $message = 'Revisão recuperada em '.$data['name'].'. A branch atual foi mantida.';
                    break;
                case 'cherry-pick':
                case 'revert':
                    $response = $this->integration->applyCommit($git, $kind, $data['hash'], $data['parent']);
                    $message = $response['message'];
                    if (! $response['operation']) {
                        $undoMode = 'hard';
                    }
                    break;
                case 'fixup':
                    $git->write(['commit', '--no-gpg-sign', '--no-edit', '--fixup='.$data['hash']], env: $this->rewrite->identity($git));
                    $message = 'Correção criada. Organize os fixups ao revisar a sequência de rebase.';
                    $undoMode = 'soft';
                    break;
                case 'rebase':
                    $before = $clean ?? $state;
                    $tip = $this->rewrite->replay($git, $data['hash'], $data['plan']);
                    $this->integration->guard($git, implode("\0", $this->changed($git, $head, $tip)));
                    if ($this->status->snapshot($git, false)['version'] !== $before['version']) {
                        throw new GitReadException('A cópia de trabalho mudou durante a montagem da sequência. A branch foi preservada.');
                    }
                    if ($head !== $tip) {
                        $git->write(['reset', '--hard', $tip, '--']);
                        $undoMode = 'hard';
                    }
                    $message = $head === $tip ? 'Sequência mantida.' : 'Histórico reescrito localmente.';
                    break;
                case 'bisect':
                    $message = $this->bisect->apply($git, $data['plan']);
                    break;
                case 'flow-start':
                case 'flow-finish':
                    $message = $this->flow->apply($git, $data['plan'], $head);
                    break;
            }
        } catch (GitReadException $failure) {
            if ($stash === null) {
                throw $failure;
            }

            return ['message' => $failure->getMessage().' As alterações locais continuam no stash '.substr($stash, 0, 8).'.'];
        }
        Cache::forget($this->key($git));
        if ($stash !== null && ! empty($response['operation'])) {
            $message .= ' Depois, reaplique o stash '.substr($stash, 0, 8).'.';
        } elseif ($stash !== null) {
            try {
                $message .= ' '.$this->refs->execute($git, 'stash-pop', ['hash' => $stash, 'index' => 0, 'restoreIndex' => true])['message'];
            } catch (GitReadException) {
                $message .= ' A restauração automática falhou. Confira o stash '.substr($stash, 0, 8).'.';
            }
            $response['conflicts'] = $git->read(['ls-files', '--unmerged', '-z']) !== '';
        } elseif ($undoMode !== null) {
            $after = $this->status->snapshot($git, false);
            $expected = match ($kind) {
                'rebase' => $tip,
                'reset' => $data['hash'],
                default => trim($git->read(['rev-parse', '--verify', 'HEAD^1'], optional: true) ?? '') === $head ? $after['head'] : null,
            };
            if ($expected && $after['head'] === $expected && $after['branch'] === $state['branch']
                && ! $after['operation'] && ! $after['truncated'] && ($undoMode !== 'hard' || ! $after['changes'])) {
                Cache::put($this->key($git), ['hash' => $head, 'title' => $plan['title'], 'mode' => $undoMode,
                    'version' => $after['version'], 'log' => $this->logStamp($git)], now()->addDay());
            }
        }

        return compact('message') + $response;
    }

    /** O estado e o reflog detectam tanto novas edições quanto uma branch movida e devolvida à posição anterior. */
    private function undo(GitReader $git, array $state): ?array
    {
        $saved = Cache::get($this->key($git));
        if (! $saved || $saved['version'] !== $state['version'] || $saved['log'] !== $this->logStamp($git)) {
            return null;
        }

        return array_intersect_key($saved, array_flip(['hash', 'title', 'mode']));
    }

    private function logStamp(GitReader $git): string
    {
        $this->guardLog($git, 'HEAD');

        return hash('sha256', $git->read(['reflog', 'show', '-10', '--date=raw', '--format=%H %gD %gs', 'HEAD', '--']));
    }

    private function key(GitReader $git): string
    {
        return 'git-undo:'.hash('sha256', auth()->id()."\0".$git->metadata);
    }
}
