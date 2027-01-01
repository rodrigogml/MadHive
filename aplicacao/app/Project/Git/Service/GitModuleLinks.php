<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFileWriter;
use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/**
 * Relaciona os gitlinks do commit e do índice com as pastas filhas. A declaração versionada informa
 * o destino esperado. Consultar o painel não executa comandos de atualização nem conecta ao remoto.
 */
final class GitModuleLinks
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly GitTransport $transport,
        private readonly GitRemotes $remotes,
        private readonly GitLocalRefs $refs,
        private readonly ProjectDirectory $directories,
    ) {}

    /** @throws GitReadException Quando não é possível obter a lista completa de dependências da revisão. */
    public function entries(GitReader $git, Project $project, string $root, ?string $head, array $remotes, ?string $publishUrl = null): array
    {
        $recorded = $indexed = [];
        if ($head) {
            $raw = $git->read(['ls-tree', '-r', '-z', '--full-tree', $head, '--']);
            foreach (explode("\0", $raw) as $entry) {
                if (preg_match('/^160000 commit ([a-f0-9]+)\t(.+)$/sD', $entry, $match)) {
                    $recorded[$match[2]] = $match[1];
                }
            }
        }
        if (! $git->bare) {
            foreach (explode("\0", $git->read(['ls-files', '--stage', '-z', '--'])) as $entry) {
                if (preg_match('/^160000 ([a-f0-9]+) 0\t(.+)$/sD', $entry, $match)) {
                    $indexed[$match[2]] = $match[1];
                }
            }
        }
        $paths = array_keys($recorded + $indexed);
        if (! $paths) {
            return [];
        }
        if (count($paths) > 100) {
            throw new GitReadException('Há mais de 100 submódulos nesta raiz. Revise-os separadamente antes de publicar.');
        }
        $addresses = $head ? $this->addresses($git, $head) : [];
        // Quem clonar do destino de publicação resolverá as URLs relativas a partir dele.
        $origin = $publishUrl === null ? (array_column($remotes, null, 'name')['origin'] ?? null)
            : ['url' => $publishUrl, 'warning' => null];
        $modules = [];
        foreach ($paths as $key) {
            $path = (string) $key;
            $folder = ($root === '' ? '' : $root.'/').$path;
            $url = $warning = null;
            try {
                $this->repositories->validatePath($folder);
                $url = $this->address($project, $git, $origin, $addresses[$key] ?? '');
            } catch (GitReadException|ValidationException) {
                $warning = 'Endereço ausente, oculto ou não autorizado. Confira .gitmodules na revisão do pai.';
            }
            $modules[] = compact('path', 'folder', 'url', 'warning') + [
                'recorded' => $recorded[$key] ?? null, 'indexed' => $indexed[$key] ?? null,
            ];
        }

        return $modules;
    }

    private function addresses(GitReader $git, string $head): array
    {
        $raw = $git->read(['config', '--no-includes', '--blob='.$head.':.gitmodules', '-z', '--list'], optional: true);
        $items = $result = [];
        foreach (explode("\0", $raw ?? '') as $line) {
            if (preg_match('/^submodule\.(.+)\.(path|url)\n(.+)$/D', $line, $match)) {
                $items[$match[1]][$match[2]][] = $match[3];
            }
        }
        foreach ($items as $item) {
            if (count($item['path'] ?? []) === 1) {
                $path = $item['path'][0];
                $result[$path] = ! isset($result[$path]) && count($item['url'] ?? []) === 1 ? $item['url'][0] : '';
            }
        }

        return $result;
    }

    /** Resolve URLs relativas à origem do pai. O transporte confere o destino final e oculta caminhos externos. */
    private function address(Project $project, GitReader $git, ?array $origin, string $url): string
    {
        if (str_starts_with($url, './') || str_starts_with($url, '../')) {
            if ($origin && ($origin['warning'] || ! $origin['url'])) {
                throw new GitReadException('Origem indisponível.');
            }
            $base = $origin ? $this->transport->normalize($project, $origin['url']) : str_replace('\\', '/', $git->directory);
            if (! preg_match('~\A((?:https?|ssh)://[^/]+/|[^/]+@[^:]+:|[a-zA-Z]:/|/)(.*)\z~', $base, $parts)) {
                throw new GitReadException('Origem relativa indisponível.');
            }
            $segments = explode('/', $parts[2]);
            foreach (explode('/', $url) as $part) {
                if ($part === '..') {
                    if (! $segments) {
                        throw new GitReadException('Origem relativa indisponível.');
                    }
                    array_pop($segments);
                } elseif ($part !== '.') {
                    $segments[] = $part;
                }
            }
            $url = $parts[1].implode('/', $segments);
        }
        $url = $this->transport->normalize($project, $url);
        $base = rtrim(str_replace('\\', '/', $project->path), '/');

        return str_starts_with($url, $base.'/') ? substr($url, strlen($base) + 1) : $url;
    }

    /**
     * A versão gravada precisa estar publicada em uma branch anunciada pelo remoto do filho.
     * Não usa como prova a cópia local de uma referência remota nem o resultado antigo do lote.
     */
    public function checkPublished(Project $project, array $modules): void
    {
        foreach ($modules as $item) {
            if (! $item['recorded']) {
                continue;
            }
            try {
                if ($item['warning'] || ! $item['url']) {
                    throw new GitReadException('Destino inválido.');
                }
                $child = $this->repositories->open($project->path, $item['folder']);
                $oid = $child->commitId($item['recorded']);
                $registered = $this->remotes->execute($child, $project, 'list', [])['remotes'];
                if (! array_filter($registered, fn ($remote) => ! $remote['warning'] && $remote['url'] === $item['url'])) {
                    throw new GitReadException('Endereço divergente.');
                }
                $known = $child->read(['for-each-ref', '--contains='.$oid, '--format=%(objectname)', 'refs/heads', 'refs/remotes']);
                $tips = array_fill_keys(explode("\n", trim($known)), true);
                $tips[$oid] = true;
                $raw = $this->transport->run($child, $project, $item['url'], ['ls-remote', '--refs', '--heads', '--']);
                foreach (explode("\n", $raw) as $line) {
                    if (preg_match('~^([a-f0-9]{40}|[a-f0-9]{64})\trefs/heads/\S+$~D', $line, $tip) && isset($tips[$tip[1]])) {
                        continue 2;
                    }
                }
            } catch (GitReadException|ValidationException|UnexpectedValueException) {
                // O erro informa a dependência, sem devolver mensagens do transporte nem URLs arbitrárias.
            }
            throw new GitReadException('A publicação de '.substr($item['recorded'], 0, 8).' em '.$item['folder'].' não foi comprovada. Confira o endereço, busque e publique o filho primeiro.');
        }
    }

    /** Opera sempre sobre o gitlink do pai selecionado. Preparar não inclui conteúdo dos arquivos do filho. */
    public function change(GitReader $git, Project $project, string $root, string $head, string $action, array $input): array
    {
        $data = validator($input, [
            'path' => ['required', 'string', 'max:4096'],
            'hash' => ['required', 'string', 'max:64'],
            'url' => ['sometimes', 'string', 'max:4096'],
        ])->validate();
        $this->repositories->validatePath($data['path']);
        $remotes = $this->remotes->execute($git, $project, 'list', [])['remotes'];
        $items = $this->entries($git, $project, $root, $head, $remotes);
        $module = array_column($items, null, 'path')[$data['path']] ?? null;
        if (! $module || ($input['confirmed'] ?? null) !== true || ! $module['indexed']) {
            throw new GitReadException('Selecione e confirme um submódulo presente no índice do pai.');
        }
        $folder = $module['folder'];
        if ($action === 'module-stage') {
            $child = $this->repositories->open($project->path, $folder);
            $hash = trim($child->read(['rev-parse', '--verify', 'HEAD']));
            if ($child->bare || $hash !== $data['hash'] || $child->read(['ls-files', '-u', '-z']) !== '') {
                throw new GitReadException('A revisão do filho mudou ou contém conflitos. Confira novamente.');
            }
            $git->write(['update-index', '--cacheinfo', '160000,'.$hash.','.$module['path']]);

            return ['message' => 'Revisão do filho preparada no índice do pai.'];
        }
        if (! $module['url'] || $module['url'] !== ($data['url'] ?? null) || $module['recorded'] !== $data['hash']) {
            throw new GitReadException('Confira o endereço e a revisão gravada no pai antes da inicialização.');
        }
        $path = $this->directories->projectFolder($project->path, $folder);
        if (! file_exists($path)) {
            $parent = dirname($path);
            if ($this->directories->validate($parent) !== $parent || is_link($path)
                || ProjectFileWriter::protectedWebFile($path, 'index.php') || ! @mkdir($path, 0755)) {
                throw new GitReadException('Crie uma pasta vazia no caminho do submódulo.');
            }
        }
        $this->remotes->cloneInto($project, $folder, ['url' => $module['url'], 'confirmed' => true]);
        $child = $this->repositories->open($project->path, $folder);
        try {
            $this->refs->execute($child, 'checkout', ['hash' => $module['recorded']]);
        } catch (GitReadException) {
            throw new GitReadException('O filho foi clonado. A revisão gravada não pôde ser aberta. Confira a cópia antes de prosseguir.');
        }

        return ['message' => 'Submódulo inicializado na revisão gravada, em HEAD destacado.'];
    }
}
