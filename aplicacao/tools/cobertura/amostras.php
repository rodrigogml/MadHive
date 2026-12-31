<?php

declare(strict_types=1);

use App\Project\Entity\Project;
use App\Project\Service\ProjectFilePreview;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

// A entrada privada chega pelo pipe. Só o tipo e o estado da resposta podem sair.
if (PHP_SAPI !== 'cli' || ! isset($argv[1])) {
    exit(1);
}

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$root = realpath($argv[1]);
if (! $root || ! is_dir($root)) {
    exit(1);
}
$preview = $app->make(ProjectFilePreview::class);

/** Confirma a primeira resposta utilizável sem enviar conteúdo ou nomes ao relatório. */
function probe(ProjectFilePreview $preview, string $root, array $sample): string
{
    [$path, $mode] = $sample;
    $parts = explode('/', $path);
    $name = array_pop($parts);
    $project = new Project;
    if ($parts !== []) {
        $folder = array_shift($parts);
        if (in_array($folder, ['', '.', '..'], true) || str_contains($folder, '\\')) {
            return 'inválido';
        }
        $root .= DIRECTORY_SEPARATOR.$folder;
    }
    $project->assignDirectory($root);
    $directory = implode('/', $parts);
    $options = ['paged' => true] + match ($mode) {
        'manual' => ['asText' => true],
        'hex' => ['asHex' => true],
        default => [],
    };
    $response = $preview->read($project, $directory, $name, $options);
    if (! $response->isSuccessful()) {
        return (string) $response->getStatusCode();
    }
    $file = $root.DIRECTORY_SEPARATOR.implode(DIRECTORY_SEPARATOR, [...$parts, $name]);
    if ($response instanceof BinaryFileResponse) {
        $bytes = @file_get_contents($response->getFile()->getPathname(), length: 4096);
        if (! is_string($bytes) || $bytes === '' || $bytes !== @file_get_contents($file, length: 4096)) {
            return 'divergência';
        }

        return match (explode('/', (string) $response->headers->get('Content-Type'))[0]) {
            'image' => 'image',
            'audio', 'video' => 'media',
            'font' => 'font',
            'application' => 'pdf',
            default => 'inválido',
        };
    }

    $value = $response->getData(true);
    $kind = $value['kind'] ?? '';
    if ($kind === 'binary') {
        $head = @file_get_contents($file, length: 4096);

        return is_string($head) && $value['bytes'] === bin2hex($head) ? 'binary' : 'divergência';
    }
    if ($kind === 'text' || $kind === 'markdown') {
        $length = $value['page']['end'] ?? filesize($file);
        $original = @file_get_contents($file, length: $length);
        $encoding = $value['encoding'] ?? 'utf-8';
        if ($encoding !== 'utf-8') {
            $original = mb_convert_encoding($original, 'UTF-8', $encoding);
        }
        if ($original !== $value['text'] || ($kind === 'markdown' && ! is_string($value['html']))) {
            return 'divergência';
        }

        return isset($value['page']) ? 'page' : $kind;
    }
    if (in_array($kind, ['sqlite', 'archive'], true) && is_array($value['entries']) && isset($value['total'])) {
        return $kind;
    }

    return $kind === 'spreadsheet' && is_array($value['rows']) && ! empty($value['sheets']) ? $kind : 'inválido';
}

foreach (json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR) as $sample) {
    try {
        $result = probe($preview, $root, $sample);
        if (in_array($result, ['413', '415'], true) && $sample[1] !== 'hex') {
            $result .= '/'.probe($preview, $root, [$sample[0], 'hex']);
        }
        echo $result, PHP_EOL;
    } catch (Throwable) {
        echo 'erro', PHP_EOL;
    }
}
