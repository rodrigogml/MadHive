<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\RunStore;
use MadHive\KnowledgeLab\TrainingAttempt;
use MadHive\KnowledgeLab\TrainingReport;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/../TrainingAttempt.php';
require_once __DIR__.'/TrainingReport.php';

$app = require __DIR__.'/../../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $store = new RunStore(storage_path('app/private/knowledge-lab/training'));
    $reports = TrainingReport::compare(
        array_slice($argv, 1),
        static fn (string $id, ?string $slot) => TrainingAttempt::history($store, $id, $slot),
        static fn (string $id) => $store->read($id)['suite'],
    );
    echo json_encode($reports, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT).PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
