<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/** Revisa uma única referência e envia o objeto exato, condicionado ao valor remoto que foi exibido. */
final class GitPublication
{
    public function __construct(
        private readonly GitTransport $transport,
        private readonly GitHistory $history,
    ) {}

    /**
     * A conferência de um lote ocorre depois de revalidar a prévia e antes do envio do pai.
     *
     * @throws GitReadException Se faltar uma base conhecida, a confirmação caducar ou o servidor rejeitar a operação.
     */
    public function execute(GitReader $git, Project $project, string $action, string $name, string $url, array $input, bool $same, ?callable $checkBatch = null): array
    {
        $batch = $checkBatch !== null;
        $label = ['required', 'string', 'max:240', 'not_regex:/[\x00-\x20\x7f]/'];
        $data = validator($input, [
            'kind' => ['required', 'in:branch,tag'],
            'target' => $label,
            'source' => ['sometimes', ...$label],
            'delete' => ['sometimes', 'boolean:strict'],
            'track' => ['sometimes', 'boolean:strict'],
        ])->validate();
        $delete = $data['delete'] ?? false;
        $branch = $data['kind'] === 'branch';
        $prefix = $branch ? 'refs/heads/' : 'refs/tags/';
        $target = $data['target'];
        $ref = $prefix.$target;
        $source = $delete ? '' : ($data['source'] ?? $target);
        foreach (array_unique($delete ? [$target] : [$target, $source]) as $part) {
            if (str_starts_with($part, '-') || strtoupper($part) === 'HEAD'
                || $git->read(['check-ref-format', $prefix.$part], optional: true) === null) {
                throw new GitReadException('Confira os nomes de origem e destino do envio.');
            }
        }
        $track = $data['track'] ?? false;
        if ($track && (! $same || ! $branch || $delete)) {
            throw new GitReadException('Para acompanhar no envio, use a mesma branch de destino para leitura e envio no mesmo servidor.');
        }
        $oid = '';
        $head = '';
        if (! $delete) {
            $oid = trim($git->read(['show-ref', '--verify', '--hash', $prefix.$source], optional: true) ?? '');
            if ($oid === '' || $git->read(['symbolic-ref', '-q', $prefix.$source], optional: true) !== null) {
                throw new GitReadException('A referência local deixou de existir. Atualize a lista.');
            }
            $head = trim($git->read(['rev-parse', '--verify', $oid.'^{commit}']));
        }
        if ($batch && ($delete || ! $branch || $oid !== ($input['head'] ?? null))) {
            throw new GitReadException('A referência deixou de corresponder à seleção do lote.');
        }
        $expected = $this->tip($git, $project, $url, $ref);
        if ($delete && $expected === '') {
            throw new GitReadException('A referência não existe mais no remoto.');
        }
        if (! $delete && $expected === $oid) {
            if ($batch) {
                return ['skipped' => true, 'message' => 'O destino já contém esta versão.', 'oid' => $oid, 'expected' => $expected];
            }

            throw new GitReadException('O destino já contém esta versão.');
        }
        $base = '';
        $rewrite = false;
        if ($expected !== '' && ! $delete) {
            if ($branch) {
                try {
                    $base = $git->commitId($expected);
                } catch (GitReadException) {
                    throw new GitReadException('A revisão remota não está disponível localmente. Busque o destino e confira a diferença.');
                }
                $rewrite = $git->read(['merge-base', '--is-ancestor', $base, $head], optional: true) === null;
            } else {
                $rewrite = true;
            }
        }
        if ($batch && $rewrite) {
            throw new GitReadException('O envio exige reescrita. Revise a divergência em Remotos antes de retomar o lote.');
        }
        $review = hash('sha256', ($batch ? 'portfolio:' : '').serialize([$name, $url, $ref, $source, $oid, $expected, $track, $rewrite]));
        if ($action === 'push-preview') {
            $details = ! $delete ? $this->details($git, $head, $base) : [];

            return compact('review', 'source', 'target', 'expected', 'oid', 'head', 'base', 'rewrite', 'delete', 'track') + $details;
        }

        if (($input['confirmed'] ?? null) !== true || ($input['review'] ?? null) !== $review
            || ($input['expected'] ?? null) !== $expected) {
            throw new GitReadException('A prévia do envio mudou. Confira a revisão local e o destino remoto novamente.');
        }
        if (($delete || $rewrite) && ($input['confirmation'] ?? null) !== $name.'/'.$target) {
            throw new GitReadException('Digite o destino completo para autorizar a exclusão ou reescrita.');
        }
        if ($checkBatch !== null) {
            $checkBatch();
        }

        // A segunda conferência ocorre no receptor, mesmo que o destino mude depois do ls-remote.
        $this->transport->run($git, $project, $url, [
            'push', '--porcelain', '--no-follow-tags', '--force-with-lease='.$ref.':'.$expected, '--',
        ], [$oid.':'.$ref]);

        $message = $delete ? 'Referência removida do remoto.' : 'Envio concluído.';
        if ($same && $branch) {
            $local = 'refs/remotes/'.$name.'/'.$target;
            try {
                $previous = trim($git->read(['show-ref', '--verify', '--hash', $local], optional: true) ?? '');
                if ($delete) {
                    if ($previous !== '') {
                        $git->write(['update-ref', '--no-deref', '-d', $local, $previous]);
                    }
                } else {
                    $git->write(['update-ref', '--no-deref', $local, $oid, $previous]);
                    if ($track) {
                        $git->write(['branch', '--set-upstream-to='.$local, '--', $source]);
                    }
                }
            } catch (GitReadException) {
                $message .= ' Faça uma nova busca e confira o acompanhamento local. Não repita o envio.';
            }
        }

        return compact('message');
    }

    private function tip(GitReader $git, Project $project, string $url, string $ref): string
    {
        $raw = $this->transport->run($git, $project, $url, ['ls-remote', '--refs', '--'], [$ref]);
        foreach (explode("\n", rtrim($raw, "\r\n")) as $line) {
            if ($line === '') {
                continue;
            }
            [$oid, $remote] = explode("\t", $line, 2);
            if ($remote === $ref && preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $oid)) {
                return $oid;
            }
        }

        return '';
    }

    private function details(GitReader $git, string $head, string $base): array
    {
        $range = $base !== '' ? $base.'..'.$head : $head;
        $log = $git->read(['log', '--no-notes', '-z', '-100', '--format=%H%x00%s', $range, '--']);
        $fields = explode("\0", $log);
        $commits = [];
        for ($i = 0; isset($fields[$i + 1]); $i += 2) {
            $commits[] = ['hash' => $fields[$i], 'subject' => $fields[$i + 1]];
        }
        $count = (int) $git->read(['rev-list', '--count', $range, '--']);
        if ($base !== '') {
            $files = $this->history->files($git, ['diff', $base, $head]);
        } else {
            $paths = explode("\0", $git->read(['ls-tree', '--name-only', '-r', '-z', $head]));
            array_pop($paths);
            $files = ['truncated' => count($paths) > 3000,
                'files' => array_map(fn (string $path) => ['path' => $path, 'status' => 'A'], array_slice($paths, 0, 3000))];
        }

        return compact('commits', 'count') + $files;
    }
}
