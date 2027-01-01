<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;

/** Gitflow local. A conclusão preserva a branch de trabalho e atualiza os destinos e a tag em uma transação. */
final class GitFlow
{
    public function __construct(
        private readonly GitRewrite $rewrite,
        private readonly GitLocalRefs $refs,
    ) {}

    /** @throws GitReadException Quando outra cópia usa um destino ou o fluxo não corresponde à branch ativa. */
    public function plan(GitReader $git, array $state, array $input): array
    {
        $feature = $input['flow'] === 'feature';
        $main = $input['main'];
        $develop = $input['develop'];
        $name = $input['flow'].'/'.$input['name'];
        $start = $input['kind'] === 'flow-start';
        $base = $input['flow'] === 'hotfix' ? $main : $develop;
        $targets = $start ? [$base] : ($feature ? [$develop] : [$main, $develop]);
        $tag = ! $start && ! $feature ? $input['name'] : null;
        if ($main === $develop || in_array($name, [$main, $develop], true)
            || (! $start && $state['branch'] !== $name)) {
            throw new GitReadException('Confira os nomes das branches e conclua o fluxo na própria branch de trabalho.');
        }
        $this->validate($git, 'heads', $name);
        if ($tag !== null) {
            $this->validate($git, 'tags', $tag);
        }
        $pending = [];
        $rows = $git->read(['for-each-ref', '--format=%(refname)%00%(objectname)%00%(symref)%00%(if)%(worktreepath)%(then)active%(end)', 'refs/heads', 'refs/tags']);
        foreach (explode("\n", rtrim($rows, "\n")) as $row) {
            if ($row === '') {
                continue;
            }
            [$ref, $hash, $symbolic, $worktree] = explode("\0", $row, 4);
            if (($start && $ref === 'refs/heads/'.$name) || ($tag !== null && $ref === 'refs/tags/'.$tag)) {
                throw new GitReadException('A referência que seria criada já existe. Escolha outro nome.');
            }
            if (str_starts_with($ref, 'refs/heads/') && in_array(substr($ref, 11), $targets, true)) {
                if ($symbolic || (! $start && $worktree !== '')) {
                    throw new GitReadException('A branch de destino é simbólica ou está em uso em outra cópia de trabalho.');
                }
                $pending[substr($ref, 11)] = $hash;
            }
        }
        if (count($pending) !== count($targets)) {
            throw new GitReadException('Crie as branches locais de origem e destino antes de usar este fluxo.');
        }
        if (! $start && $git->read(['merge-base', '--is-ancestor', $state['head'], $pending[$targets[0]]], optional: true) !== null) {
            throw new GitReadException('A branch de destino já contém esta revisão.');
        }

        return compact('name', 'targets', 'pending', 'start', 'tag');
    }

    private function validate(GitReader $git, string $type, string $name): void
    {
        if (str_starts_with($name, '-') || $git->read(['check-ref-format', 'refs/'.$type.'/'.$name], optional: true) === null) {
            throw new GitReadException('Nome de branch ou tag inválido.');
        }
    }

    public function apply(GitReader $git, array $plan, string $head): string
    {
        $name = $plan['name'];
        if ($plan['start']) {
            $hash = $plan['pending'][$plan['targets'][0]];

            return $this->refs->execute($git, 'branch-checkout', compact('hash', 'name'))['message'];
        }
        $env = $this->rewrite->identity($git);
        $commands = ['start', 'verify refs/heads/'.$name.' '.$head];
        $source = $head;
        foreach ($plan['targets'] as $index => $target) {
            $old = $plan['pending'][$target];
            $tree = $this->rewrite->merge($git, $old, $source);
            $source = trim($git->write(['commit-tree', $tree, '-p', $old, '-p', $source, '-F', '-'],
                'Integra '.$name.' em '.$target."\n", $env));
            $commands[] = 'update refs/heads/'.$target.' '.$source.' '.$old;
            if ($index === 0 && $plan['tag'] !== null) {
                $commands[] = 'create refs/tags/'.$plan['tag'].' '.$source;
            }
        }
        $git->write(['update-ref', '--no-deref', '-m', 'Gitflow · '.$name, '--stdin'],
            implode("\n", [...$commands, 'prepare', 'commit'])."\n");

        return 'Fluxo concluído localmente. A branch de trabalho foi mantida e continua ativa.';
    }
}
