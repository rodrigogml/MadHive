<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/** Invoca o Git do servidor sem shell, busca tardia de objetos ou protocolos de rede. Os serviços locais definem os argumentos. */
final class GitReader
{
    private const LIMIT = 8388608;

    private readonly string $executable;

    private readonly array $environment;

    private array $verified = [];

    private bool $externalDriver = false;

    public function __construct(
        public readonly string $directory,
        public readonly string $metadata,
        public readonly bool $bare,
        public readonly ?string $common = null,
    ) {
        $git = (new ExecutableFinder)->find(PHP_OS_FAMILY === 'Windows' ? 'git.exe' : 'git');
        if (! $git || ! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/)~', $git) || ! ($absolute = realpath($git))) {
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
        foreach (explode("\0", $keys) as $key) {
            if (preg_match('/^(merge\..*\.driver|gpg(\..*)?\.program)$/i', $key)
                || (strtolower($key) === 'gpg.format' && trim($this->read(['config', '--no-includes', '--file', $file, '--get', 'gpg.format'])) !== 'openpgp')) {
                $this->externalDriver = true;
            }
            if (preg_match('/^(include(if)?\.|filter\.|diff\..*\.(command|textconv)$|core\.(worktree|attributesfile|excludesfile)$|extensions\.worktreeconfig$)/i', $key)) {
                throw new GitReadException('A configuração local requer arquivos ou comandos externos. A consulta isolada não está disponível.');
            }
        }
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
    public function read(array $args, bool $optional = false): ?string
    {
        if ($args[0] === 'verify-tag' && $this->externalDriver) {
            throw new GitReadException('Não é possível verificar a assinatura com um programa externo configurado pelo projeto.');
        }

        return $this->execute($args, $optional);
    }

    /** @throws GitReadException Quando há configuração de execução não autorizada ou o Git recusa a alteração. */
    public function write(array $args, ?string $input = null, array $env = [], bool $hooks = false): string
    {
        if ($this->externalDriver) {
            throw new GitReadException('O repositório utiliza um programa externo na configuração. Apenas a consulta está disponível.');
        }
        if ($hooks && ! config('madhive.git.hooks')) {
            throw new GitReadException('O servidor não autoriza a execução dos hooks deste projeto.');
        }

        return $this->execute($args, false, true, $input, $env, $hooks);
    }

    private function execute(array $args, bool $optional, bool $write = false, ?string $input = null, array $env = [], bool $hooks = false): ?string
    {
        $command = [$this->executable, '--no-pager', '--no-optional-locks', '--no-lazy-fetch',
            '--no-replace-objects', '--literal-pathspecs', '-c', 'core.fsmonitor=false',
            ...($hooks ? [] : ['-c', 'core.hooksPath=/dev/null']),
            '-c', 'core.untrackedCache=false', '-c', 'submodule.recurse=false',
            '-c', 'commit.gpgSign=false', '-c', 'tag.gpgSign=false', '-c', 'tag.forceSignAnnotated=false',
            '-c', 'color.ui=false', '-c', 'log.showSignature=false', '-c', 'maintenance.auto=false', ...$args];
        try {
            $process = new Process($command, $this->directory, $env + $this->environment, $input, $write ? 45 : 12);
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
            throw new GitReadException('A consulta Git excedeu o limite de tempo.');
        } catch (ExceptionInterface) {
            throw new GitReadException('Não foi possível iniciar o Git no servidor.');
        }
        if ($process->isSuccessful()) {
            return $process->getOutput();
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
