<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Illuminate\Support\Facades\Cache;

/** Conduz uma busca manual de regressão. Nenhum script do projeto é executado para classificar uma revisão. */
final class GitBisect
{
    public function __construct(private readonly GitIntegration $integration) {}

    public function info(GitReader $git, array $state): ?array
    {
        if ($state['operation'] !== 'Bisect') {
            return null;
        }
        $saved = Cache::get($this->key($git));
        if (! $saved || $saved['stamp'] !== $this->stamp($git)) {
            return ['external' => true];
        }
        $bad = trim($git->read(['rev-parse', '--verify', 'refs/bisect/bad']));
        $good = array_filter(explode("\n", trim($git->read(['for-each-ref', '--format=%(objectname)', 'refs/bisect/good-*']))));
        $skipped = array_filter(explode("\n", trim($git->read(['for-each-ref', '--format=%(objectname)', 'refs/bisect/skip-*']))));
        $candidates = explode("\n", trim($git->read(['rev-list', $bad, '--not', ...$good, '--'])));
        $branch = $saved['branch'];
        $count = count($candidates);
        $remaining = count(array_diff($candidates, $skipped, [$bad]));

        return compact('bad', 'branch', 'count', 'remaining') + ['skipped' => count($skipped)];
    }

    public function plan(GitReader $git, array $state, array $input): array
    {
        $step = $input['bisect'];
        if ($step === 'start') {
            if ($state['operation'] !== null || $state['branch'] === null) {
                throw new GitReadException('Entre em uma branch livre antes de iniciar a busca.');
            }
            $good = $git->commitId($input['hash'] ?? '');
            $bad = $state['head'];
            if ($bad === $good || $git->read(['merge-base', '--is-ancestor', $good, $bad], optional: true) === null) {
                throw new GitReadException('Selecione como boa uma revisão anterior a HEAD, na mesma história.');
            }
            $saved = ['branch' => $state['branch'], 'good' => $good, 'bad' => $bad];
        } else {
            $info = $this->info($git, $state);
            if (! $info || ($info['external'] ?? false)) {
                throw new GitReadException('Busca indisponível ou alterada externamente. Confira o Git de origem.');
            }
            if ($step !== 'reset' && $info['remaining'] === 0) {
                throw new GitReadException('Não há mais revisões para testar. Encerre a busca.');
            }
            $saved = Cache::get($this->key($git));
            if (trim($git->read(['rev-parse', '--verify', 'refs/heads/'.$saved['branch']])) !== $saved['bad']) {
                throw new GitReadException('A branch inicial mudou. Confira a busca no Git de origem.');
            }
        }
        // Cada checkout pode atravessar revisões intermediárias que não aparecem no diff líquido.
        $paths = $git->read(['log', '--format=', '--diff-merges=first-parent', '--no-renames', '--name-only',
            '--no-ext-diff', '--no-textconv', '-z', $saved['good'].'..'.$saved['bad'], '--']);
        $this->integration->guard($git, $paths);

        return compact('step', 'saved');
    }

    public function apply(GitReader $git, array $plan): string
    {
        ['step' => $step, 'saved' => $saved] = $plan;
        $arguments = $step === 'start' ? [$saved['bad'], $saved['good'], '--'] : [];
        $message = $step === 'reset' ? 'Busca encerrada. Branch inicial restaurada.' : 'Busca atualizada. Confira a revisão indicada.';
        try {
            $git->write(['bisect', $step, ...$arguments]);
        } catch (GitReadException $error) {
            // Se todos os candidatos restantes foram pulados, o próprio Git encerra a classificação com erro.
            if ($step !== 'skip' || ! is_file($git->metadata.'/BISECT_START')) {
                throw $error;
            }
            $message = 'Confira os candidatos restantes. As revisões puladas podem impedir um resultado único.';
        } finally {
            if (is_file($git->metadata.'/BISECT_START')) {
                $saved['stamp'] = $this->stamp($git);
                Cache::forever($this->key($git), $saved);
            } else {
                Cache::forget($this->key($git));
            }
        }

        return $message;
    }

    private function key(GitReader $git): string
    {
        return 'git-bisect:'.hash('sha256', $git->metadata);
    }

    private function stamp(GitReader $git): string
    {
        $records = [$git->read(['rev-parse', 'HEAD']), $git->read(['for-each-ref', 'refs/bisect'])];
        foreach (scandir($git->metadata) as $name) {
            if (str_starts_with($name, 'BISECT_')) {
                $file = $git->metadata.DIRECTORY_SEPARATOR.$name;
                if (! is_file($file) || is_link($file) || realpath($file) !== $file) {
                    throw new GitReadException('Metadados da busca indisponíveis.');
                }
                $records[$name] = hash_file('sha256', $file);
            }
        }

        return hash('sha256', serialize($records));
    }
}
