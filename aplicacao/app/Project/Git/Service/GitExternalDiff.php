<?php

declare(strict_types=1);

namespace App\Project\Git\Service;

use App\Project\Git\Exception\GitReadException;
use Symfony\Component\Process\Exception\ExceptionInterface;
use Symfony\Component\Process\Process;

/** Executa o comparador unificado autorizado pelo administrador sobre duas cópias temporárias de texto. */
final class GitExternalDiff
{
    /** @throws GitReadException Se o programa não estiver autorizado, exceder os limites ou não produzir uma comparação utilizável. */
    public function compare(array $pair, string $project): string
    {
        $path = config('madhive.git.diff');
        if (! is_string($path) || ! preg_match('~\A(?:[a-zA-Z]:[\\\\/]|/)~', $path)
            || ! ($tool = realpath($path)) || ! is_file($tool) || ! is_executable($tool)
            || (PHP_OS_FAMILY === 'Windows' && ! str_ends_with(strtolower($tool), '.exe'))
            || str_starts_with($tool, $project.DIRECTORY_SEPARATOR)) {
            throw new GitReadException('Comparador externo indisponível. Confira a configuração do servidor.');
        }
        if (! isset($pair['before']['text'], $pair['after']['text'])) {
            throw new GitReadException('Selecione duas versões de texto disponíveis.');
        }
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'madhive-diff-'.bin2hex(random_bytes(16));
        if (! @mkdir($directory, 0700)) {
            throw new GitReadException('Não foi possível criar as cópias para comparação.');
        }
        try {
            foreach (['before', 'after'] as $side) {
                $contents = $pair[$side]['text'];
                if (@file_put_contents($directory.DIRECTORY_SEPARATOR.$side, $contents) !== strlen($contents)) {
                    throw new GitReadException('Não foi possível copiar as versões.');
                }
            }
            $environment = [];
            foreach (array_keys(getenv() + $_ENV + $_SERVER) as $name) {
                if (! in_array(strtoupper((string) $name), ['SYSTEMROOT', 'WINDIR', 'PATH', 'TEMP', 'TMP'], true)) {
                    $environment[$name] = false;
                }
            }
            $process = new Process([$tool, '-u', 'before', 'after'], $directory, $environment, timeout: 8);
            $bytes = 0;
            $code = $process->run(static function (string $type, string $chunk) use (&$bytes, $process): void {
                $bytes += strlen($chunk);
                if ($bytes > 4194304) {
                    $process->stop(0);
                    throw new GitReadException('A resposta do comparador excede 4 MiB.');
                }
            });
            if (! in_array($code, [0, 1], true) || ($code === 1 && $process->getOutput() === '')) {
                throw new GitReadException('O comparador não retornou uma diferença unificada.');
            }

            return $process->getOutput();
        } catch (ExceptionInterface) {
            throw new GitReadException('O comparador externo falhou ou excedeu o tempo disponível.');
        } finally {
            @unlink($directory.DIRECTORY_SEPARATOR.'before');
            @unlink($directory.DIRECTORY_SEPARATOR.'after');
            @rmdir($directory);
        }
    }
}
