<?php

declare(strict_types=1);

namespace App\Codex\Service;

use App\Discovery\Service\BriefingReviewService;
use App\Knowledge\Service\HexaService;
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
use stdClass;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/** Aplica os padrões da conversa à chamada do CLI. O BigHeads valida a saída pelo contrato original. */
final class CodexConversationBackend implements ExecutionBackend
{
    private array $activity = [];

    public function __construct(
        private readonly array $preferences,
        private readonly ?ExecutionBackend $backend = null,
        private readonly bool $training = false,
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
            if ($this->training && str_starts_with($event->type, 'tool.')) {
                throw new ExecutionError('Uso de ferramenta durante o treinamento isolado.');
            }
            if (count($pending) < 100 && ($entry = $this->describe($event)) !== null) {
                $pending[] = $entry;
            }
            if ($onEvent !== null) {
                $onEvent($event);
            }
        };

        $schema = $this->schemaForWork($call);
        $backend = $this->backend ?? ($options === [] && $schema === null ? new CodexCli : null);
        $result = $backend !== null
            ? $backend->run($call, $config, $observe, $isCancelled)
            : $this->configured($call, $config, $options, new CodexEvents($call, $observe), $isCancelled, $schema);

        // Algumas versões do CLI repetem a resposta final em agent.message sem indicar a fase.
        $final = trim($result->rawResponse);
        $this->activity = array_values(array_filter($pending, static fn (array $entry) => $entry['text'] !== $final));

        return $result;
    }

    /** Restringe a cópia para o CLI ao trabalho atual, preservando os blocos e o contrato original do BigHeads. */
    private function schemaForWork(PreparedCall $call): ?stdClass
    {
        $allowed = null;
        if ($call->specialistId === HexaService::SPECIALIST && $call->workId === HexaService::WORK) {
            // Só uma revisão na entrada atual autoriza a Hexa a propor uma mudança.
            $input = $call->request->inputs();
            if (isset($input->focus, $input->revision, $input->resources)) {
                return null;
            }
            $allowed = static fn ($branch) => ($branch->properties->outcome->const ?? null) !== 'change_proposed';
        } elseif ($call->specialistId === BriefingReviewService::SPECIALIST) {
            $internal = [
                'extract-briefing-evidence' => 'evidence_extracted',
                'plan-briefing-round' => 'round_planned',
            ];
            $allowed = match (true) {
                isset($internal[$call->workId]) => static fn ($branch) => ($branch->properties->status->const ?? null) === 'failed'
                    || (($branch->properties->status->const ?? null) === 'completed'
                        && ($branch->properties->outcome->const ?? null) === $internal[$call->workId]),
                $call->workId === 'discovery-briefing' => static fn ($branch) => ! in_array($branch->properties->outcome->const ?? null, $internal, true),
                default => null,
            };
        }
        if ($allowed === null) {
            return null;
        }

        $schema = $call->outputSchema();
        $branches = $schema->properties->result->anyOf ?? null;
        $selected = is_array($branches) ? array_filter($branches, $allowed) : [];
        if (! array_any($selected, static fn ($branch) => ($branch->properties->status->const ?? null) === 'completed')) {
            throw new ConfigurationError("O contrato não oferece uma conclusão para o trabalho {$call->workId}.");
        }
        $schema->properties->result->anyOf = array_values($selected);

        return $schema;
    }

    /** O modelo e seus níveis são conferidos em CodexSettings antes da reserva do turno. */
    private function options(): array
    {
        $tier = $this->preferences['serviceTier'] ?? null;
        $summary = $this->preferences['reasoningSummary'] ?? 'none';
        $options = $this->training ? $this->trainingOptions() : [];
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

    /**
     * O sandbox de leitura ainda permitiria consultar arquivos privados pelo shell.
     * Mantém a autenticação do CLI, mas exclui configurações, integrações e contexto de outras sessões.
     */
    private function trainingOptions(): array
    {
        $options = [
            '--ephemeral', '--ignore-user-config', '--ignore-rules', '--strict-config',
            '--no-read-memories', '--no-subagents', '--web-search', 'disabled',
            '-c', "approval_policy='never'", '-c', 'mcp_servers={}',
            '-c', 'project_root_markers=[]', '-c', 'project_doc_max_bytes=0',
            '-c', 'skills.include_instructions=false',
        ];
        foreach ([
            'shell_tool', 'unified_exec', 'shell_snapshot', 'view_image', 'image_generation',
            'apps', 'plugins', 'hooks', 'browser_use', 'computer_use', 'code_mode', 'multi_agent_v2',
            'skill_mcp_dependency_install', 'tool_suggest', 'sleep_tool', 'goals',
        ] as $feature) {
            array_push($options, '--disable', $feature);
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
        ?stdClass $schema,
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
            if ($schema !== null) {
                $index = array_search('--output-schema', $args, true);
                $path = $directory.DIRECTORY_SEPARATOR.'output-schema.json';
                $json = json_encode($schema, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                if ($index === false || ($args[$index + 1] ?? null) !== $path || @file_put_contents($path, $json) !== strlen($json)) {
                    throw new ExecutionError('Não foi possível preparar o contrato de saída do trabalho.');
                }
            }
            array_splice($args, 2, 0, $options);
            if (PHP_OS_FAMILY === 'Windows') {
                $exitCode = (new WindowsCodexProcess)->run(
                    $call, $args, $env, $directory, $events, fn (string $line) => $this->accept($events, $line), $isCancelled,
                );
            } else {
                $env += array_fill_keys(array_keys($_ENV + getenv()), false);
                $exitCode = $this->invoke($call, $args, $env, $events, $isCancelled);
            }
            $result = new BackendResult(
                rawResponse: $this->response($directory.'/response.json'),
                sessionId: $events->sessionId(),
                exitCode: $exitCode,
                usage: $events->usage(),
                temporaryDirectory: $config->keepTemporaryFiles ? $directory : null,
            );
        } finally {
            $files = ['history.json', 'prompt.txt', 'events.jsonl', 'stderr.log'];
            if (! $config->keepTemporaryFiles) {
                array_push($files, 'response.json', 'output-schema.json');
            }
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
        $summary = ($this->preferences['reasoningSummary'] ?? 'none') !== 'none';
        if (! $this->training && ! $summary) {
            return;
        }
        $event = json_decode($line, true);
        $type = $event['type'] ?? null;
        $item = $event['item'] ?? [];
        // O CLI pode introduzir ferramentas ainda não reconhecidas pelo BigHeads.
        if ($this->training && is_string($type) && str_starts_with($type, 'item.')
            && ! in_array($item['type'] ?? null, ['agent_message', 'reasoning', 'reasoning_summary'], true)) {
            throw new ExecutionError('O treinamento recebeu uma atividade não permitida do Codex.');
        }
        if (! $summary || ! $this->visible($event) || ! $this->visible($item)) {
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
