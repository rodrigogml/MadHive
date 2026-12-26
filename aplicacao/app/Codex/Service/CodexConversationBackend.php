<?php

declare(strict_types=1);

namespace App\Codex\Service;

use BigHeads\Executor\BackendResult;
use BigHeads\Executor\CodexCli;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\ExecutionCancelledError;
use BigHeads\Executor\Exception\ExecutionError;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionEvent;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use BigHeads\Executor\Transport\CodexCommand;
use BigHeads\Executor\Transport\CodexEvents;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Aplica os padrões da conversa sem alterar o contrato de saída do BigHeads. */
final class CodexConversationBackend implements ExecutionBackend
{
    private array $activity = [];

    public function __construct(
        private readonly array $preferences,
        private readonly ?ExecutionBackend $backend = null,
    ) {}

    /** @return list<array{kind: 'comment'|'execution'|'summary', text: string}> */
    public function activity(): array
    {
        return $this->activity;
    }

    public function run(
        PreparedCall $call,
        ExecutorConfig $config,
        ?callable $onEvent = null,
        ?callable $isCancelled = null,
    ): BackendResult {
        $this->activity = [];
        $options = $this->options();
        $pending = [];
        $observe = function (ExecutionEvent $event) use (&$pending, $onEvent): void {
            if (count($pending) < 100 && ($entry = $this->describe($event)) !== null) {
                $pending[] = $entry;
            }
            if ($onEvent !== null) {
                $onEvent($event);
            }
        };

        $backend = $this->backend ?? ($options === [] ? new CodexCli : null);
        $result = $backend !== null
            ? $backend->run($call, $config, $observe, $isCancelled)
            : $this->configured($call, $config, $options, new CodexEvents($call, $observe), $isCancelled);

        // Algumas versões do CLI repetem a resposta final em agent.message sem indicar a fase.
        $final = trim($result->rawResponse);
        $this->activity = array_values(array_filter($pending, static fn (array $entry) => $entry['text'] !== $final));

        return $result;
    }

    /** O modelo e seus níveis são conferidos em CodexSettings antes da reserva do turno. */
    private function options(): array
    {
        $tier = $this->preferences['serviceTier'] ?? null;
        $summary = $this->preferences['reasoningSummary'] ?? 'none';
        $options = [];
        if ($tier !== null) {
            if (! is_string($tier) || $tier === 'default' || ! preg_match('/\A[a-z0-9][a-z0-9_-]{0,39}\z/', $tier)) {
                throw new ConfigurationError('Nível de serviço do Codex inválido.');
            }
            $tier = $tier === 'fast' ? 'priority' : $tier;
            array_push($options, '-c', "service_tier='$tier'");
        }
        if ($summary !== 'none') {
            if (! in_array($summary, ['auto', 'concise', 'detailed'], true)) {
                throw new ConfigurationError('Modo de resumo do Codex inválido.');
            }
            array_push($options, '-c', "model_reasoning_summary='$summary'");
        }

        return $options;
    }

    private function visible(mixed $data): bool
    {
        return is_array($data) && ($data['visibility'] ?? 'public') === 'public' && ($data['private'] ?? false) === false;
    }

    /** Nunca projeta comandos, argumentos, resultados de ferramentas ou raciocínio bruto na conversa. */
    private function describe(ExecutionEvent $event): ?array
    {
        $data = $event->data;
        if (! $this->visible($data)) {
            return null;
        }
        if ($event->type === 'tool.completed' && ($this->preferences['showExecution'] ?? false) === true) {
            $text = match ($data['type'] ?? null) {
                'command_execution' => 'Execução de comando',
                'file_change' => 'Alteração de arquivos',
                'web_search' => 'Pesquisa na web',
                'mcp_tool_call' => 'Uso de ferramenta MCP',
                default => null,
            };

            return $text === null ? null : ['kind' => 'execution', 'text' => $text];
        }

        $kind = match ($event->type) {
            'agent.message' => ($this->preferences['showComments'] ?? false) === true
                && ($data['phase'] ?? 'commentary') === 'commentary' ? 'comment' : null,
            'reasoning.summary' => ($this->preferences['reasoningSummary'] ?? 'none') !== 'none' ? 'summary' : null,
            default => null,
        };
        $text = is_string($data['text'] ?? null) ? trim($data['text']) : '';
        if ($kind === null || $text === '' || strlen($text) > 8000 || ! mb_check_encoding($text, 'UTF-8')
            || json_validate($text) || preg_match('/^\x{feff}?\s*(?:\{|\[|\x60{3})|\{\s*"/u', $text)) {
            return null;
        }

        return compact('kind', 'text');
    }

    /** Transporte para opções ainda ausentes no ExecutorConfig. O BigHeads monta o comando e valida os eventos. */
    private function configured(
        PreparedCall $call,
        ExecutorConfig $config,
        array $options,
        CodexEvents $events,
        ?callable $isCancelled,
    ): BackendResult {
        if ($isCancelled !== null && $isCancelled()) {
            throw new ExecutionCancelledError('Execução cancelada antes de iniciar o Codex.');
        }
        $base = realpath($config->temporaryDirectory ?? sys_get_temp_dir());
        $directory = $base.DIRECTORY_SEPARATOR.'bigheads-call-'.bin2hex(random_bytes(16));
        if ($base === false || ! @mkdir($directory, 0700)) {
            throw new ExecutionError('Não foi possível criar o diretório temporário da chamada.');
        }

        try {
            // Evita que o Symfony acrescente ao subprocesso as variáveis do .env do Laravel.
            $env = getenv(null, true);
            $overrides = $config->environment;
            if (PHP_OS_FAMILY === 'Windows') {
                $env = array_change_key_case($env, CASE_UPPER);
                $overrides = array_change_key_case($overrides, CASE_UPPER);
            }
            $env = array_replace($env, $overrides);
            $args = CodexCommand::build($call, $config, $directory, $env);
            array_splice($args, 2, 0, $options);
            $env += array_fill_keys(array_keys($_ENV + getenv()), false);
            $exitCode = $this->invoke($call, $args, $env, $events, $isCancelled);
            $result = new BackendResult(
                rawResponse: $this->response($directory.'/response.json'),
                sessionId: $events->sessionId(),
                exitCode: $exitCode,
                usage: $events->usage(),
                temporaryDirectory: $config->keepTemporaryFiles ? $directory : null,
            );
        } finally {
            $files = $config->keepTemporaryFiles ? ['history.json'] : ['history.json', 'response.json', 'output-schema.json'];
            $clean = true;
            foreach ($files as $name) {
                $path = $directory.'/'.$name;
                if ((file_exists($path) || is_link($path)) && ! @unlink($path)) {
                    $clean = false;
                }
            }
            if (! $config->keepTemporaryFiles && ! @rmdir($directory)) {
                $clean = false;
            }
            if (! $clean && isset($result)) {
                throw new ExecutionError('Falha ao remover arquivos temporários da chamada concluída.');
            }
        }

        return $result;
    }

    private function invoke(PreparedCall $call, array $args, array $env, CodexEvents $events, ?callable $isCancelled): int
    {
        $pending = '';
        $stderr = '';
        try {
            $process = new Process($args, $call->workingDirectory, $env, $call->prompt, $call->timeoutSeconds);
            $process->disableOutput();
            $process->start(function (string $channel, string $chunk) use (&$pending, &$stderr, $events): void {
                if ($channel === Process::ERR) {
                    $stderr = substr($stderr.$chunk, -4096);

                    return;
                }
                $lines = explode("\n", $pending.$chunk);
                $pending = array_pop($lines);
                foreach ($lines as $line) {
                    $this->accept($events, $line);
                }
            });
            $events->emit('call.started', ['pid' => $process->getPid()]);
            while ($process->isRunning()) {
                if ($isCancelled !== null && $isCancelled()) {
                    throw new ExecutionCancelledError('Execução do Codex cancelada.');
                }
                $process->checkTimeout();
                usleep(25000);
            }
            $exitCode = $process->wait();
            if ($pending !== '') {
                $this->accept($events, $pending);
            }
            $events->confirm($exitCode, $stderr);

            return $exitCode;
        } catch (ProcessTimedOutException) {
            throw new ExecutionTimeoutError('Tempo limite de execução do Codex excedido.');
        } catch (ExceptionInterface) {
            throw new ExecutionError('Não foi possível executar o Codex CLI.');
        } finally {
            if (isset($process) && $process->isRunning()) {
                $process->stop(0);
            }
        }
    }

    /** O campo text de um item reasoning pode ser privado. Só aceitamos o resumo público identificado. */
    private function accept(CodexEvents $events, string $line): void
    {
        $events->accept($line);
        if (($this->preferences['reasoningSummary'] ?? 'none') === 'none') {
            return;
        }
        $event = json_decode($line, true);
        $type = $event['type'] ?? null;
        $item = $event['item'] ?? [];
        if (! $this->visible($event) || ! $this->visible($item)) {
            return;
        }
        if ($type === 'response.reasoning_summary_text.done' && is_string($event['text'] ?? null)) {
            $events->emit('reasoning.summary', ['text' => $event['text']]);
        } elseif ($type === 'item.completed' && ($item['type'] ?? null) === 'reasoning_summary' && is_string($item['text'] ?? null)) {
            $events->emit('reasoning.summary', ['text' => $item['text']]);
        } elseif ($type === 'item.completed' && ($item['type'] ?? null) === 'reasoning' && is_array($item['summary'] ?? null)) {
            foreach ($item['summary'] as $part) {
                if ($this->visible($part) && ($part['type'] ?? null) === 'summary_text' && is_string($part['text'] ?? null)) {
                    $events->emit('reasoning.summary', ['text' => $part['text']]);
                }
            }
        }
    }

    private function response(string $path): string
    {
        $stat = @lstat($path);
        if (! $stat || ($stat['mode'] & 0170000) !== 0100000 || $stat['nlink'] !== 1 || is_link($path)) {
            throw new ExecutionError('O Codex não forneceu um arquivo de resposta regular.');
        }
        $raw = @file_get_contents($path);
        if ($raw === false || ! mb_check_encoding($raw, 'UTF-8')) {
            throw new ExecutionError('A resposta do Codex deve estar em UTF-8.');
        }
        if (str_starts_with($raw, "\xef\xbb\xbf")) {
            $raw = substr($raw, 3);
        }
        if (! preg_match('/\S/u', $raw)) {
            throw new ExecutionError('O Codex devolveu uma resposta vazia.');
        }

        return $raw;
    }
}
