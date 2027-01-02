<?php

declare(strict_types=1);

use App\Codex\Service\CodexSettings;
use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\Diversity;
use MadHive\KnowledgeLab\Exploration;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\ReplanningTrial;
use MadHive\KnowledgeLab\RoundSchedule;
use MadHive\KnowledgeLab\RunStore;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/Interview.php';
require_once __DIR__.'/RunStore.php';

$app = require __DIR__.'/../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $settings = $app->make(CodexSettings::class);
    $lab = new Interview($settings);
    $store = new RunStore(storage_path('app/private/knowledge-lab'));
    $action = $argv[1] ?? '';
    $id = $argv[2] ?? '';
    if ($action === 'replanejar' && $argc === 4) {
        $state = ReplanningTrial::start($id, $argv[3], $settings->preferences());
        $id = $store->create($state);
    } elseif ($action === 'rodada' && $argc === 3 && ctype_digit($id)) {
        $seeds = Diversity::seeds((int) $id);
        $preferences = $settings->preferences();
        $report = [];
        foreach ($seeds as $index => $seed) {
            $state = (new Exploration)->start($preferences, $seed);
            $report[chr(65 + $index)] = ['id' => $store->create($state)] + $lab->report($state);
        }
    } elseif ($action === 'observacoes' && $argc <= 3) {
        $report = $store->observations($argv[2] ?? null);
    } elseif ($action === 'iniciar' && $argc === 2) {
        $state = $lab->start();
        $id = $store->create($state);
    } elseif ($action === 'mostrar' && $argc === 3) {
        $state = $store->read($id);
    } elseif ($argc === 4 && ctype_digit($argv[3]) && in_array($action, ['avancar', 'retomar', 'avaliar', 'parecer', 'encerrar'], true)) {
        $state = $store->update($id, (int) $argv[3], match ($action) {
            'avancar' => $lab->advance(...),
            'retomar' => RoundSchedule::resume(...),
            'avaliar' => $lab->assess(...),
            'parecer' => $lab->review(...),
            'encerrar' => $lab->stop(...),
        });
    } else {
        throw new InvalidArgumentException('Use iniciar, replanejar <caso> <vigente|candidata>, rodada <2-5>, mostrar <id>, observacoes [<id>] ou avancar|retomar|avaliar|parecer|encerrar <id> <passo>.');
    }

    echo json_encode($report ?? (['id' => $id] + $lab->report($state)),
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
