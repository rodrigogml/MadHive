<?php

declare(strict_types=1);

namespace App\Codex\Service;

use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Padrões para conversas com especialistas. A origem do Codex é revalidada a cada execução. */
final class CodexSettings
{
    private const DEFAULTS = '*';

    public function __construct(private CodexDiagnostics $diagnostics, private CodexInstaller $installer) {}

    public function preferences(): array
    {
        $row = DB::table('codex_preferences')->where('specialist', self::DEFAULTS)->first();

        return [
            'model' => $row?->model, 'effort' => $row?->effort,
            'timeout' => $row?->timeout ?? 120,
            'serviceTier' => $row?->service_tier,
            'showComments' => (bool) $row?->show_comments,
            'reasoningSummary' => $row?->reasoning_summary ?? 'none',
            'showExecution' => (bool) $row?->show_execution,
            'managedVersion' => $row?->managed_version,
            'sharedExecutable' => $row?->shared_executable ?? null,
        ];
    }

    public function executable(array $preferences): ?string
    {
        return $preferences['managedVersion'] === null
            ? $this->sharedExecutable($preferences['sharedExecutable'] ?? null)
            : $this->installer->managed($preferences['managedVersion']);
    }

    private function sharedExecutable(?string $selection): ?string
    {
        $path = $selection === null
            ? $this->diagnostics->systemExecutable()
            : $this->diagnostics->sharedExecutable($selection, config('madhive.codex_executables', []));

        return $path !== null && ! $this->installer->owns($path) ? $path : null;
    }

    public function status(): array
    {
        $preferences = $this->preferences();
        $path = $this->executable($preferences);

        return $this->describe($preferences, $path, $this->diagnostics->inspect($path));
    }

    public function confirmedExecutable(string $installation): string
    {
        $preferences = $this->preferences();
        $path = $this->executable($preferences);
        $version = $path === null ? null : $this->diagnostics->version($path);
        abort_unless($path && $version && $installation === $this->installationId($preferences, $path, $version),
            409, 'A instalação mudou. Recarregue o painel e consulte novamente.');

        return $path;
    }

    private function installationId(array $preferences, ?string $path, ?string $version): string
    {
        return hash('sha256', serialize([$preferences['managedVersion'], $preferences['sharedExecutable'], $path, $version]));
    }

    private function describe(array $preferences, ?string $path, array $report): array
    {
        $id = $this->installationId($preferences, $path, $report['version']);
        $managed = $preferences['managedVersion'];
        $shared = $preferences['sharedExecutable'];
        unset($preferences['managedVersion'], $preferences['sharedExecutable']);

        return [
            'email' => null, 'defaultModel' => null,
            ...$report,
            'executable' => $path,
            'workspace' => config('madhive.workspace'),
            'installationId' => $id,
            'source' => $path === null ? 'missing' : ($managed === null ? 'path' : 'managed'),
            'managedVersion' => $managed,
            'sharedExecutable' => $shared,
            'settings' => $preferences,
            'ready' => $report['version'] !== null && $report['authenticated']
                && $this->supported($preferences, $report),
        ];
    }

    public function save(array $input): array
    {
        $state = $this->status();
        $input = array_replace($state['settings'], $input);
        if (! $this->supported($input, $state)) {
            throw ValidationException::withMessages(['model' => 'Confira o modelo, o esforço e a velocidade disponíveis nesta instalação.']);
        }
        $this->write([
            'model' => $input['model'], 'effort' => $input['effort'], 'timeout' => $input['timeout'],
            'service_tier' => $input['serviceTier'], 'show_comments' => $input['showComments'],
            'reasoning_summary' => $input['reasoningSummary'], 'show_execution' => $input['showExecution'],
        ]);
        $state['settings'] = $input;
        $state['ready'] = $state['version'] !== null && $state['authenticated'];

        return $state;
    }

    /** Reconfere a instalação exibida antes de qualquer download. Nunca troca a preferência de origem. */
    public function upgrade(string $installationId, string $version, ?Closure $progress = null): array
    {
        $progress?->__invoke('check');
        $before = $this->status();
        abort_unless($before['installationId'] === $installationId && $before['executable'] && $before['version'],
            409, 'A instalação mudou ou está indisponível. Recarregue o painel e tente novamente.');
        abort_unless(version_compare($version, $before['version'], '>') && $this->installer->latest() === $version,
            409, 'A versão indicada não é uma atualização disponível. Consulte a versão novamente.');

        if ($before['source'] === 'path') {
            $this->upgradeSystem($before['executable'], $version, $progress);
        } else {
            $this->installer->upgrade($before['managedVersion'], $before['version'], $version, $progress);
        }

        $progress?->__invoke('confirm');
        clearstatcache(true);
        $after = $this->status();
        abort_unless($after['version'] === $version && $after['source'] === $before['source']
            && $after['executable'] === $before['executable']
            && $after['managedVersion'] === $before['managedVersion'],
            409, 'O diagnóstico não confirmou a versão esperada na instalação ativa. Verifique o Codex no servidor.');

        return $after;
    }

    /** O próprio CLI conhece a estrutura e o mecanismo de atualização da instalação do sistema. */
    private function upgradeSystem(string $executable, string $version, ?Closure $progress): void
    {
        $environment = ['CODEX_RELEASE' => $version];
        foreach (['SystemRoot', 'WINDIR', 'USERPROFILE', 'APPDATA', 'LOCALAPPDATA', 'HOME', 'TEMP', 'TMP', 'PATH', 'PATHEXT', 'COMSPEC', 'CODEX_HOME'] as $key) {
            $environment[$key] = getenv($key, true);
        }

        // O standalone identifica a instalação pela raiz dos pacotes. O perfil
        // usado para conversar com o Codex pode estar em outra pasta.
        $path = str_replace('\\', '/', $executable);
        $suffix = '/packages/standalone/current/bin/codex.exe';
        if (str_ends_with(strtolower($path), $suffix)) {
            $original = $this->diagnostics->originalExecutable($executable, config('madhive.codex_executables', []));
            abort_unless($original, 409, 'Não foi possível confirmar o diretório de instalação. Selecione o executável de entrada do Codex.');
            $environment['CODEX_HOME'] = substr($executable, 0, -strlen($suffix));
            $environment['CODEX_INSTALL_DIR'] = dirname($original);
            $environment['CODEX_SQLITE_HOME'] = false;
        }

        $progress?->__invoke('run');
        $output = '';
        try {
            // O CLI pode dividir uma linha entre leituras. Somente as etapas
            // reconhecidas são públicas. Nada do terminal segue para o navegador.
            $result = Process::timeout(180)->env($environment)->run([$executable, 'update'],
                static function (string $type, string $chunk) use ($progress, &$output): void {
                    $output .= $chunk;
                    if (preg_match_all('/downloading|fetching package|installing|extracting|unpacking/i', $output, $matches, PREG_OFFSET_CAPTURE)) {
                        foreach ($matches[0] as [$word, $offset]) {
                            $step = in_array(strtolower($word), ['downloading', 'fetching package'], true) ? 'download' : 'install';
                            $progress?->__invoke($step);
                        }
                        $output = substr($output, $offset + strlen($word));
                    }
                    $output = substr($output, -32);
                });
        } catch (RuntimeException) {
            abort(502, 'Não foi possível concluir a atualização. Recarregue o painel e confira a versão em uso.');
        }
        if ($result->failed() && str_contains($result->errorOutput(), 'Could not detect the Codex installation method')) {
            abort(502, 'O Codex não reconheceu o método de instalação. Confira o executável selecionado ou atualize pelo gerenciador de origem.');
        }
        abort_if($result->failed(), 502, 'O Codex do sistema não concluiu a atualização. Confira se a instalação aceita codex update e se o servidor tem permissão para atualizar.');
    }

    public function installations(): array
    {
        $shared = array_filter(
            $this->diagnostics->sharedExecutables(config('madhive.codex_executables', [])),
            fn (string $path) => ! $this->installer->owns($path),
        );
        $selected = $this->preferences()['sharedExecutable'];
        if ($selected !== null && ! in_array($selected, $shared, true)) {
            $shared[] = $selected;
        }

        return [
            'system' => $this->sharedExecutable(null) !== null,
            'shared' => array_values($shared),
            'managed' => $this->installer->installations(),
        ];
    }

    public function selectManaged(string $id, string $version): array
    {
        $candidate = $this->installer->managed($id);
        abort_unless($candidate, 409, 'A instalação escolhida não está disponível.');

        return $this->activate($candidate, $id, $version);
    }

    public function selectVersion(string $version, ?Closure $progress = null): array
    {
        $progress?->__invoke('check');
        abort_unless($this->installer->latest() === $version, 409, 'A versão disponível mudou. Consulte novamente antes de instalar.');
        $candidate = $this->installer->install($version, $progress);

        $progress?->__invoke('activate');

        return $this->activate($candidate, $version, $version);
    }

    /** A retomada de uma pergunta ainda depende da cópia escolhida pelo primeiro turno. */
    public function remove(string $id, string $version): array
    {
        abort_if(DB::table('codex_preferences')->where('managed_version', $id)->exists(),
            409, 'Esta cópia está em uso. Selecione outra instalação antes de excluí-la.');
        $inUse = DB::table('turns')->where('transport', 'codex')->where('executor_config->managedVersion', $id)
            ->whereIn('state', ['queued', 'running', 'needs_creator'])
            ->whereIn('id', DB::table('turns')->selectRaw('MAX(id)')->groupBy('conversation_id'))->exists();
        abort_if($inUse, 409, 'Esta cópia ainda é necessária para uma conversa em andamento. Conclua a conversa antes de excluí-la.');
        try {
            $this->installer->remove($id, $version);
        } catch (RuntimeException $error) {
            abort(409, $error->getMessage());
        }

        return $this->installations();
    }

    public function selectSystem(?string $executable): array
    {
        $candidate = $this->sharedExecutable($executable);
        abort_unless($candidate, 409, $executable === null
            ? 'O Codex do sistema não foi encontrado no PATH.'
            : 'Não foi possível validar o executável compartilhado. Confira o caminho e a origem do Codex CLI no servidor.');

        return $this->activate($candidate, null, null, $executable === null ? null : $candidate);
    }

    private function activate(string $candidate, ?string $id, ?string $version, ?string $shared = null): array
    {
        $report = $this->diagnostics->inspect($candidate);
        abort_if($report['version'] === null || ($version !== null && $report['version'] !== $version),
            409, 'A versão não pôde ser confirmada. A seleção anterior foi preservada.');
        $this->write(['managed_version' => $id, 'shared_executable' => $shared]);

        return $this->describe($this->preferences(), $candidate, $report);
    }

    private function write(array $values): void
    {
        DB::table('codex_preferences')->updateOrInsert(['specialist' => self::DEFAULTS], $values);
    }

    private function supported(array $preferences, array $report): bool
    {
        if ($preferences['model'] === null && $preferences['effort'] === null && $preferences['serviceTier'] === null) {
            return true;
        }
        $selected = $preferences['model'] ?? $report['defaultModel'] ?? null;
        foreach ($report['models'] as $model) {
            if ($model['id'] === $selected) {
                return ($preferences['effort'] === null || in_array($preferences['effort'], $model['efforts'], true))
                    && ($preferences['serviceTier'] === null || in_array($preferences['serviceTier'], array_column($model['serviceTiers'] ?? [], 'id'), true));
            }
        }

        return false;
    }
}
