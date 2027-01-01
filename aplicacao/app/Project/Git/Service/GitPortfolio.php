<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;

/**
 * Um pedido por raiz mantém o painel navegável e cada gravação sujeita ao bloqueio e à versão
 * próprios. O envio em lote só admite a branch ativa, sem exclusão ou reescrita.
 */
final class GitPortfolio
{
    public const QUERIES = ['portfolio-item', 'portfolio-settings'];

    public const ACTIONS = [...self::QUERIES, 'portfolio-save', 'module-stage'];

    public const REMOTE_QUERIES = ['portfolio-preview'];

    public const REMOTE = [...self::REMOTE_QUERIES, 'portfolio-publish', 'module-init'];

    public function __construct(
        private readonly GitStatus $status,
        private readonly GitModuleLinks $links,
        private readonly GitRemotes $remotes,
        private readonly GitTransport $transport,
        private readonly GitPublication $publication,
        private readonly GitPortfolioPreferences $preferences,
    ) {}

    /** @throws GitReadException Quando o alvo perdeu a validade ou falta publicar uma dependência. */
    public function execute(GitReader $git, string $action, array $input, Project $project, ?array $current = null): array
    {
        if ($action === 'portfolio-settings' || $action === 'portfolio-save') {
            return $this->preferences->settings($project, $action === 'portfolio-save' ? $input : null);
        }
        $state = $current ?? $this->status->snapshot($git, false);
        $root = $input['root'];
        if ($action === 'portfolio-item') {
            return $this->summary($git, $project, $root, $state);
        }
        if ($git->bare || $state['operation'] || ! $state['head']) {
            throw new GitReadException('Escolha uma cópia com commits e sem operação em andamento.');
        }
        if (in_array($action, ['module-stage', 'remote-module-init'], true)) {
            return $this->links->change($git, $project, $root, $state['head'], $action, $input);
        }

        return $this->publish($git, $project, $root, $state, $action, $input);
    }

    private function summary(GitReader $git, Project $project, string $root, array $state): array
    {
        $row = array_intersect_key($state, array_flip([
            'branch', 'head', 'version', 'bare', 'ahead', 'behind', 'operation', 'truncated',
        ]));
        $row['changed'] = count($state['changes']);
        $row['conflicts'] = count(array_filter($state['changes'], static fn ($item) => $item['conflict']));
        $row['staged'] = count(array_filter($state['changes'], static fn ($item) => ! in_array($item['x'], ['?', '.'], true) && ! $item['conflict']));
        $row['files'] = array_column(array_slice($state['changes'], 0, 50), 'path');
        $row['identity'] = [];
        $config = $git->read(['config', '--local', '--no-includes', '-z', '--get-regexp', '^user\.(name|email)$'], optional: true);
        foreach (explode("\0", $config ?? '') as $item) {
            if (preg_match('/^user\.(name|email)\n([^\p{Cc}]+)$/uD', $item, $match)) {
                $row['identity'][$match[1]] = $match[2];
            }
        }
        $row['remotes'] = $state['remote'] ? $this->remotes->execute($git, $project, 'list', [])['remotes'] : [];
        try {
            $row['modules'] = $this->links->entries($git, $project, $root, $state['head'], $row['remotes']);
        } catch (GitReadException $failure) {
            $row['modules'] = [];
            $row['warning'] = $failure->getMessage();
        }

        return $row;
    }

    private function publish(GitReader $git, Project $project, string $root, array $state, string $action, array $input): array
    {
        $data = validator($input, [
            'name' => ['required', 'string', 'max:120', 'regex:/\A[A-Za-z0-9_][A-Za-z0-9._-]*\z/'],
            'branch' => ['required', 'string', 'max:240'],
            'head' => ['required', 'string', 'max:64'],
        ])->validate();
        if ($state['head'] !== $data['head'] || $state['branch'] !== $data['branch']) {
            throw new GitReadException('A branch ou a ponta local mudou. Revise o lote.');
        }
        $remotes = $this->remotes->execute($git, $project, 'list', [])['remotes'];
        $remote = array_column($remotes, null, 'name')[$data['name']] ?? null;
        if (! $remote || $remote['warning'] || ! $remote['url']) {
            throw new GitReadException('Escolha um remoto com endereço autorizado.');
        }
        $url = $this->transport->normalize($project, $remote['pushUrl'] ?? $remote['url']);
        $same = ! $remote['pushUrl'] || $remote['url'] === $remote['pushUrl'];
        $modules = $this->links->entries($git, $project, $root, $state['head'], $remotes, $url);
        $send = $action === 'remote-portfolio-publish';
        $params = ['kind' => 'branch', 'source' => $state['branch'], 'target' => $state['branch'], 'head' => $state['head']];
        if ($send) {
            if (($input['confirmed'] ?? null) !== true || ! is_string($input['review'] ?? null)) {
                throw new GitReadException('Revise e confirme os repositórios selecionados.');
            }
            $params += ['review' => $input['review'], 'expected' => $input['expected'] ?? null, 'confirmed' => true];
        }
        $preview = $this->publication->execute(
            $git, $project, $send ? 'push' : 'push-preview', $data['name'], $url, $params, $same,
            fn () => $this->links->checkPublished($project, $modules),
        );

        return $preview + ['dependencies' => array_values(array_filter($modules, static fn ($item) => $item['recorded'] !== null))];
    }
}
