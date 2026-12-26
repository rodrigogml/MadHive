<?php

declare(strict_types=1);

namespace App\Codex\Service;

use Closure;
use Illuminate\Support\Str;
use JsonException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\InputStream;
use Symfony\Component\Process\Process;

/** Usa um App Server privado via stdio. Só o Codex acessa e persiste suas credenciais. */
class CodexAuthClient
{
    /** Mantém conta e catálogo na mesma sessão, sem renovar credenciais nem iniciar conversas. */
    public function inspect(string $executable): array
    {
        $results = $this->exchange($executable, [
            'account' => ['account/read', ['refreshToken' => false]],
            'models' => ['model/list', ['limit' => 100, 'includeHidden' => false]],
        ], 8);

        return array_filter($results, is_array(...));
    }

    /**
     * Consulta conta e franquia no mesmo processo. Os identificadores ficam na camada de serviço.
     *
     * @return array{account?: array, limits?: array} Apenas as leituras confirmadas pelo Codex.
     */
    public function usage(string $executable): array
    {
        $results = $this->exchange($executable, [
            'account' => ['account/read', ['refreshToken' => false]],
            'limits' => ['account/rateLimits/read', []],
        ], 8);

        return array_filter($results, is_array(...));
    }

    /** O resgate é irreversível. Uma resposta inconclusiva exige nova consulta, sem repetição automática. */
    public function redeem(string $executable, string $creditId): ?string
    {
        if (trim($creditId) === '' || mb_strlen($creditId) > 512 || preg_match('/\p{C}/u', $creditId) !== 0) {
            return null;
        }
        $results = $this->exchange($executable, [
            'redeem' => ['account/rateLimitResetCredit/consume', [
                'creditId' => $creditId,
                'idempotencyKey' => (string) Str::uuid(),
            ]],
        ], 8);
        $outcome = $results['redeem']['outcome'] ?? null;

        return in_array($outcome, ['reset', 'alreadyRedeemed', 'nothingToReset', 'noCredit'], true) ? $outcome : null;
    }

    public function logout(string $executable): bool
    {
        $results = $this->exchange($executable, ['logout' => ['account/logout']], 25);

        return is_array($results['logout'] ?? null);
    }

    /**
     * @param  Closure(string, string):void  $challenge  Publica somente URL e código de dispositivo.
     * @param  Closure():bool  $interrupt  Interrompe a autorização quando expirada ou cancelada.
     */
    public function login(string $executable, Closure $challenge, Closure $interrupt): bool
    {
        $results = $this->exchange($executable, [
            'login' => ['account/login/start', ['type' => 'chatgptDeviceCode']],
        ], 30, $challenge, $interrupt);

        return ($results['connected'] ?? false) === true;
    }

    protected function process(string $executable, InputStream $input): Process
    {
        $env = [];
        foreach (['SystemRoot', 'WINDIR', 'USERPROFILE', 'LOCALAPPDATA', 'APPDATA', 'HOME', 'TEMP', 'TMP', 'PATH',
            'CODEX_HOME', 'CODEX_SQLITE_HOME'] as $name) {
            $env[$name] = getenv($name, true);
        }

        return new Process([$executable, '--config', 'check_for_update_on_startup=false', 'app-server', '--stdio'],
            config('madhive.workspace'), $env, $input, timeout: null);
    }

    /** O canal nunca sai deste processo. Não propaga mensagens de erro nem saídas do CLI. */
    private function exchange(string $executable, array $requests, int $timeout, ?Closure $challenge = null, ?Closure $interrupt = null): array
    {
        $input = new InputStream;
        $results = [];
        $buffer = '';
        $initialized = false;
        $loginId = null;
        $deadline = microtime(true) + $timeout;
        try {
            $process = $this->process($executable, $input);
            $this->send($input, 'initialize', 'initialize', [
                'clientInfo' => ['name' => 'madhive', 'version' => '1'],
                'capabilities' => ['experimentalApi' => true],
            ]);
            $process->start();
            do {
                if (microtime(true) >= $deadline || ($interrupt && $interrupt())) {
                    if ($loginId !== null) {
                        $this->send($input, 'cancel', 'account/login/cancel', ['loginId' => $loginId]);
                    }

                    break;
                }
                $buffer .= $process->getIncrementalOutput();
                if (strlen($buffer) > 4 * 1024 * 1024) {
                    break;
                }
                $lines = explode("\n", $buffer);
                $buffer = array_pop($lines);
                foreach ($lines as $line) {
                    if (trim($line) === '') {
                        continue;
                    }
                    $frame = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
                    $id = $frame['id'] ?? null;
                    if ($id === 'initialize') {
                        if ($initialized) {
                            continue;
                        }
                        if (! isset($frame['result'])) {
                            return [];
                        }
                        $initialized = true;
                        $this->send($input, null, 'initialized');
                        foreach ($requests as $key => $request) {
                            $this->send($input, $key, ...$request);
                        }
                    } elseif ($initialized && is_string($id) && isset($requests[$id])) {
                        unset($requests[$id]);
                        if ($id === 'login') {
                            $response = $frame['result'] ?? null;
                            if (! is_array($response) || ! $this->validChallenge($response)) {
                                return [];
                            }
                            $loginId = $response['loginId'];
                            $challenge($response['verificationUrl'], $response['userCode']);
                            $deadline = microtime(true) + 900;
                        } else {
                            $results[$id] = $frame['result'] ?? null;
                            if ($requests === []) {
                                return $results;
                            }
                        }
                    } elseif ($loginId !== null && ($frame['method'] ?? null) === 'account/login/completed'
                        && ($frame['params']['loginId'] ?? null) === $loginId) {
                        return ['connected' => ($frame['params']['success'] ?? null) === true];
                    }
                }
                usleep($loginId ? 200000 : 10000);
            } while ($process->isRunning());
        } catch (ExceptionInterface|JsonException) {
            return [];
        } finally {
            $input->close();
            if (isset($process) && $process->isStarted()) {
                $until = microtime(true) + 0.3;
                while ($process->isRunning() && microtime(true) < $until) {
                    usleep(10000);
                }
                $process->stop(0);
            }
        }

        return $results;
    }

    private function send(InputStream $input, ?string $id, string $method, ?array $params = null): void
    {
        $request = array_filter(compact('id', 'method', 'params'), static fn ($value) => $value !== null);
        if ($params === []) {
            $request['params'] = (object) [];
        }
        $input->write(json_encode($request, JSON_THROW_ON_ERROR)."\n");
    }

    private function validChallenge(array $response): bool
    {
        return ($response['type'] ?? null) === 'chatgptDeviceCode'
            && is_string($response['loginId'] ?? null) && $response['loginId'] !== ''
            && is_string($response['verificationUrl'] ?? null)
            && preg_match('~^https://auth\.openai\.com(?::443)?/codex/device/?$~iD', $response['verificationUrl'])
            && is_string($response['userCode'] ?? null)
            && preg_match('/^[a-zA-Z0-9-]{4,32}$/D', $response['userCode']);
    }
}
