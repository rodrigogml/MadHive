<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Codex\Service\CodexInstaller;
use App\Codex\Service\CodexSettings;
use App\Codex\Service\CodexUsage;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class CodexController
{
    private const VERSION = ['required', 'string', 'max:40', 'regex:/^\d+\.\d+\.\d+$/D'];

    public function __construct(private CodexSettings $settings) {}

    public function show(): JsonResponse
    {
        return response()->json($this->settings->status());
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'model' => ['present', 'nullable', 'string', 'max:160'],
            'effort' => ['present', 'nullable', 'string', 'max:40'],
            'timeout' => ['sometimes', 'integer', 'between:15,120'],
            'serviceTier' => ['sometimes', 'nullable', 'string', 'max:80'],
            'reasoningSummary' => ['sometimes', 'string', 'in:none,auto,concise,detailed'],
            'showComments' => ['sometimes', 'boolean:strict'],
            'showExecution' => ['sometimes', 'boolean:strict'],
        ]);
        if (isset($data['timeout'])) {
            $data['timeout'] = (int) $data['timeout'];
        }

        return $this->change(fn () => $this->settings->save($data));
    }

    public function usage(Request $request, CodexUsage $usage): JsonResponse
    {
        $installation = (string) $request->header('X-Codex-Installation');
        $path = $this->settings->confirmedExecutable($installation);

        return response()->json($usage->read($path, $installation, (string) $request->user()->getAuthIdentifier()));
    }

    public function redeem(Request $request, CodexUsage $usage): JsonResponse
    {
        $data = $request->validate([
            'installationId' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
            'selection' => ['required', 'uuid'],
        ]);

        return $this->change(function () use ($request, $usage, $data) {
            $path = $this->settings->confirmedExecutable($data['installationId']);

            return $usage->redeem($path, $data['installationId'], (string) $request->user()->getAuthIdentifier(), $data['selection']);
        });
    }

    public function release(Request $request, CodexInstaller $installer): JsonResponse
    {
        $installation = $request->header('X-Codex-Installation');
        if ($installation !== null) {
            $this->settings->confirmedExecutable($installation);
        }
        try {
            return response()->json(['version' => $installer->latest()])->header('Cache-Control', 'no-store');
        } catch (RuntimeException) {
            abort(502, 'Falha ao consultar a versão. Confira a rede e a instalação do npm no servidor.');
        }
    }

    public function install(Request $request): JsonResponse|StreamedResponse
    {
        $data = $request->validate(['version' => self::VERSION]);
        set_time_limit(270);

        return $this->installation($request, fn (?Closure $progress) => $this->settings->selectVersion($data['version'], $progress));
    }

    public function upgrade(Request $request): JsonResponse|StreamedResponse
    {
        $data = $request->validate([
            'version' => self::VERSION,
            'installationId' => ['required', 'string', 'regex:/^[a-f0-9]{64}$/D'],
        ]);
        set_time_limit(480);

        return $this->installation($request, fn (?Closure $progress) => $this->settings->upgrade($data['installationId'], $data['version'], $progress));
    }

    public function installations(): JsonResponse
    {
        return response()->json($this->settings->installations());
    }

    public function managed(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => self::VERSION, 'version' => self::VERSION]);

        return $this->change(fn () => $this->settings->selectManaged($data['id'], $data['version']));
    }

    public function system(Request $request): JsonResponse
    {
        $data = $request->validate(['executable' => ['sometimes', 'required', 'string', 'max:4096']]);

        return $this->change(fn () => $this->settings->selectSystem($data['executable'] ?? null));
    }

    public function remove(Request $request): JsonResponse
    {
        $data = $request->validate(['id' => self::VERSION, 'version' => self::VERSION]);

        return $this->change(fn () => $this->settings->remove($data['id'], $data['version']));
    }

    /** Mantém a resposta JSON simples para clientes que não pedem progresso. */
    private function installation(Request $request, Closure $action): JsonResponse|StreamedResponse
    {
        if ($request->prefers(['application/json', 'application/x-ndjson']) !== 'application/x-ndjson') {
            return $this->change(fn () => $action(null));
        }

        return response()->stream(function () use ($action): void {
            $send = static function (array $event): void {
                echo json_encode($event, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)."\n";
                if (ob_get_level() && ! app()->runningUnitTests()) {
                    ob_flush();
                }
                flush();
            };
            $progress = static fn (string $step) => $send(['step' => $step]);
            // A transmissão já enviou os cabeçalhos. O último evento informa
            // o resultado mesmo quando a operação termina com erro.
            $previous = ignore_user_abort(true);
            try {
                $result = $this->change(fn () => $action($progress));
                $send(['result' => $result->getData(true)]);
            } catch (HttpExceptionInterface $error) {
                $send(['error' => $error->getMessage()]);
            } catch (Throwable $error) {
                report($error);
                $send(['error' => 'Não foi possível concluir a operação. Recarregue o painel e confira a instalação.']);
            } finally {
                ignore_user_abort((bool) $previous);
            }
        }, 200, ['Content-Type' => 'application/x-ndjson', 'X-Accel-Buffering' => 'no']);
    }

    private function change(callable $action): JsonResponse
    {
        $lock = Cache::lock('codex.preferences', 510);
        abort_unless($lock->get(), 409, 'Outra alteração do Codex está em andamento.');
        try {
            return response()->json($action());
        } catch (HttpExceptionInterface $error) {
            throw $error;
        } catch (RuntimeException) {
            abort(502, 'Não foi possível aplicar a configuração. Confira o Codex e o npm no servidor.');
        } finally {
            $lock->release();
        }
    }
}
