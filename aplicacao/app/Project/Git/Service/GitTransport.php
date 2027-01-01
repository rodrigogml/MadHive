<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Entity\Project;
use App\Project\Git\Exception\GitReadException;
use App\Project\Service\ProjectDirectory;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Resolve destinos dentro do projeto ou em hosts liberados pelo servidor. O nome de um remoto,
 * comandos de terceiros e credenciais que vieram do repositório não são usados para conectar.
 */
final class GitTransport
{
    public function __construct(
        private readonly GitRepositories $repositories,
        private readonly ProjectDirectory $directories,
    ) {}

    /**
     * Caminhos relativos começam na pasta cadastrada do projeto. Mantém a distinção do SSH
     * entre a sintaxe SCP (relativa à home remota) e a URL com caminho absoluto.
     *
     * @throws GitReadException Para destino inválido, externo ao projeto ou não autorizado.
     */
    public function normalize(Project $project, string $url): string
    {
        return $this->destination($project, $url)['url'];
    }

    /** Retorna apenas a autorização da conta para o host HTTPS já validado. Nunca encaminhar a outra origem. */
    public function httpsAuthorization(Project $project, string $url): ?string
    {
        $destination = $this->destination($project, $url);
        if ($destination['protocol'] !== 'https') {
            throw new GitReadException('Selecione um remoto HTTPS autorizado para o Git LFS.');
        }
        $header = $this->credentials('https', $destination['host'])['GIT_CONFIG_VALUE_0'] ?? null;

        return $header ? substr($header, strlen('Authorization: ')) : null;
    }

    /**
     * O serviço de cada operação fornece os argumentos de sua lista fechada. A URL é separada
     * das opções e os parâmetros posteriores são refspecs explícitos ou o destino do clone.
     *
     * @throws GitReadException Em falhas de validação, autenticação ou transferência.
     */
    public function run(GitReader $git, Project $project, string $url, array $before, array $after = []): string
    {
        $destination = $this->destination($project, $url);
        $protocol = $destination['protocol'];
        $env = [];
        if ($protocol === 'file') {
            $remote = $this->repositories->open($project->path, $destination['relative']);
            $remote->guardTransport();
            if (($remote->common ?? $remote->metadata) === ($git->common ?? $git->metadata)) {
                throw new GitReadException('Escolha outro repositório como remoto.');
            }
            // O Git abre um segundo processo para o repositório local e descarta as opções
            // de configuração da origem. Repete os limites com argumentos fixos no receptor.
            $options = 'git -c core.hooksPath=/dev/null -c core.fsmonitor=false -c maintenance.auto=false -c transfer.fsckObjects=true ';
            if (! $remote->bare) {
                $options .= '-c receive.denyCurrentBranch=refuse -c receive.denyDeleteCurrent=refuse ';
            }
            $pack = ($before[0] ?? '') === 'push'
                ? '--receive-pack='.$options.'receive-pack'
                : '--upload-pack='.$options.'upload-pack';
            array_splice($before, 1, 0, [$pack]);
        } else {
            $env = $this->credentials($protocol, $destination['host']);
        }
        if (end($before) !== '--') {
            $before[] = '--';
        }
        if (($before[0] ?? '') === 'clone') {
            if ($after !== ['.']) {
                throw new GitReadException('Clone somente na pasta selecionada.');
            }
            array_splice($before, 1, 0, ['--no-local', '--no-recurse-submodules']);
        }

        return $git->transfer([...$before, $destination['url'], ...$after], $protocol, $env);
    }

    private function destination(Project $project, string $url): array
    {
        $invalid = 'Informe um endereço HTTPS sem credenciais, um destino SSH ou uma pasta dentro do projeto.';
        if ($url === '' || strlen($url) > 4096 || trim($url) !== $url || preg_match('/\p{Cc}/u', $url) !== 0) {
            throw new GitReadException($invalid);
        }
        $scp = preg_match('~\A([a-z0-9_][a-z0-9_.-]*)@([a-z0-9.-]+):(.+)\z~i', $url, $parts);
        if ($scp) {
            [, $user, $host, $path] = $parts;
            $protocol = 'ssh';
            $port = '';
        } elseif (preg_match('~\A(https|ssh)://(?:([a-z0-9_][a-z0-9_.-]*)@)?([a-z0-9.-]+)(?::([0-9]{1,5}))?(/.+)\z~i', $url, $parts)) {
            [, $protocol, $user, $host, $port, $path] = $parts;
            $protocol = strtolower($protocol);
            if (($protocol === 'https' && $user !== '') || ($port !== '' && ((int) $port > 65535 || $port[0] === '0'))) {
                throw new GitReadException($invalid);
            }
            if ($protocol === 'ssh' && $user === '') {
                $user = 'git';
            }
        } else {
            return $this->local($project, $url);
        }

        $host = strtolower($host);
        if (! filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME) || str_ends_with($host, '.')) {
            throw new GitReadException($invalid);
        }
        if ($port === ($protocol === 'ssh' ? '22' : '443')) {
            $port = '';
        }
        $endpoint = $host.($port === '' ? '' : ':'.$port);
        if (! in_array($endpoint, array_map('strtolower', config('madhive.git.hosts', [])), true)) {
            throw new GitReadException('Servidor Git ou porta fora da lista autorizada em MH_GIT_HOSTS.');
        }

        $path = rtrim($path, '/');
        $segments = explode('/', str_starts_with($path, '/') ? substr($path, 1) : $path);
        foreach ($segments as $part) {
            $decoded = $scp ? $part : rawurldecode($part);
            if (! preg_match('/\A[\pL\pN_.@+~ -]+\z/u', $decoded) || trim($decoded) !== $decoded
                || in_array(strtolower($decoded), ['.', '..', '.git'], true)
                || str_starts_with($decoded, '-') || str_contains($part, ' ')) {
                throw new GitReadException($invalid);
            }
        }
        $address = ($user === '' ? '' : $user.'@').$endpoint;
        $target = $scp ? $address.':'.$path : $protocol.'://'.$address.$path;

        return ['protocol' => $protocol, 'host' => str_replace(':', '_', $endpoint), 'url' => $target];
    }

    private function local(Project $project, string $url): array
    {
        $invalid = 'O remoto local deve ser uma pasta acessível dentro deste projeto, sem links ou redirecionamentos.';
        $target = str_replace('\\', '/', $url);
        $base = rtrim(str_replace('\\', '/', $project->path), '/');
        if ($target === '/' || str_starts_with($target, '//') || (str_contains($target, ':') && ! preg_match('~\A[A-Za-z]:/[^:]*\z~', $target))) {
            throw new GitReadException($invalid);
        }
        $target = rtrim($target, '/');
        if (preg_match('~\A(/|[A-Za-z]:)~', $target)) {
            if ($target !== $base && ! str_starts_with($target, $base.'/')) {
                throw new GitReadException($invalid);
            }
            $target = substr($target, strlen($base) + 1);
        }
        try {
            $this->repositories->validatePath($target);
            $canonical = $this->directories->projectFolder($project->path, $target);
            if ($this->directories->validate($canonical) !== $canonical) {
                throw new GitReadException($invalid);
            }
        } catch (ValidationException) {
            throw new GitReadException($invalid);
        }

        return ['protocol' => 'file', 'relative' => $target, 'url' => str_replace('\\', '/', $canonical)];
    }

    /** As credenciais vêm apenas do perfil administrativo da conta autenticada para o host e porta exatos. */
    private function credentials(string $protocol, string $host): array
    {
        $invalid = 'Perfil Git indisponível. Confira a configuração da conta para este servidor.';
        $base = config('madhive.git.profiles');
        $id = auth()->id();
        if (! ctype_digit((string) $id)) {
            throw new GitReadException($invalid);
        }
        if (! $base && $protocol === 'https') {
            return [];
        }
        $base = rtrim(str_replace(['/', '\\'], DIRECTORY_SEPARATOR, (string) $base), DIRECTORY_SEPARATOR);
        if (! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/(?!/))~', $base) || realpath($base) !== $base) {
            throw new GitReadException($invalid);
        }
        $dir = $base.DIRECTORY_SEPARATOR.$id.DIRECTORY_SEPARATOR.$host;
        if (! is_dir($dir) && $protocol === 'https') {
            return [];
        }
        try {
            if ($this->directories->validate($dir) !== $dir) {
                throw new GitReadException($invalid);
            }
        } catch (ValidationException) {
            throw new GitReadException($invalid);
        }
        foreach ([public_path(), ...Project::query()->pluck('path')] as $root) {
            $prefix = rtrim($root, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR;
            if (str_starts_with(mb_strtolower($dir.DIRECTORY_SEPARATOR), mb_strtolower($prefix))) {
                throw new GitReadException('Mantenha os perfis Git fora das pastas dos projetos e da raiz pública.');
            }
        }

        if ($protocol === 'https') {
            $file = $dir.DIRECTORY_SEPARATOR.'https.json';
            if (! file_exists($file) && ! is_link($file)) {
                return [];
            }
            $this->requireFile($file);
            $data = json_decode((string) @file_get_contents($file, length: 16384), true);
            $username = $data['username'] ?? null;
            $token = $data['token'] ?? null;
            if (! is_string($username) || ! is_string($token) || $username === '' || $token === ''
                || str_contains($username, ':') || preg_match('/\p{Cc}/u', $username.$token) !== 0) {
                throw new GitReadException($invalid);
            }

            return [
                'GIT_CONFIG_COUNT' => '1', 'GIT_CONFIG_KEY_0' => 'http.extraHeader',
                'GIT_CONFIG_VALUE_0' => 'Authorization: Basic '.base64_encode($username.':'.$token),
            ];
        }

        $key = $dir.DIRECTORY_SEPARATOR.'id_ed25519';
        $known = $dir.DIRECTORY_SEPARATOR.'known_hosts';
        $this->requireFile($key);
        $this->requireFile($known, false);
        $ssh = (new ExecutableFinder)->find(PHP_OS_FAMILY === 'Windows' ? 'ssh.exe' : 'ssh');
        if (! $ssh || ! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/)~', $ssh) || ! ($program = realpath($ssh))) {
            throw new GitReadException('OpenSSH indisponível no servidor.');
        }
        // GIT_SSH_COMMAND é interpretado pelo Git. Só entram caminhos administrativos canônicos.
        [$program, $key, $known] = array_map(static fn (string $path) => str_replace('\\', '/', $path), [$program, $key, $known]);
        if (preg_match('~[^a-zA-Z0-9 _./:\pL-]~u', $program.$key.$known) !== 0) {
            throw new GitReadException($invalid);
        }
        $command = "'".$program."' -F none -i '".$key."' -o 'UserKnownHostsFile=\"".$known."\"'"
            .' -o GlobalKnownHostsFile=none -o StrictHostKeyChecking=yes -o UpdateHostKeys=no -o IdentityAgent=none'
            .' -o IdentitiesOnly=yes -o BatchMode=yes -o ForwardAgent=no -o PreferredAuthentications=publickey -o ConnectTimeout=20';

        return ['GIT_SSH_COMMAND' => $command, 'GIT_SSH_VARIANT' => 'ssh'];
    }

    private function requireFile(string $path, bool $private = true): void
    {
        if (! is_file($path) || is_link($path) || realpath($path) !== $path || ! is_readable($path)
            || ($private && PHP_OS_FAMILY !== 'Windows' && (fileperms($path) & 0077) !== 0)) {
            throw new GitReadException('Confira os arquivos e permissões do perfil Git da conta.');
        }
    }
}
