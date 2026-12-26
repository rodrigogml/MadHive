<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Briefing\Service\BriefingProposal;
use App\Briefing\Service\CalculatorBriefing;
use App\Briefing\Service\DiscoveryRepertoire;
use App\Codex\Service\CodexConversationBackend;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use Composer\InstalledVersions;
use RuntimeException;

final class DiscoveryFactory
{
    private ?CodexConversationBackend $conversation = null;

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
        $executable = $this->settings->executable($preferences);
        if ($executable === null) {
            throw new RuntimeException('A instalação selecionada do Codex está indisponível.');
        }
        $this->conversation = new CodexConversationBackend($preferences, $this->backend);

        if ($specialist === BriefingReviewService::SPECIALIST) {
            $config = new ExecutorConfig(
                catalogPaths: [base_path('../specialists')],
                supportedBlockTypes: ['text', 'question'],
                executable: $executable, model: $preferences['model'], reasoningEffort: $preferences['effort'],
                timeoutSeconds: $preferences['timeout'], sandbox: 'read-only', skipGitRepoCheck: true,
            );

            return new BriefingReviewService(
                new BigHeadsExecutor($config, $this->conversation), $briefing, $this->repertoire, $this->proposal, $workspace,
            );
        }

        return new DiscoveryService(
            $catalog, $workspace, simulate: false, executable: $executable,
            model: $preferences['model'], effort: $preferences['effort'], timeout: $preferences['timeout'],
            backend: $this->conversation,
        );
    }

    /** Somente a atividade pública do turno atual, conforme as preferências da entrevista. */
    public function activity(): array
    {
        return $this->conversation?->activity() ?? [];
    }
}
