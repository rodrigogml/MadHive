<?php

declare(strict_types=1);

namespace App\Codex\Service;

use App\Codex\Installer\WindowsCodexPackage;
use RuntimeException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Consulta a instalação do Codex CLI sem iniciar uma sessão nem enviar mensagens a um modelo. */
class CodexDiagnostics
{
    private const BINARY = PHP_OS_FAMILY === 'Windows' ? 'codex.exe' : 'codex';

    public function __construct(
        private WindowsCodexPackage $package = new WindowsCodexPackage,
        private CodexAuthClient $client = new CodexAuthClient,
    ) {}

    /** Usa a ordem do PATH local do processo e ignora diretórios relativos e wrappers de lote. */
    public function systemExecutable(): ?string
    {
        foreach ($this->trustedExecutables([]) as $path) {
            return $path;
        }

        return null;
    }

    /** @return list<string> Caminhos do servidor, na ordem do PATH e da configuração adicional. */
    public function sharedExecutables(array $configured): array
    {
        $found = [];
        foreach ($this->trustedExecutables($configured) as $path) {
            $found[$this->pathKey($path)] ??= $path;
        }

        return array_values($found);
    }

    /** Recupera a entrada original do servidor, antes de realpath() resolver a junção do instalador. */
    public function originalExecutable(string $resolved, array $configured = []): ?string
    {
        $key = $this->pathKey($resolved);
        foreach ($this->trustedExecutables($configured) as $original => $path) {
            if ($this->pathKey($path) === $key) {
                return $original;
            }
        }

        return null;
    }

    /** Fora da lista do servidor, só aceita um binário local assinado pela OpenAI no Windows. */
    public function sharedExecutable(string $selection, array $configured): ?string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $selection = str_replace('/', '\\', $selection);
        }
        if (! $this->isBinaryPath($selection)) {
            return null;
        }
        $key = $this->pathKey($selection);
        foreach ($this->trustedExecutables($configured) as $original => $trusted) {
            if ($key === $this->pathKey($original) || $key === $this->pathKey($trusted)) {
                return $trusted;
            }
        }

        if (PHP_OS_FAMILY !== 'Windows' || preg_match('~[\x00-\x1f<>:"|?*]|[. ]\\\\|\\\\\\\\~', substr($selection, 2))) {
            return null;
        }
        try {
            $this->package->verifySignature($selection);
        } catch (RuntimeException) {
            return null;
        }
        $path = $this->binary($selection);

        return $path !== null && $key === $this->pathKey($path) ? $path : null;
    }

    private function pathKey(string $path): string
    {
        return PHP_OS_FAMILY === 'Windows' ? mb_strtolower(str_replace('/', '\\', $path)) : $path;
    }

    /** @return iterable<string, string> Caminho declarado no servidor e correspondente caminho resolvido. */
    private function trustedExecutables(array $configured): iterable
    {
        foreach ([...$this->pathCandidates(), ...$configured] as $candidate) {
            $candidate = trim($candidate, '"');
            if (PHP_OS_FAMILY === 'Windows') {
                $candidate = str_replace('/', '\\', $candidate);
            }
            $path = $this->binary($candidate);
            if ($path !== null) {
                yield $candidate => $path;
            }
        }
    }

    private function pathCandidates(): iterable
    {
        foreach (explode(PATH_SEPARATOR, (string) getenv('PATH', true)) as $directory) {
            $directory = trim($directory, '"');
            if ($directory !== '' && (PHP_OS_FAMILY !== 'Windows' || preg_match('~^[a-z]:[\\\\/]~i', $directory))) {
                yield rtrim($directory, PHP_OS_FAMILY === 'Windows' ? '\\/' : '/').DIRECTORY_SEPARATOR.self::BINARY;
            }
        }
    }

    private function binary(string $candidate): ?string
    {
        if (! $this->isBinaryPath($candidate)) {
            return null;
        }
        $path = realpath($candidate);

        return $path !== false && $this->isBinaryPath($path) && is_file($path) && is_executable($path) ? $path : null;
    }

    /** Confere o binário sem abrir outra sessão do App Server para reler o catálogo. */
    public function version(string $executable): ?string
    {
        $output = $this->isBinaryPath($executable) ? $this->query([$executable, '--version']) : null;

        return preg_match('/^codex-cli (\d+\.\d+\.\d+(?:[-+][a-zA-Z0-9.+-]+)?)$/D', trim((string) $output), $match)
            ? $match[1] : null;
    }

    /**
     * Usa as consultas públicas do App Server para obter a conta e o catálogo.
     * Em versões sem essas consultas, o diagnóstico do CLI preserva o estado da
     * sessão e os modelos disponíveis, sem tentar ler arquivos de credenciais.
     *
     * @return array{version: ?string, authenticated: bool, email: ?string, defaultModel: ?string, models: list<array>}
     */
    public function inspect(?string $executable): array
    {
        $version = $executable === null ? null : $this->version($executable);
        if ($version === null) {
            return ['version' => null, 'authenticated' => false, 'email' => null, 'defaultModel' => null, 'models' => []];
        }

        $report = $this->client->inspect($executable);
        $account = $report['account']['account'] ?? null;
        $type = $account['type'] ?? null;
        $known = is_array($report['account'] ?? null) && array_key_exists('account', $report['account']);
        $authenticated = $known && ($account === null || (is_string($type) && $type !== ''))
            ? $account !== null
            : $this->query([$executable, 'login', 'status'], statusOnly: true) !== null;
        $email = $type === 'chatgpt' ? ($account['email'] ?? null) : null;
        $models = $report['models']['data'] ?? null;
        $legacy = ! is_array($models);
        if ($legacy) {
            $catalog = json_decode((string) $this->query([$executable, 'debug', 'models']), true);
            $models = $catalog['models'] ?? [];
        }

        return [
            'version' => $version,
            'authenticated' => $authenticated,
            'email' => is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null,
            ...$this->models(is_array($models) && array_is_list($models) ? $models : [], $legacy),
        ];
    }

    private function isBinaryPath(string $path): bool
    {
        if (str_contains($path, "\0")) {
            return false;
        }

        return PHP_OS_FAMILY === 'Windows'
            ? preg_match('~^[a-z]:[\\\\/]~i', $path) === 1 && strcasecmp(basename($path), self::BINARY) === 0
            : str_starts_with($path, '/') && basename($path) === self::BINARY;
    }

    protected function process(array $arguments): Process
    {
        // O PHP web pode suprimir as variáveis que identificam o perfil do CLI.
        $env = [];
        foreach (['SystemRoot', 'WINDIR', 'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'HOME', 'TEMP', 'TMP', 'PATH',
            'CODEX_HOME', 'CODEX_SQLITE_HOME'] as $name) {
            $env[$name] = getenv($name, true);
        }

        return new Process($arguments, cwd: config('madhive.workspace'), env: $env, timeout: 8);
    }

    private function query(array $arguments, bool $statusOnly = false): ?string
    {
        try {
            $process = $this->process($arguments);
            if ($statusOnly) {
                $process->disableOutput();
            }
            if ($process->run() !== 0) {
                return null;
            }

            return $statusOnly ? '' : $process->getOutput();
        } catch (ExceptionInterface) {
            return null;
        }
    }

    /** Limita os metadados ao necessário para os campos dependentes do modelo. */
    private function models(array $catalog, bool $legacy): array
    {
        $defaultModel = null;
        $models = [];
        foreach ($catalog as $model) {
            $id = $legacy ? ($model['slug'] ?? null) : ($model['model'] ?? $model['id'] ?? null);
            $visible = $legacy ? ($model['visibility'] ?? null) === 'list' : ! ($model['hidden'] ?? false);
            if (! $visible || ! is_string($id) || trim($id) === '') {
                continue;
            }

            $label = $model[$legacy ? 'display_name' : 'displayName'] ?? null;
            $levels = $model[$legacy ? 'supported_reasoning_levels' : 'supportedReasoningEfforts'] ?? [];
            $efforts = [];
            foreach ((array) $levels as $level) {
                $effort = $level[$legacy ? 'effort' : 'reasoningEffort'] ?? null;
                if (is_string($effort) && trim($effort) !== '' && ! in_array($effort, $efforts, true)) {
                    $efforts[] = $effort;
                }
            }
            $default = $model[$legacy ? 'default_reasoning_level' : 'defaultReasoningEffort'] ?? null;
            if (($model['isDefault'] ?? false) === true) {
                $defaultModel ??= $id;
            }
            $models[$id] = [
                'id' => $id,
                'label' => is_string($label) && trim($label) !== '' ? $label : $id,
                'efforts' => $efforts,
                'defaultEffort' => in_array($default, $efforts, true) ? $default : null,
                'serviceTiers' => $this->serviceTiers($model[$legacy ? 'service_tiers' : 'serviceTiers'] ?? []),
            ];
        }

        return ['defaultModel' => $defaultModel, 'models' => array_values($models)];
    }

    /** O padrão do CLI sempre é uma opção separada no seletor. */
    private function serviceTiers(mixed $entries): array
    {
        if (! is_array($entries) || ! array_is_list($entries)) {
            return [];
        }

        $tiers = [];
        foreach ($entries as $entry) {
            $id = $entry['id'] ?? null;
            if (! is_string($id) || $id === 'default' || ! preg_match('/\A[a-z0-9][a-z0-9_-]{0,39}\z/', $id)) {
                continue;
            }
            $label = $entry['name'] ?? null;
            $tiers[$id] ??= [
                'id' => $id,
                'label' => is_string($label) && trim($label) !== '' && mb_strlen($label) <= 80 && ! preg_match('/\p{C}/u', $label)
                    ? trim($label) : $id,
            ];
        }

        return array_values($tiers);
    }
}
