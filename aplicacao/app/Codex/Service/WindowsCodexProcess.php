<?php

declare(strict_types=1);

namespace App\Codex\Service;

use BigHeads\Executor\Exception\ExecutionCancelledError;
use BigHeads\Executor\Exception\ExecutionError;
use BigHeads\Executor\Exception\ExecutionTimeoutError;
use BigHeads\Executor\PreparedCall;
use BigHeads\Executor\Transport\CodexEvents;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/**
 * Mantém os argumentos do BigHeads intactos ao acrescentar opções do MadHive.
 * No Windows o Symfony reintroduz cmd.exe, que pode truncar instruções longas.
 * Descritores separados evitam bloqueios entre o envio do prompt e a leitura dos eventos.
 */
final class WindowsCodexProcess
{
    public function run(
        PreparedCall $call, array $args, array $env, string $directory, CodexEvents $events,
        callable $accept, ?callable $isCancelled,
    ): int {
        $stdin = $directory.'/prompt.txt';
        $stdout = $directory.'/events.jsonl';
        $stderr = $directory.'/stderr.log';
        if (! function_exists('proc_open') || @file_put_contents($stdin, $call->prompt) !== strlen($call->prompt)) {
            throw new ExecutionError('Não foi possível preparar a entrada do Codex.');
        }
        $process = @proc_open($args, [
            ['file', $stdin, 'rb'], ['file', $stdout, 'wb'], ['file', $stderr, 'wb'],
        ], $pipes, $call->workingDirectory, $env, ['bypass_shell' => true, 'suppress_errors' => true]);
        if (! is_resource($process)) {
            throw new ExecutionError('Não foi possível iniciar o Codex CLI.');
        }

        $reader = @fopen($stdout, 'rb');
        try {
            if (! $reader) {
                throw new ExecutionError('Não foi possível ler os eventos do Codex.');
            }
            $status = proc_get_status($process);
            $events->emit('call.started', ['pid' => $status['pid']]);
            $deadline = hrtime(true) + $call->timeoutSeconds * 1e9;
            $pending = '';
            while (true) {
                if ($isCancelled && $isCancelled()) {
                    throw new ExecutionCancelledError('Execução do Codex cancelada.');
                }
                if (hrtime(true) >= $deadline) {
                    throw new ExecutionTimeoutError('Tempo limite de execução do Codex excedido.');
                }
                if ($status['running']) {
                    $status = proc_get_status($process);
                }
                $chunk = fread($reader, 65536);
                if ($chunk === false) {
                    throw new ExecutionError('Falha ao ler os eventos do Codex.');
                }
                if ($chunk !== '') {
                    $lines = explode("\n", $pending.$chunk);
                    $pending = array_pop($lines);
                    foreach ($lines as $line) {
                        $accept($line);
                    }
                } elseif (! $status['running']) {
                    break;
                } else {
                    usleep(25000);
                    fseek($reader, 0, SEEK_CUR);
                }
            }
            if ($pending !== '') {
                $accept($pending);
            }
            $tail = (string) @file_get_contents($stderr, false, null, max(0, (int) @filesize($stderr) - 4096));
            $events->confirm($status['exitcode'], $tail);

            return $status['exitcode'];
        } finally {
            if ($reader) {
                fclose($reader);
            }
            $this->close($process);
        }
    }

    /** Timeout, cancelamento e falha do consumidor devem encerrar também os processos auxiliares. */
    private function close($process): void
    {
        $status = proc_get_status($process);
        if ($status['running']) {
            try {
                $kill = new Process([getenv('SystemRoot').'\\System32\\taskkill.exe', '/PID', (string) $status['pid'], '/T', '/F']);
                $kill->setTimeout(5)->disableOutput()->run();
            } catch (ExceptionInterface) {
                // Se o encerramento da árvore falhar, ainda podemos encerrar o processo principal.
            }
            if (proc_get_status($process)['running']) {
                @proc_terminate($process, 9);
            }
        }
        proc_close($process);
    }
}
