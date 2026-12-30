<?php

declare(strict_types=1);

use App\Codex\Service\CodexSettings;
use Illuminate\Contracts\Console\Kernel;
use MadHive\KnowledgeLab\FloraGrader;
use MadHive\KnowledgeLab\FloraLesson;
use MadHive\KnowledgeLab\FloraRevision;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../../../aplicacao/vendor/autoload.php';
require_once __DIR__.'/FloraGrader.php';
require_once __DIR__.'/FloraRevision.php';
$app = require __DIR__.'/../../../aplicacao/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

try {
    $lab = new FloraLesson($app->make(CodexSettings::class), storage_path('app/private/knowledge-lab/tutor'));
    $action = $argv[1] ?? '';
    $id = $argv[2] ?? '';
    $key = $argv[3] ?? null;
    $output = match ([$action, $argc]) {
        ['iniciar', 3] => ['id' => $lab->start($id)],
        ['mostrar', 3] => $lab->report($id),
        ['mostrar', 4] => (static function () use ($lab, $id, $key): array {
            $lesson = $lab->lessons->read($id);

            return $lab->sample($lesson, $key) + ['abel' => $lab->judgments->read($lesson['judgments'][$key])];
        })(),
        ['diagnosticar', 4] => ['diagnosis' => (new FloraRevision($lab))->diagnose($id, $key)],
        ['revisar', 3] => ['candidate' => (new FloraRevision($lab))->revise($id)],
        ['preparar', 3] => ['id' => (new FloraRevision($lab))->prepare($id)],
        ['continuar', 3], ['continuar', 4] => (static function () use ($lab, $id, $key): array {
            $grader = new FloraGrader($lab);
            $slots = $key === null ? array_keys($lab->report($id)['waiting']) : [$key];
            $errors = [];
            foreach ($slots as $slot) {
                fwrite(STDERR, "Exercício {$slot}".PHP_EOL);
                try {
                    $lab->execute($id, $slot);
                    $grader->assess($id, $slot);
                } catch (Throwable $error) {
                    $errors[$slot] = $error->getMessage();
                    fwrite(STDERR, $errors[$slot].PHP_EOL);
                }
            }

            return $lab->report($id) + ['errors' => $errors];
        })(),
        default => throw new InvalidArgumentException('Use iniciar <prova>, mostrar|continuar <aula> [caso.n], diagnosticar <aula> <critério>, revisar <diagnóstico> ou preparar <candidata>.'),
    };
    echo json_encode($output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR).PHP_EOL;
    exit(! empty($output['errors']) ? 1 : (isset($output['status']) && $output['status'] !== 'passed' ? 2 : 0));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage().PHP_EOL);
    exit(1);
}
