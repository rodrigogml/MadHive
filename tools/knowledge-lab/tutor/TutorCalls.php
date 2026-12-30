<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Codex\Service\CodexSettings;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\SpecialistCatalog;
use LogicException;
use RuntimeException;
use UnexpectedValueException;

require_once __DIR__.'/TrainingCatalog.php';

/** Cada observação usa uma chamada nova, sem sessão, permissões ou contexto do outro participante. */
final readonly class TutorCalls
{
    public const ID = 'mh-abel-tutor';

    public const OUTCOMES = [
        'design-tests' => 'tests_designed',
        'assess-run' => 'run_assessed',
        'revise-instructions' => 'instructions_revised',
    ];

    public function __construct(
        private CodexSettings $settings,
        private string $privateRoot,
        private ?ExecutionBackend $backend = null,
    ) {}

    public function snapshot(string $specialist): array
    {
        $package = (new SpecialistCatalog(base_path('../specialists')))->getSpecialist($specialist);
        $copy = TrainingCatalog::create($this->privateRoot, $package->directory);

        return self::identify($copy, $specialist);
    }

    public static function identify(TrainingCatalog $copy, string $specialist): array
    {
        return ['specialist' => $specialist, 'id' => $copy->id(), 'revision' => $copy->revision()];
    }

    public function restore(array $snapshot): TrainingCatalog
    {
        $copy = TrainingCatalog::resume($this->privateRoot, $snapshot['id'], $snapshot['revision']);
        (new SpecialistCatalog($copy->catalog()))->getSpecialist($snapshot['specialist']);

        return $copy;
    }

    /** O diagnóstico é generalizado pelo controlador da aula, sem a ficha de correção ou o caso reservado. */
    public function candidate(array $tutor, array $student, array $preferences, string $diagnosis): array
    {
        if ($tutor['specialist'] !== self::ID || $student['specialist'] === self::ID || trim($diagnosis) === '') {
            throw new LogicException('A revisão exige o Tutor, outro participante e uma falha identificada.');
        }
        $source = $this->restore($student);
        $input = [
            'revision' => $source->revision(), 'instructions' => $source->instructions(), 'diagnosis' => $diagnosis,
        ];
        $run = $this->call($tutor, $preferences, 'revise-instructions', $input);
        $edit = self::check('revise-instructions', $input, $run['response']);
        $copy = $source->revise($edit['revision'], $edit['before'], $edit['after']);

        return [
            'source' => $student, 'candidate' => self::identify($copy, $student['specialist']),
            'run' => $run, 'status' => 'untested',
        ];
    }

    public function call(array $snapshot, array $preferences, string $work, array $input): array
    {
        $copy = $this->restore($snapshot);
        $workspace = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh-lesson-'.bin2hex(random_bytes(12));
        if (! mkdir($workspace, 0700)) {
            throw new RuntimeException('Não foi possível preparar a pasta isolada.');
        }

        try {
            $executor = SpecialistExecutor::forTraining($this->settings, $preferences, $copy->catalog(), $workspace, $this->backend);
            $result = $executor->run(new ExecutionRequest(
                workId: $work, specialistId: $snapshot['specialist'], workingDirectory: $workspace, inputs: $input,
            ));
            if ($snapshot['revision'] !== $copy->revision()) {
                throw new LogicException('A cópia mudou durante o exercício.');
            }

            return [
                'work' => $work, 'callId' => $result->callId, 'executionId' => $result->executionId,
                'model' => $result->model, 'effort' => $result->reasoningEffort,
                'response' => json_decode($result->rawResponse, true, flags: JSON_THROW_ON_ERROR),
            ];
        } finally {
            // O diretório nasce vazio e nenhuma ferramenta de gravação é fornecida.
            rmdir($workspace);
        }
    }

    /** Os schemas do BigHeads cobrem a forma. Esta verificação liga a evidência à entrega julgada. */
    public static function check(string $work, array $input, array $response): array
    {
        $reply = $response['result'] ?? [];
        if (! isset(self::OUTCOMES[$work]) || ($reply['status'] ?? null) !== 'completed'
            || ($reply['outcome'] ?? null) !== self::OUTCOMES[$work] || ! is_array($reply['outputs'] ?? null)) {
            throw new UnexpectedValueException('O Abel não concluiu o trabalho solicitado.');
        }
        $output = $reply['outputs'];
        if ($work === 'assess-run') {
            $compatible = match ($output['verdict'] ?? null) {
                'pass' => ['none'],
                'fail' => ['performance', 'knowledge', 'selection', 'simulation', 'unknown'],
                'inconclusive' => ['unknown'],
                default => [],
            };
            if (! in_array($output['cause'] ?? null, $compatible, true)
                || trim($output['quote'] ?? '') === '' || ! str_contains($input['delivery'], $output['quote'])) {
                throw new UnexpectedValueException('Parecer incompatível ou sem evidência literal da entrega.');
            }
        } elseif ($work === 'design-tests') {
            $types = array_column($output['tests'] ?? [], 'kind');
            sort($types);
            if ($types !== ['control', 'positive', 'transfer']) {
                throw new UnexpectedValueException('As provas precisam de positivo, controle e transferência.');
            }
            $seen = [];
            foreach ($output['tests'] as $test) {
                $public = json_decode($test['input'], false, flags: JSON_THROW_ON_ERROR);
                if (! is_object($public) || in_array($public, $seen)) {
                    throw new UnexpectedValueException('Cada estímulo deve ser um objeto JSON distinto.');
                }
                $seen[] = $public;
            }
        } elseif (($output['revision'] ?? null) !== $input['revision'] || trim($output['before'] ?? '') === ''
            || trim($output['after'] ?? '') === '' || $output['before'] === $output['after']
            || strpos($input['instructions'], $output['before']) === false
            || strpos($input['instructions'], $output['before']) !== strrpos($input['instructions'], $output['before'])) {
            throw new UnexpectedValueException('A edição precisa corresponder a um trecho único da revisão fornecida.');
        }

        return $output;
    }
}
