<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use App\Project\Service\ProjectFileWriter;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;

/** Configura destinos sem expor credenciais. Toda conexão recebe uma URL validada e referências explícitas. */
final class GitRemotes
{
    public const QUERIES = ['list', 'probe', 'prune-preview', 'push-preview', 'verify'];

    public const ACTIONS = [...self::QUERIES, 'clone', 'save', 'remove', 'fetch', 'track', 'prune', 'push', 'expand'];

    private const NAME_PATTERN = '/\A[A-Za-z0-9_][A-Za-z0-9._-]*\z/';

    private const NAME = ['required', 'string', 'max:120', 'regex:'.self::NAME_PATTERN];

    public function __construct(
        private readonly GitTransport $transport,
        private readonly GitRepositories $repositories,
        private readonly ProjectDirectory $directories,
        private readonly GitPublication $publication,
    ) {}

    /** A cópia nova ocupa uma pasta vazia já autorizada. Não tenta remover restos de uma falha de transporte. */
    public function cloneInto(Project $project, string $root, array $input): array
    {
        $data = validator($input, [
            'url' => ['required', 'string', 'max:4096'],
            'confirmed' => ['required', 'accepted'],
            'depth' => ['sometimes', 'integer:strict', 'min:1', 'max:100000'],
            'partial' => ['sometimes', 'boolean:strict'],
        ])->validate();
        $this->repositories->validatePath($root);
        $path = $this->directories->projectFolder($project->path, $root);
        if ($this->directories->validate($path) !== $path || is_link($path)
            || ProjectFileWriter::protectedWebFile($path, 'index.php')
            || (new \FilesystemIterator($path))->valid()) {
            throw new GitReadException('Escolha uma pasta vazia e acessível do projeto, fora da área pública do MadHive.');
        }
        $url = $this->transport->normalize($project, $data['url']);
        $git = new GitReader($path, $path.DIRECTORY_SEPARATOR.'.git', false);
        $partial = $data['partial'] ?? false;
        $this->transport->run($git, $project, $url, ['clone', '--template=', '--origin', 'origin',
            ...(isset($data['depth']) ? ['--depth='.$data['depth'], '--no-single-branch'] : []),
            ...($partial ? ['--filter=blob:none', '--no-checkout'] : []), '--'], ['.']);
        $clone = $this->repositories->open($project->path, $root);
        if ($partial && $clone->read(['rev-parse', '--verify', 'HEAD'], true) !== null) {
            // A busca tardia permanece bloqueada. O checkout inicial só precisa dos blobs da ponta.
            try {
                $missing = $clone->read(['rev-list', '--objects', '--no-object-names', '--missing=print', '-1', 'HEAD', '--']);
                preg_match_all('/^\?([a-f0-9]{40}|[a-f0-9]{64})$/m', $missing, $ids);
                foreach (array_chunk(array_unique($ids[1]), 300) as $batch) {
                    $this->transport->run($clone, $project, $url, ['fetch', '--no-tags', '--no-recurse-submodules', '--no-write-fetch-head'], $batch);
                }
                $clone->write(['restore', '--source=HEAD', '--staged', '--worktree', '--', '.']);
            } catch (GitReadException) {
                throw new GitReadException('O clone parcial foi criado, mas a cópia da ponta falhou. Localize a pasta, complete os objetos e confira as alterações antes de restaurar os arquivos.');
            }
        }
        $this->remember($clone, 'origin', $url);

        return ['message' => 'Repositório clonado.'];
    }

    /** @throws GitReadException Se o remoto ou a referência não puder ser verificado. */
    public function execute(GitReader $git, Project $project, string $action, array $input): array
    {
        if ($action === 'list') {
            return ['remotes' => $this->destinations($git, $project)];
        }
        if ($action === 'verify') {
            $data = validator($input, ['hash' => ['required', 'string']])->validate();
            $hash = $git->commitId($data['hash']);
            $signed = $git->read(['verify-commit', '--', $hash], optional: true) !== null;

            return ['verified' => $signed, 'message' => $signed ? 'Assinatura do commit verificada.'
                : 'Assinatura não verificada. Confira a assinatura e as chaves disponíveis no servidor.'];
        }
        $name = validator($input, ['name' => self::NAME], ['name.*' => 'Informe um nome de remoto válido.'])->validate()['name'];
        if ($git->read(['check-ref-format', 'refs/remotes/'.$name.'/main'], optional: true) === null) {
            throw new GitReadException('Nome de remoto inválido.');
        }
        if ($action === 'save') {
            return $this->save($git, $project, $name, $input);
        }
        $this->requireRemote($git, $name);
        if ($action === 'remove') {
            $this->standardMapping($git, $name);
            if (($input['confirmation'] ?? null) !== $name) {
                throw new GitReadException('Digite o nome do remoto para confirmar a remoção.');
            }
            $git->write(['remote', 'remove', '--', $name]);

            return ['message' => 'Remoto desvinculado. O servidor de destino foi preservado.'];
        }
        if ($action === 'track') {
            return $this->track($git, $name, $input);
        }

        $push = in_array($action, ['push-preview', 'push'], true);
        $url = $this->address($git, $project, $name, $push);
        if ($action === 'expand') {
            $data = validator($input, [
                'kind' => 'required|in:deepen,full,objects',
                'depth' => 'required_if:kind,deepen|integer:strict|min:1|max:100000',
                'confirmed' => 'required|accepted',
            ])->validate();
            $objects = $data['kind'] === 'objects';
            if ($objects) {
                if (trim($git->read(['config', '--local', '--bool', '--get', 'remote.'.$name.'.promisor'], true) ?? '') !== 'true') {
                    throw new GitReadException('Escolha o remoto do clone parcial.');
                }
            } elseif (trim($git->read(['rev-parse', '--is-shallow-repository'])) !== 'true') {
                throw new GitReadException('Esta cópia já tem histórico completo.');
            }
            $selection = match ($data['kind']) {
                'objects' => ['--refetch', '--no-filter'],
                'full' => ['--unshallow'],
                'deepen' => ['--deepen='.$data['depth']],
            };
            $this->transport->run($git, $project, $url, ['fetch', ...$selection, '--atomic', '--no-write-fetch-head',
                '--no-tags', '--no-recurse-submodules'], ['+refs/heads/*:refs/remotes/'.$name.'/*']);
            $this->remember($git, $name, $url);
            if ($objects) {
                $missing = $git->read(['rev-list', '--objects', '--all', '--missing=print', '--no-object-names']);
                if (preg_match('/^\?/m', $missing)) {
                    throw new GitReadException('O remoto foi consultado, mas ainda faltam objetos referenciados localmente.');
                }
                foreach (['partialclonefilter', 'promisor'] as $field) {
                    if ($this->values($git, $name, $field)) {
                        $git->write(['config', '--local', '--unset-all', 'remote.'.$name.'.'.$field]);
                    }
                }
            }

            return ['message' => $objects ? 'Objetos disponíveis localmente.' : 'Histórico ampliado.'];
        }
        if ($push) {
            $same = ! $this->values($git, $name, 'pushurl') || $url === $this->address($git, $project, $name);

            return $this->publication->execute($git, $project, $action, $name, $url, $input, $same);
        }
        if ($action === 'fetch') {
            $refspecs = ['+refs/heads/*:refs/remotes/'.$name.'/*'];
            if (($input['tags'] ?? false) === true) {
                $refspecs[] = 'refs/tags/*:refs/tags/*';
            }
            $this->transport->run($git, $project, $url,
                ['fetch', '--atomic', '--no-tags', '--no-write-fetch-head', '--no-recurse-submodules', '--'], $refspecs);
            $this->remember($git, $name, $url);

            return ['message' => 'Busca concluída em '.$name.'.'];
        }

        $refs = $this->remoteRefs($git, $project, $url);
        if ($action === 'probe') {
            $branches = $tags = [];
            foreach ($refs as $ref => $hash) {
                if (str_starts_with($ref, 'refs/tags/')) {
                    $tags[] = ['name' => substr($ref, 10), 'hash' => $hash];
                } else {
                    $branches[] = ['name' => substr($ref, 11), 'hash' => $hash];
                }
            }

            return compact('branches', 'tags');
        }

        return $this->prune($git, $name, $refs, $action, $input);
    }

    private function names(GitReader $git): array
    {
        return array_values(array_filter(explode("\n", rtrim($git->read(['remote']), "\n")), 'strlen'));
    }

    private function requireRemote(GitReader $git, string $name): void
    {
        if (! in_array($name, $this->names($git), true)) {
            throw new GitReadException('O remoto não está disponível. Atualize o painel.');
        }
    }

    private function values(GitReader $git, string $name, string $field): array
    {
        $text = $git->read(['config', '--local', '--no-includes', '-z', '--get-all', 'remote.'.$name.'.'.$field], optional: true);

        return $text === null ? [] : explode("\0", rtrim($text, "\0"));
    }

    private function address(GitReader $git, Project $project, string $name, bool $push = false): string
    {
        $urls = $push ? $this->values($git, $name, 'pushurl') : [];
        $urls = $urls ?: $this->values($git, $name, 'url');
        if (count($urls) !== 1) {
            throw new GitReadException('Defina um único endereço por direção para usar o remoto.');
        }
        $url = $urls[0];
        if (! str_contains($url, ':') && ! str_starts_with($url, '/') && ! str_starts_with($url, '\\')) {
            $url = $git->directory.DIRECTORY_SEPARATOR.$url;
        }

        return $this->transport->normalize($project, $url);
    }

    private function display(Project $project, string $url): string
    {
        $prefix = rtrim(str_replace('\\', '/', $project->path), '/').'/';

        return str_starts_with($url, $prefix) ? substr($url, strlen($prefix)) : $url;
    }

    private function destinations(GitReader $git, Project $project): array
    {
        $result = [];
        foreach ($this->names($git) as $name) {
            $url = $pushUrl = $warning = $lastFetch = null;
            try {
                if (! preg_match(self::NAME_PATTERN, $name)) {
                    throw new GitReadException('Nome incompatível com a gestão de remotos.');
                }
                $source = $this->address($git, $project, $name);
                $url = $this->display($project, $source);
                $lastFetch = Cache::get($this->key($git, $name, $source));
                if ($this->values($git, $name, 'pushurl')) {
                    $pushUrl = $this->display($project, $this->address($git, $project, $name, true));
                }
            } catch (GitReadException|ValidationException) {
                $warning = 'Endereço oculto ou não autorizado. Confira o remoto e as permissões do servidor.';
            }
            $result[] = compact('name', 'url', 'pushUrl', 'lastFetch', 'warning');
        }

        return $result;
    }

    private function key(GitReader $git, string $name, string $url): string
    {
        return 'git-fetch:'.hash('sha256', serialize([$git->common ?? $git->metadata, $name, $url]));
    }

    private function remember(GitReader $git, string $name, string $url): void
    {
        Cache::put($this->key($git, $name, $url), now()->toIso8601String(), now()->addYear());
    }

    private function standardMapping(GitReader $git, string $name): void
    {
        $specs = $this->values($git, $name, 'fetch');
        if ($specs && $specs !== ['+refs/heads/*:refs/remotes/'.$name.'/*']) {
            throw new GitReadException('O remoto usa um mapeamento personalizado. Revise-o antes de renomear ou remover.');
        }
    }

    private function save(GitReader $git, Project $project, string $name, array $input): array
    {
        $data = validator($input, [
            'url' => ['required', 'string', 'max:4096'],
            'pushUrl' => ['sometimes', 'string', 'max:4096'],
            'previous' => ['sometimes', ...self::NAME],
            'confirmed' => ['required', 'accepted'],
        ])->validate();
        $source = $this->transport->normalize($project, $data['url']);
        $push = ($data['pushUrl'] ?? '') === '' ? null : $this->transport->normalize($project, $data['pushUrl']);
        $previous = $data['previous'] ?? null;
        if ($previous !== $name && in_array($name, $this->names($git), true)) {
            throw new GitReadException('Já existe um remoto com esse nome.');
        }
        if ($previous === null) {
            $git->write(['remote', 'add', '--', $name, $source]);
        } else {
            $this->requireRemote($git, $previous);
            $this->standardMapping($git, $previous);
            if ($name !== $previous) {
                $git->write(['remote', 'rename', '--', $previous, $name]);
            }
            $git->write(['config', '--local', '--replace-all', 'remote.'.$name.'.url', $source]);
        }
        $key = 'remote.'.$name.'.pushurl';
        if ($push !== null) {
            $git->write(['config', '--local', '--replace-all', $key, $push]);
        } elseif ($this->values($git, $name, 'pushurl')) {
            $git->write(['config', '--local', '--unset-all', $key]);
        }

        return ['message' => 'Remoto '.$name.' salvo.'];
    }

    private function track(GitReader $git, string $name, array $input): array
    {
        $data = validator($input, [
            'target' => ['required', 'string', 'max:240'], 'branch' => ['required', 'string', 'max:240'],
            'create' => ['sometimes', 'boolean:strict'],
        ])->validate();
        $branch = $data['branch'];
        $ref = 'refs/remotes/'.$name.'/'.$data['target'];
        if (str_starts_with($branch, '-') || $branch === 'HEAD'
            || $git->read(['check-ref-format', 'refs/heads/'.$branch], optional: true) === null
            || $git->read(['check-ref-format', $ref], optional: true) === null
            || $git->read(['show-ref', '--verify', '--quiet', $ref], optional: true) === null
            || $git->read(['symbolic-ref', '-q', $ref], optional: true) !== null) {
            throw new GitReadException('Escolha uma branch remota já buscada e um nome local válido.');
        }
        if ($data['create'] ?? false) {
            $git->write(['branch', '--track', '--', $branch, $ref]);
        } else {
            $git->write(['branch', '--set-upstream-to='.$ref, '--', $branch]);
        }

        return ['message' => 'Acompanhamento configurado em '.$branch.'.'];
    }

    private function remoteRefs(GitReader $git, Project $project, string $url): array
    {
        $raw = $this->transport->run($git, $project, $url, ['ls-remote', '--refs', '--heads', '--tags', '--']);
        $refs = [];
        foreach (explode("\n", trim($raw)) as $line) {
            if (preg_match('/^([a-f0-9]{40}|[a-f0-9]{64})\t(refs\/(?:heads|tags)\/.+)$/D', $line, $match)) {
                $refs[$match[2]] = $match[1];
            }
        }

        return $refs;
    }

    /** Remove somente cópias de acompanhamento que ainda apontam para os objetos revisados. */
    private function prune(GitReader $git, string $name, array $refs, string $action, array $input): array
    {
        $prefix = 'refs/remotes/'.$name.'/';
        $raw = $git->read(['for-each-ref', '--format=%(refname)%00%(objectname)%00%(symref)', $prefix]);
        $obsolete = [];
        foreach (explode("\n", rtrim($raw, "\n")) as $line) {
            if ($line === '') {
                continue;
            }
            [$ref, $oid, $symbolic] = explode("\0", $line);
            if ($symbolic === '' && str_starts_with($ref, $prefix) && ! isset($refs['refs/heads/'.substr($ref, strlen($prefix))])) {
                $obsolete[$ref] = $oid;
            }
        }
        $review = hash('sha256', serialize([$name, $obsolete]));
        if ($action === 'prune-preview') {
            return ['obsolete' => array_map(fn ($ref) => substr($ref, 13), array_keys($obsolete)), 'review' => $review];
        }
        if (! $obsolete || ($input['review'] ?? null) !== $review || ($input['confirmed'] ?? null) !== true) {
            throw new GitReadException('Confira a lista atual de referências obsoletas antes de limpar.');
        }
        $commands = '';
        foreach ($obsolete as $ref => $oid) {
            $commands .= 'delete '.$ref.' '.$oid."\n";
        }
        $git->write(['update-ref', '--no-deref', '--stdin'], $commands);

        return ['message' => 'Referências de acompanhamento obsoletas removidas.'];
    }
}
