<?php

declare(strict_types=1);

use App\Codex\Service\CodexSettings;
use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\FloraProbe;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TutorCalibration;
use MadHive\KnowledgeLab\TutorCalls;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/TutorCalibration.php';
require_once __DIR__.'/FloraProbe.php';
$app = require __DIR__.'/../../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $settings = $app->make(CodexSettings::class);
    $root = storage_path('app/private/knowledge-lab/tutor');
    $calls = new TutorCalls($settings, $root.'/catalogs');
    $action = $argv[1] ?? '';
    $restrictions = $action === 'flora-restricoes';
    $probe = $restrictions || in_array($action, ['flora', 'flora-continuar', 'flora-mostrar'], true);
    $controller = $probe ? new FloraProbe(new RunStore($root.'/flora'), $calls)
        : new TutorCalibration(new RunStore($root.'/calibration'), $calls);
    $action = match ($action) {
        'flora', 'flora-restricoes' => 'calibrar',
        'flora-continuar' => 'continuar',
        'flora-mostrar' => 'mostrar',
        default => $action,
    };
    $id = $argv[2] ?? null;
    if ($action === 'calibrar' && in_array($argc, [2, 4], true)) {
        $preferences = $settings->preferences();
        if ($argc === 4) {
            $preferences['model'] = $argv[2];
            $preferences['effort'] = $argv[3];
        }
        $id = $restrictions ? $controller->start($preferences, 'restricoes') : $controller->start($preferences);
        fwrite(STDERR, ($probe ? 'Exercício ' : 'Calibração ').$id.PHP_EOL);
        $action = 'continuar';
    } elseif (! (($action === 'mostrar' && in_array($argc, [3, 4], true)) || ($action === 'continuar' && $argc === 3))) {
        throw new InvalidArgumentException('Use calibrar|flora|flora-restricoes [modelo esforço], continuar|flora-continuar <id> ou mostrar|flora-mostrar <id> [prova].');
    }

    $result = $controller->show($id, $action === 'mostrar' ? ($argv[3] ?? null) : null);
    if ($action === 'continuar') {
        while ($result['next'] !== 'ended') {
            fwrite(STDERR, 'Prova '.$result['next'].PHP_EOL);
            $result = $controller->advance($id);
        }
    }
    echo json_encode(['id' => $id, ...$result], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
    exit(($result['status'] ?? '') === 'failed' || isset($result['blocked']) ? 2 : 0);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
