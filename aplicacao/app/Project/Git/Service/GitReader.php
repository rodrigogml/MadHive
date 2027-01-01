<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Invoca o Git do servidor sem shell nem busca tardia de objetos. Apenas o transporte explícito libera um protocolo por vez. */
final class GitReader
{
    private const LIMIT = 8388608;

    private readonly string $executable;

    private readonly array $environment;

    private array $verified = [];

    private array $diagnostics = [];

    private bool $externalDriver = false;

    private bool $externalTransport = false;

    public function __construct(
        public readonly string $directory,
        public readonly string $metadata,
        public readonly bool $bare,
        public readonly ?string $common = null,
    ) {
        $git = config('madhive.git.executable') ?: (new ExecutableFinder)->find(PHP_OS_FAMILY === 'Windows' ? 'git.exe' : 'git');
        if (! is_string($git) || ! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/(?!/))~', $git) || ! ($absolute = realpath($git))
            || ! is_file($absolute) || ! is_executable($absolute) || (PHP_OS_FAMILY === 'Windows' && ! str_ends_with(strtolower($absolute), '.exe'))) {
            throw new GitReadException('Git indisponível no servidor. Confira a instalação e o PATH.');
        }
        $this->executable = $absolute;
        $environment = [];
        foreach (array_keys(getenv() + $_ENV + $_SERVER) as $key) {
            if (str_starts_with(strtoupper((string) $key), 'GIT_')) {
                $environment[$key] = false;
            }
        }
        $this->environment = [
            'GIT_CONFIG_NOSYSTEM' => '1',
            'GIT_CONFIG_GLOBAL' => PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null',
            'GIT_ATTR_NOSYSTEM' => '1',
            'GIT_ALLOW_PROTOCOL' => 'none',
            'GIT_TERMINAL_PROMPT' => '0',
            'GIT_EDITOR' => 'false',
            'GIT_MERGE_AUTOEDIT' => 'no',
            'GIT_CEILING_DIRECTORIES' => dirname($directory),
            'LC_ALL' => 'C',
        ] + $environment;
    }

    /**
     * A configuração do repositório também afeta operações de leitura. Examina as chaves sem carregar
     * inclusões, filtros ou a própria árvore de trabalho e sem consultar valores de credenciais.
     */
    public function checkConfig(string $file): void
    {
        // "config" é um arquivo regular. Nenhuma pasta Git pode existir abaixo dele.
        $keys = $this->read(['--git-dir='.$file.DIRECTORY_SEPARATOR.'.git', 'config',
            '--no-includes', '--file', $file, '--name-only', '-z', '--list']);
        foreach (array_unique(explode("\0", $keys)) as $key) {
            if (strtolower($key) === 'core.worktree' && $this->isModuleRoot($file)) {
                continue;
            }
            // Os quatro filtros LFS são anulados na linha de comando, inclusive em processos filhos.
            if (preg_match('/^filter\.lfs\.(process|clean|smudge|required)$/D', $key)) {
                continue;
            }
            if (strtolower($key) === 'uploadpack.allowfilter') {
                continue;
            }
            // As consultas locais permanecem disponíveis mesmo com transporte personalizado no projeto.
            if (preg_match('~^(url\.|credential\.|https?\.|protocol\.|ssh\.|uploadpack\.|receive\.(?!deny)|core\.(sshcommand|askpass|gitproxy|alternaterefscommand)$)~i', $key)
                || preg_match('~^remote\..*(?:[:/\\\\]|\.((?:upload|receive)pack|proxy|proxyauthmethod|vcs|mirror)$)~i', $key)) {
                $this->externalTransport = true;
            }
            if (preg_match('/^(merge\..*\.driver|gpg(\..*)?\.program)$/i', $key)
                || (strtolower($key) === 'gpg.format' && trim($this->read(['config', '--no-includes', '--file', $file, '--get', 'gpg.format'])) !== 'openpgp')) {
                $this->externalDriver = true;
            }
            if (preg_match('/^(include(if)?\.|filter\.|diff\..*\.(command|textconv)$|core\.(worktree|attributesfile|excludesfile)$)/i', $key)) {
                throw new GitReadException('A configuração local requer arquivos ou comandos externos. A consulta isolada não está disponível.');
            }
        }
        $worktree = $this->metadata.DIRECTORY_SEPARATOR.'config.worktree';
        if (file_exists($worktree)) {
            $settings = $this->read(['--git-dir='.$worktree.DIRECTORY_SEPARATOR.'.git', 'config',
                '--no-includes', '--file', $worktree, '--name-only', '-z', '--list']);
            foreach (explode("\0", $settings) as $setting) {
                if ($setting !== '' && ! in_array(strtolower($setting), ['core.sparsecheckout', 'core.sparsecheckoutcone', 'index.sparse'], true)) {
                    throw new GitReadException('A configuração desta cópia de trabalho requer opções externas ao checkout esparso.');
                }
            }
        }
    }

    /** O Git dos submódulos registra um caminho relativo de volta à mesma pasta da qual partiu a consulta. */
    private function isModuleRoot(string $file): bool
    {
        if ($this->metadata !== $this->common || ! is_file($this->directory.DIRECTORY_SEPARATOR.'.git')) {
            return false;
        }
        $path = $this->read(['--git-dir='.$file.DIRECTORY_SEPARATOR.'.git', 'config', '--no-includes', '--file', $file,
            '-z', '--get-all', 'core.worktree']);
        $path = substr($path, 0, -1);
        if (! preg_match('~\A(?:\.\./)+[^:/\\\\\x00-\x1f][^:\\\\\x00-\x1f]*\z~u', $path)) {
            return false;
        }
        $base = $this->metadata;
        while (str_starts_with($path, '../')) {
            $base = dirname($base);
            $path = substr($path, 3);
        }

        return $base.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $path) === $this->directory;
    }

    /** Não aceita expressões de revisão, nomes de arquivo nem objetos órfãos fornecidos pelo navegador. */
    public function commitId(string $hash): string
    {
        if (isset($this->verified[$hash])) {
            return $hash;
        }
        if (! preg_match('/\A(?:[a-f0-9]{40}|[a-f0-9]{64})\z/', $hash)) {
            throw new GitReadException('Selecione uma revisão disponível no histórico.');
        }
        if ($this->read(['merge-base', '--is-ancestor', $hash, 'HEAD'], optional: true) === null
            && ! $this->read(['for-each-ref', '--count=1', '--contains='.$hash, '--format=%(objectname)',
                'refs/heads', 'refs/remotes', 'refs/tags'], optional: true)) {
            throw new GitReadException('A revisão não está disponível no histórico deste repositório.');
        }
        $this->verified[$hash] = true;

        return $hash;
    }

    /** @throws GitReadException Se a saída for excessiva, ocorrer falha ou o tempo limite for excedido. */
    public function read(array $args, bool $optional = false, ?string $input = null): ?string
    {
        if (in_array($args[0], ['verify-tag', 'verify-commit'], true) && $this->externalDriver) {
            throw new GitReadException('Não é possível verificar a assinatura com um programa externo configurado pelo projeto.');
        }

        return $this->execute($args, $optional, input: $input);
    }

    /** @throws GitReadException Antes de alterar o disco ou o índice se houver programas externos do projeto. */
    public function guardWrite(): void
    {
        if ($this->externalDriver) {
            throw new GitReadException('O repositório utiliza um programa externo na configuração. Apenas a consulta está disponível.');
        }
    }

    /** @throws GitReadException Quando há configuração de execução não autorizada ou o Git recusa a alteração. */
    public function write(array $args, ?string $input = null, array $env = [], bool $hooks = false): string
    {
        $this->guardWrite();
        if ($hooks && ! config('madhive.git.hooks')) {
            throw new GitReadException('O servidor não autoriza a execução dos hooks deste projeto.');
        }

        return $this->execute($args, false, true, $input, $env, $hooks);
    }

    /** @throws GitReadException Se o repositório exigir comandos ou redirecionamentos próprios durante a transferência. */
    public function guardTransport(): void
    {
        $this->guardWrite();
        if ($this->externalTransport) {
            throw new GitReadException('O repositório personaliza o transporte ou utiliza programas externos. Confira a configuração antes de sincronizar.');
        }
    }

    /** Somente GitTransport fornece a URL, o protocolo validado e as credenciais temporárias da conta. */
    public function transfer(array $args, string $protocol, #[\SensitiveParameter] array $env): string
    {
        $this->guardTransport();
        if (! in_array($protocol, ['file', 'https', 'ssh'], true) || ! in_array($args[0], ['clone', 'fetch', 'push', 'ls-remote'], true)) {
            throw new GitReadException('Transporte Git indisponível.');
        }
        foreach (array_keys(getenv() + $_ENV + $_SERVER) as $name) {
            if (preg_match('/^(?:.*_proxy|ssh_.*|netrc|curl_.*|ssl_cert_.*)$/i', (string) $name)) {
                $env[$name] = false;
            }
        }
        // Evita credenciais implícitas de .netrc e configurações do usuário que executa o servidor.
        $env['HOME'] = $env['USERPROFILE'] = $this->executable;
        $env['GIT_ALLOW_PROTOCOL'] = $protocol;

        return $this->execute(['-c', 'http.sslVerify=true', '-c', 'http.followRedirects=false',
            ...(PHP_OS_FAMILY === 'Windows' ? ['-c', 'http.sslBackend=schannel'] : []),
            '-c', 'http.proxy=', '-c', 'credential.helper=', '-c', 'credential.interactive=false',
            '-c', 'fetch.recurseSubmodules=false', '-c', 'push.recurseSubmodules=no', '-c', 'fetch.fsckObjects=true',
            ...$args], false, env: $env, transfer: true);
    }

    /** Somente verbos conhecidos e duração desta consulta. Argumentos, ambiente e saídas nunca entram no diagnóstico. */
    public function diagnostics(): array
    {
        return $this->diagnostics;
    }

    private function execute(array $args, bool $optional, bool $write = false, ?string $input = null, #[\SensitiveParameter] array $env = [], bool $hooks = false, bool $transfer = false): ?string
    {
        $start = hrtime(true);
        $command = [$this->executable, '--no-pager', '--no-optional-locks', '--no-lazy-fetch',
            '--no-replace-objects', '--literal-pathspecs', '-c', 'core.fsmonitor=false',
            ...($hooks ? [] : ['-c', 'core.hooksPath=/dev/null']),
            '-c', 'core.untrackedCache=false', '-c', 'submodule.recurse=false',
            '-c', 'filter.lfs.process=', '-c', 'filter.lfs.clean=', '-c', 'filter.lfs.smudge=', '-c', 'filter.lfs.required=false',
            '-c', 'commit.gpgSign=false', '-c', 'tag.gpgSign=false', '-c', 'tag.forceSignAnnotated=false',
            '-c', 'color.ui=false', '-c', 'log.showSignature=false', '-c', 'maintenance.auto=false', ...$args];
        try {
            $process = new Process($command, $this->directory, $env + $this->environment, $input, $transfer ? 90 : ($write ? 45 : 12));
            $size = 0;
            $process->start(static function (string $type, string $chunk) use (&$size): void {
                $size += strlen($chunk);
                if ($size > self::LIMIT) {
                    throw new GitReadException('A consulta excedeu o limite de leitura. Restrinja os arquivos ou o intervalo de revisões.');
                }
            });
            // A espera bloqueante no Windows acrescenta 200 ms por processo, mesmo em consultas curtas.
            if (PHP_OS_FAMILY === 'Windows') {
                while ($process->isRunning()) {
                    $process->checkTimeout();
                    usleep(10000);
                }
            } else {
                $process->wait();
            }
        } catch (ProcessTimedOutException) {
            if ($transfer) {
                throw new GitReadException('O remoto excedeu o tempo de espera. Confira o estado do destino antes de repetir.');
            }
            throw new GitReadException('A consulta Git excedeu o limite de tempo.');
        } catch (ExceptionInterface) {
            throw new GitReadException('Não foi possível iniciar o Git no servidor.');
        } finally {
            if (count($this->diagnostics) < 48 && in_array($args[0], ['--version', 'rev-parse', 'worktree',
                'config', 'ls-files', 'sparse-checkout', 'count-objects', 'rev-list', 'remote', 'status', 'for-each-ref'], true)) {
                $this->diagnostics[] = ['command' => 'git '.$args[0], 'ms' => (int) ((hrtime(true) - $start) / 1000000)];
            }
        }
        if ($process->isSuccessful()) {
            return $process->getOutput();
        }
        if ($transfer) {
            // A saída de erro e o relatório de push podem incluir texto arbitrário do outro servidor.
            $error = strtolower($process->getErrorOutput()."\n".$process->getOutput());
            throw new GitReadException(match (true) {
                str_contains($error, 'stale info'), str_contains($error, 'non-fast-forward'), str_contains($error, 'fetch first') => 'O destino mudou ou divergiu. Busque as referências novamente e revise o envio.',
                str_contains($error, 'rejected'), str_contains($error, 'remote declined') => 'O servidor recusou a atualização. Confira as proteções da referência e suas permissões.',
                str_contains($error, 'host key'), str_contains($error, 'certificate') => 'A identidade do servidor não foi confirmada. Confira o certificado ou a chave de host cadastrada.',
                str_contains($error, 'authentication'), str_contains($error, 'permission denied'), str_contains($error, 'could not read username'),
                str_contains($error, '401'), str_contains($error, '403') => 'Acesso ao remoto negado. Confira o perfil Git da conta e as permissões do repositório.',
                default => 'Não foi possível concluir a transferência. Confira a conexão, o endereço e o acesso ao repositório.',
            });
        }
        if (str_contains($process->getErrorOutput(), 'unknown option: --no-lazy-fetch')) {
            throw new GitReadException('Atualize o Git do servidor para permitir consultas sem buscar objetos do remoto.');
        }
        if ($optional) {
            return null;
        }
        if ($write) {
            $failure = trim($process->getErrorOutput());
            if ($hooks && $failure === '') {
                $failure = trim($process->getOutput());
            }
            $failure = str_replace([$this->directory, $this->metadata], ['[projeto]', '[git]'], $failure);
            $failure = preg_replace('~(https?://)[^/\s]+@~i', '$1[credencial]@', $failure);
            $failure = preg_replace('/[\x00-\x08\x0b-\x1f]/', '', $failure);

            throw new GitReadException('O Git recusou a operação. '.mb_strcut($failure, 0, 1200));
        }

        throw new GitReadException('O Git não conseguiu ler o repositório ou a revisão. Confira a configuração, os objetos disponíveis e as permissões.');
    }
}
