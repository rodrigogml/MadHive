<?php

declare(strict_types=1);

use App\Codex\Service\CodexSettings;
use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\FloraTraining;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TrainingAttempt;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/Interview.php';
require_once __DIR__.'/FloraTraining.php';

$app = require __DIR__.'/../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $action = $argv[1] ?? '';
    $id = $argv[2] ?? '';
    $slot = $argv[3] ?? '';
    $store = new RunStore(storage_path('app/private/knowledge-lab/training'));
    if ($action !== 'historico') {
        $settings = $app->make(CodexSettings::class);
        $suite = FloraTraining::suite();
        $training = new TrainingAttempt($store, $suite, FloraTraining::revision());
    }
    $result = match ([$action, $argc]) {
        ['historico', 3], ['historico', 4] => TrainingAttempt::history($store, $id, $argv[3] ?? null),
        ['metas', 2] => $suite->targets(),
        ['iniciar', 2], ['iniciar', 3] => $training->report($training->start($settings->preferences(), $argv[2] ?? 'candidata')),
        ['revalidar', 3] => $training->report($training->regression($settings->preferences(), $argv[2])),
        ['mostrar', 3] => $training->report($id),
        ['mostrar', 4] => $training->inspect($id, $slot),
        ['briefing', 4] => $training->briefing($id, $slot),
        ['executar', 4] => $training->execute($id, $slot, new Interview($settings)),
        ['avaliar', 4] => $training->review($id, $slot, json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR)),
        ['propor', 3] => $training->proposal($id),
        ['conferir', 2] => (static function () use ($suite): array {
            $suite->assertPreserves(json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR));

            return ['preserved' => true, 'revision' => $suite->manifest['revision']];
        })(),
        default => throw new InvalidArgumentException('Use metas, iniciar [vigente|candidata], revalidar <vigente|candidata>, mostrar|historico <id> [caso.n], briefing <id> <caso.n>, executar|avaliar <id> <caso.n>, conferir ou propor <id>.'),
    };
    if ($action === 'propor') {
        $result['objectives'] = (object) $result['objectives'];
        foreach ($result['cases'] as $key => $case) {
            $result['cases'][$key]['goals'] = (object) $case['goals'];
        }
    }
    echo json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
