<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/** Lê histórico e árvores sob demanda. Os caminhos são literais, exceto no campo de padrão de nomes. */
final class GitHistory
{
    private const PAGE = 50;

    private const FILES = 3000;

    private const FORMAT = '--format=%H%x00%P%x00%aI%x00%an%x00%s';

    /** Os mesmos critérios delimitam a lista de commits e as estatísticas de atividade. */
    public static function filterRules(): array
    {
        $search = ['nullable', 'string', 'max:256', 'not_regex:/\x00/'];

        return [
            'mode' => ['sometimes', 'string', 'in:local,out,in'], 'ref' => ['nullable', 'string', 'max:64'],
            'q' => $search, 'author' => $search, 'changed' => $search,
            'hash' => ['nullable', 'string', 'regex:/\A[0-9a-fA-F]{4,64}\z/'],
            'path' => ['nullable', 'string', 'max:4096'], 'follow' => ['sometimes', 'boolean:strict'],
            'pattern' => ['nullable', 'string', 'max:128', 'not_regex:/[\\\\:\x00-\x1f]/'],
            'since' => ['nullable', 'date_format:Y-m-d'], 'until' => ['nullable', 'date_format:Y-m-d'],
        ];
    }

    /**
     * Aceita somente hashes de commits alcançáveis. O prefixo pesquisado localiza uma revisão exata.
     *
     * @throws GitReadException Ao combinar filtros incompatíveis ou escolher uma revisão ambígua.
     */
    public function log(GitReader $git, array $input, array $options): ?string
    {
        // A validação de campos opcionais do framework ignora strings compostas apenas por brancos e NUL.
        foreach (['q', 'author', 'changed', 'pattern', 'hash', 'since', 'until'] as $key) {
            if (str_contains($input[$key] ?? '', "\0")) {
                throw new GitReadException('O filtro contém um caractere inválido.');
            }
        }
        $range = match ($input['mode'] ?? 'local') {
            'in' => 'HEAD..@{upstream}',
            'out' => '@{push}..HEAD',
            default => isset($input['ref']) ? $git->commitId($input['ref']) : 'HEAD',
        };
        if (isset($input['hash'])) {
            if ($range !== 'HEAD') {
                throw new GitReadException('Para localizar um hash, use o histórico local sem outra referência.');
            }
            $prefix = strtolower($input['hash']);
            $oid = trim($git->read(['rev-parse', '--verify', '--end-of-options', $prefix.'^{commit}'], optional: true) ?? '');
            if (! str_starts_with($oid, $prefix)) {
                throw new GitReadException('O hash é ambíguo ou inexistente. Confira o identificador do commit.');
            }
            $range = $git->commitId($oid).'^!';
        }
        if ($range === 'HEAD' && $git->read(['rev-parse', '--verify', 'HEAD'], optional: true) === null) {
            return null;
        }
        $path = $input['path'] ?? '';
        $pattern = $input['pattern'] ?? '';
        $args = ['log', '-z', '--no-notes', '--no-show-signature', '--no-textconv', '--no-ext-diff',
            ...$options, '-i', '--fixed-strings'];
        if ($pattern !== '') {
            if ($path !== '' || preg_match('~(^|/)(?:\.{1,2}|\.git|)(?:/|$)~i', $pattern)) {
                throw new GitReadException('Use um padrão de nomes relativo, sem informar um caminho exato.');
            }
            // O servidor define o único tipo de pathspec autorizado fora do modo literal.
            array_unshift($args, '--no-literal-pathspecs');
            $path = ':(glob,icase)'.(str_contains($pattern, '/') ? '' : '**/').$pattern;
        }
        if ($input['follow'] ?? false) {
            if ($path === '' || $pattern !== '') {
                throw new GitReadException('Informe um arquivo específico para seguir renomeações.');
            }
            $args[] = '--follow';
        }
        if (isset($input['since'], $input['until']) && $input['since'] > $input['until']) {
            throw new GitReadException('A data inicial deve ser anterior ou igual à data final.');
        }
        if (isset($input['since'])) {
            $args[] = '--since-as-filter='.$input['since'].'T00:00:00Z';
        }
        if (isset($input['until'])) {
            $args[] = '--until='.$input['until'].'T23:59:59Z';
        }
        if (isset($input['q'])) {
            $args[] = '--grep='.$input['q'];
        }
        if (isset($input['author'])) {
            $args[] = '--author='.$input['author'];
        }
        if (isset($input['changed']) && $input['changed'] !== '') {
            $args[] = '-S'.$input['changed'];
        }
        $args[] = $range;
        $args[] = '--';
        if ($path !== '') {
            $args[] = $path;
        }

        return $git->read($args);
    }

    public function page(GitReader $git, array $input): array
    {
        $offset = $input['offset'] ?? 0;
        $raw = $this->log($git, $input, ['--topo-order', self::FORMAT, '--max-count='.(self::PAGE + 1), '--skip='.$offset]);
        $page = $this->parse($raw ?? '');
        // Os commits internos do índice e de arquivos novos pertencem ao stash, fora da paginação normal.
        if (($input['stashes'] ?? false) && $offset === 0 && ($input['mode'] ?? 'local') === 'local' && ! $git->bare) {
            $page['stashes'] = $this->parse($git->read(['stash', 'list', '-z', '--no-show-signature',
                '--max-count='.(self::PAGE + 1), self::FORMAT]));
        }

        return $page;
    }

    /** A seleção refere-se ao texto já validado da revisão inicial. O Git acompanha mudanças de posição e de nome. */
    public function selection(GitReader $git, string $hash, string $path, int $line, int $end, int $offset): array
    {
        return $this->parse($git->read(['log', '-z', '--no-notes', '--no-show-signature', '--no-textconv', '--no-ext-diff',
            self::FORMAT, '--no-patch', '--max-count='.(self::PAGE + 1), '--skip='.$offset, '-L', "$line,$end:$path", $hash]));
    }

    private function parse(string $raw): array
    {
        $rows = explode("\0", $raw);
        $commits = [];
        for ($i = 0; isset($rows[$i + 4]) && count($commits) < self::PAGE; $i += 5) {
            [$hash, $parents, $date, $author, $subject] = array_slice($rows, $i, 5);
            $parents = $parents === '' ? [] : explode(' ', $parents);
            $commits[] = compact('hash', 'parents', 'date', 'author', 'subject');
        }

        return ['commits' => $commits, 'more' => isset($rows[$i + 4])];
    }

    /** A primeira revisão parte do vazio. Um merge admite qualquer um de seus pais explícitos. */
    public function commit(GitReader $git, string $hash, ?string $parent): array
    {
        $git->commitId($hash);
        $parents = explode(' ', trim($git->read(['rev-list', '--parents', '--max-count=1', $hash, '--'])));
        array_shift($parents);
        if ($parent !== null && ! in_array($parent, $parents, true)) {
            throw new GitReadException('A revisão não é um dos pais deste commit.');
        }

        return $this->files($git, $parents
            ? ['diff', $parent ?? $parents[0], $hash]
            : ['diff-tree', '--root', '-r', '--no-commit-id', $hash]);
    }

    public function changes(GitReader $git, string $from, string $to): array
    {
        if ($git->bare && ($from === 'disk' || $to === 'disk')) {
            throw new GitReadException('Este repositório não tem cópia de trabalho.');
        }
        if ($from === 'disk' && $to === 'disk') {
            return ['files' => [], 'truncated' => false];
        }
        $args = match (true) {
            $from === 'disk' => ['diff', '-R', $git->commitId($to)],
            $to === 'disk' => ['diff', $git->commitId($from)],
            default => ['diff', $git->commitId($from), $git->commitId($to)],
        };

        return $this->files($git, $args);
    }

    /** Interpreta o diff de revisões já resolvidas pelo histórico ou pela pilha local de stashes. */
    public function files(GitReader $git, array $args): array
    {
        $raw = $git->read([...$args, '-z', '-M', '-C', '--no-ext-diff', '--no-textconv', '--ignore-submodules=dirty', '--name-status', '--']);
        $items = explode("\0", $raw);
        $files = [];
        for ($i = 0; isset($items[$i + 1]);) {
            if (count($files) === self::FILES) {
                return ['files' => $files, 'truncated' => true];
            }
            $status = $items[$i++][0];
            $oldPath = ($status === 'R' || $status === 'C') ? $items[$i++] : null;
            $path = $items[$i++];
            $files[] = compact('path', 'oldPath', 'status');
        }

        return ['files' => $files, 'truncated' => false];
    }

    public function tree(GitReader $git, string $ref, string $folder): array
    {
        $tree = $git->commitId($ref).($folder === '' ? '' : ':'.$folder);
        $rows = $git->read(['ls-tree', '-z', $tree]);
        $entries = [];
        foreach (explode("\0", $rows) as $row) {
            if ($row === '') {
                continue;
            }
            if (count($entries) === self::FILES) {
                return ['entries' => $entries, 'truncated' => true];
            }
            [$header, $name] = explode("\t", $row, 2);
            $path = ($folder === '' ? '' : $folder.'/').$name;
            $type = str_contains($header, ' tree ') ? 'directory' : 'file';
            $entries[] = compact('path', 'name', 'type');
        }

        return ['entries' => $entries, 'truncated' => false];
    }
}
