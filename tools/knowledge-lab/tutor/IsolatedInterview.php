<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Codex\Service\CodexSettings;
use App\Discovery\Service\BriefingReviewService;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\ExecutionBackend;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

require_once __DIR__.'/TutorCalls.php';
require_once __DIR__.'/../Interview.php';

/** Cada passo da suíte abre uma chamada efêmera na cópia do participante daquele turno. */
final readonly class IsolatedInterview
{
    public function __construct(
        private CodexSettings $settings,
        private TutorCalls $calls,
        private array $student,
        private array $melvin,
        private ?ExecutionBackend $backend = null,
    ) {
        if (($student['specialist'] ?? null) !== BriefingReviewService::SPECIALIST
            || ($melvin['specialist'] ?? null) !== 'mh-melvin-client-simulator') {
            throw new InvalidArgumentException('A suíte requer as cópias da Flora e do Melvin.');
        }
    }

    public function interview(): Interview
    {
        return new Interview($this->settings, training: $this);
    }

    /** A sessão não é reutilizada. A Flora recebe o histórico público e Melvin só entra com ficha controlada. */
    public function advance(array $state): array
    {
        $client = $state['next'] === 'client';
        if ($state['case'] !== 'iterativo' || ! in_array($state['next'], ['evidence', 'plan', 'check', 'discovery', 'client'], true)
            || ($client && ! isset($state['clientScript']))) {
            throw new LogicException('Passo fora da entrevista controlada.');
        }
        $snapshot = $client ? $this->melvin : $this->student;
        $copy = $this->calls->restore($snapshot);
        $workspace = sys_get_temp_dir().DIRECTORY_SEPARATOR.'mh-interview-'.bin2hex(random_bytes(12));
        if (! mkdir($workspace, 0700)) {
            throw new RuntimeException('Não foi possível criar a pasta da entrevista.');
        }
        try {
            $directory = realpath($workspace) ?: throw new RuntimeException('Pasta temporária indisponível.');
            $executor = SpecialistExecutor::forTraining($this->settings, $state['preferences'], $copy->catalog(), $directory, $this->backend);
            $state['continuation'] = null;
            $result = (new Exploration)->advance($state, $executor, $directory);
            if ($copy->revision() !== $snapshot['revision']) {
                throw new LogicException('A cópia da entrevista foi alterada.');
            }

            return $result;
        } finally {
            rmdir($workspace);
        }
    }
}
