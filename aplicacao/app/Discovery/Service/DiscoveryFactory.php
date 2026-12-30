<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Briefing\Service\BriefingProposal;
use App\Briefing\Service\CalculatorBriefing;
use App\Briefing\Service\DiscoveryRepertoire;
use App\Codex\Service\CodexConversationBackend;
use App\Codex\Service\CodexSettings;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\ExecutionBackend;
use Composer\InstalledVersions;
use RuntimeException;

final class DiscoveryFactory
{
    private DiscoveryService|BriefingReviewService|null $conversation = null;

    public function __construct(
        private CodexSettings $settings,
        private DiscoveryRepertoire $repertoire,
        private BriefingProposal $proposal,
        private ?ExecutionBackend $backend = null,
    ) {}

    /** A execução segue o transporte reservado no servidor e as opções do primeiro turno. */
    public function forTurn(
        string $transport,
        ?string $snapshot,
        string $specialist,
        CalculatorBriefing $briefing,
    ): DiscoveryService|BriefingReviewService {
        $this->conversation = null;
        $catalog = InstalledVersions::getInstallPath('bigheads/executor');
        $workspace = config('madhive.calculator_workspace') ?: config('madhive.workspace');
        if ($transport === 'simulated' && $specialist === DiscoveryService::SPECIALIST) {
            return new DiscoveryService($catalog, $workspace);
        }
        if ($transport !== 'codex' || $snapshot === null
            || ! in_array($specialist, [DiscoveryService::SPECIALIST, BriefingReviewService::SPECIALIST], true)) {
            throw new RuntimeException('Turno sem configuração confiável.');
        }

        $preferences = json_decode($snapshot, true, flags: JSON_THROW_ON_ERROR);
        if ($specialist === BriefingReviewService::SPECIALIST) {
            return $this->conversation = new BriefingReviewService(
                SpecialistExecutor::forConversation($this->settings, $preferences, $this->backend),
                $briefing, $this->repertoire, $this->proposal, $workspace,
            );
        }

        $executable = $this->settings->executable($preferences)
            ?? throw new RuntimeException('A instalação selecionada do Codex está indisponível.');

        return $this->conversation = new DiscoveryService(
            $catalog, $workspace, simulate: false, executable: $executable,
            model: $preferences['model'], effort: $preferences['effort'], timeout: $preferences['timeout'],
            backend: new CodexConversationBackend($preferences, $this->backend),
        );
    }

    /** Somente a atividade pública do turno atual, conforme as preferências da entrevista. */
    public function activity(): array
    {
        return $this->conversation?->activity() ?? [];
    }
}
