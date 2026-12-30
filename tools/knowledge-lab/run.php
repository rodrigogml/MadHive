<?php

declare(strict_types=1);

use App\Codex\Service\CodexSettings;
use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\BatchReview;
use MadHive\KnowledgeLab\CardTrial;
use MadHive\KnowledgeLab\CoverageTriage;
use MadHive\KnowledgeLab\Diversity;
use MadHive\KnowledgeLab\Exploration;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\Investigation;
use MadHive\KnowledgeLab\ReplanningTrial;
use MadHive\KnowledgeLab\Replay;
use MadHive\KnowledgeLab\RoundSchedule;
use MadHive\KnowledgeLab\RunStore;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/Interview.php';
require_once __DIR__.'/RunStore.php';
require_once __DIR__.'/BatchReview.php';
require_once __DIR__.'/CoverageTriage.php';
require_once __DIR__.'/Replay.php';

$app = require __DIR__.'/../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $settings = $app->make(CodexSettings::class);
    $lab = new Interview($settings);
    $store = new RunStore(storage_path('app/private/knowledge-lab'));
    $action = $argv[1] ?? '';
    $id = $argv[2] ?? '';
    if ($action === 'investigar' && $argc === 3 && $id === 'estoque') {
        $root = __DIR__.'/fixtures/investigation/';
        $route = Investigation::load($root.'route.json', $root.'inventory.json');
        $report = [];
        foreach (json_decode(file_get_contents($root.'cases.json'), true, flags: JSON_THROW_ON_ERROR) as $example) {
            $selection = $route->resolve($example['stage'], $example['facts'], $example['answers']);
            $report[] = ['name' => $example['name'], 'stage' => $example['stage'], 'selection' => $selection];
        }
    } elseif ($action === 'cartao' && in_array($argc, [3, 4], true)) {
        $state = CardTrial::start($id, $argv[3] ?? 'vigente', $settings->preferences());
        $id = $store->create($state);
    } elseif ($action === 'confrontar' && $argc === 4) {
        $report = CardTrial::compare($store->read($id), $store->read($argv[3]));
    } elseif ($action === 'parear' && $argc === 3) {
        $report = [];
        foreach (ReplanningTrial::pair($store->read($id)) as $variant => $opening) {
            $report[$variant] = ['id' => $store->create($opening)] + $lab->report($opening);
        }
    } elseif ($action === 'replanejar' && $argc === 4) {
        $state = ReplanningTrial::start($id, $argv[3], $settings->preferences());
        $id = $store->create($state);
    } elseif ($action === 'repetir' && $argc === 3) {
        $state = Replay::from($store->read($id), $lab->start());
        $id = $store->create($state);
    } elseif ($action === 'continuidade' && ($argc === 4 || ($argc === 5 && $argv[4] === 'restrito'))) {
        $state = Replay::continuity($id, $argv[3], $settings->preferences(), restricted: $argc === 5);
        $id = $store->create($state);
    } elseif ($action === 'rodada' && $argc <= 4 && ctype_digit($id) && in_array($argv[3] ?? 'iterativo', ['livre', 'progressivo', 'iterativo'], true)) {
        $seeds = Diversity::seeds((int) $id);
        $preferences = $settings->preferences();
        $report = [];
        foreach ($seeds as $index => $seed) {
            $state = (new Exploration)->start($preferences, 10, $seed, ($argv[3] ?? '') === 'progressivo', ($argv[3] ?? 'iterativo') === 'iterativo');
            $report[chr(65 + $index)] = ['id' => $store->create($state)] + $lab->report($state);
        }
    } elseif ($action === 'observacoes' && $argc <= 3) {
        $report = $store->observations($argv[2] ?? null);
    } elseif ($action === 'triar' && $argc >= 4 && ctype_digit($argv[3])) {
        $report = (new CoverageTriage($store, $settings))->review($id, (int) $argv[3], array_slice($argv, 4));
    } elseif ($action === 'comparar') {
        $report = (new BatchReview($store, $settings))->compare(array_slice($argv, 2));
    } elseif ($action === 'iniciar' && ($argc <= 3 || ($argc === 4 && in_array($id, ['livre', 'progressivo'], true) && ctype_digit($argv[3])))) {
        $state = $lab->start($argv[2] ?? 'iterativo', limit: (int) ($argv[3] ?? 10));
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
        throw new InvalidArgumentException('Use investigar estoque, iniciar [iterativo | progressivo|livre [limite] | caso], cartao <caso> [vigente|candidata|revisada], confrontar <id-vigente> <id-candidata>, replanejar <caso> <vigente|candidata>, parear <id>, repetir <id>, continuidade <calculadora|fixo|retomada> <vigente|candidata> [restrito], rodada <2-5> [iterativo|progressivo|livre], mostrar <id>, observacoes [<id>], triar <id> <fala> [<cartao> ...], avancar|retomar|avaliar|parecer|encerrar <id> <passo> ou comparar <id1> <id2> [<id3> <id4> <id5>].');
    }

    echo json_encode($report ?? (['id' => $id] + $lab->report($state)),
        JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
