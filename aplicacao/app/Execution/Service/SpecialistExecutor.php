<?php

declare(strict_types=1);

namespace App\Execution\Service;

use App\Codex\Service\CodexConversationBackend;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\ExecutionResult;
use BigHeads\Executor\ExecutorConfig;

/** Único ponto de criação, execução e retomada do BigHeads. Cada instância serve um turno. */
final readonly class SpecialistExecutor
{
    private BigHeadsExecutor $executor;

    public function __construct(
        string $catalog,
        private ?ExecutionBackend $backend = null,
        ?string $executable = null,
        ?string $model = null,
        ?string $effort = null,
        int $timeout = 120,
        array $instructions = [],
        array $blocks = ['text', 'question'],
        private ?string $trainingWorkspace = null,
    ) {
        $this->executor = new BigHeadsExecutor(new ExecutorConfig(
            catalogPaths: [$catalog], supportedBlockTypes: $blocks,
            executable: $executable ?? (PHP_OS_FAMILY === 'Windows' ? 'codex.exe' : 'codex'),
            model: $model, reasoningEffort: $effort, timeoutSeconds: $timeout,
            sandbox: 'read-only', skipGitRepoCheck: true, developerInstructions: $instructions,
        ), $backend);
    }

    /** A instalação é revalidada, mas o modelo e as opções são os da reserva original. */
    public static function forConversation(
        CodexSettings $settings, array $preferences, ?ExecutionBackend $backend = null,
    ): self {
        return self::configured($settings, $preferences, $backend);
    }

    /**
     * Prepara uma chamada nova com a cópia do participante e a entrada pública do trabalho.
     * O laboratório fornece uma pasta de trabalho própria, separada do catálogo e dos gabaritos.
     *
     * @throws ConfigurationError Se as pastas, preferências ou instalação forem inválidas.
     */
    public static function forTraining(
        CodexSettings $settings, array $preferences, string $catalog, string $workspace, ?ExecutionBackend $backend = null,
    ): self {
        $root = is_dir($catalog) && ! is_link($catalog) ? realpath($catalog) : false;
        $directory = is_dir($workspace) && ! is_link($workspace) ? realpath($workspace) : false;
        if (! $root || ! $directory || $root === $directory || file_exists($directory.'/.codex')) {
            throw new ConfigurationError('O treinamento exige um catálogo isolado e uma pasta de trabalho própria.');
        }

        return self::configured($settings, $preferences, $backend, $root, $directory);
    }

    private static function configured(
        CodexSettings $settings, array $preferences, ?ExecutionBackend $backend,
        ?string $catalog = null, ?string $trainingWorkspace = null,
    ): self {
        if (! is_int($preferences['timeout'] ?? null) || $preferences['timeout'] < 15 || $preferences['timeout'] > 120
            || ! array_key_exists('managedVersion', $preferences)) {
            throw new ConfigurationError('A configuração do turno está incompleta ou inválida.');
        }
        foreach (['model', 'effort', 'managedVersion', 'sharedExecutable'] as $key) {
            if (isset($preferences[$key]) && ! is_string($preferences[$key])) {
                throw new ConfigurationError('A configuração do turno é inválida.');
            }
        }
        $executable = $settings->executable($preferences)
            ?? throw new ConfigurationError('A instalação selecionada do Codex está indisponível.');

        return new self(
            catalog: $catalog ?? base_path('../specialists'),
            backend: new CodexConversationBackend($preferences, $backend, training: $trainingWorkspace !== null),
            executable: $executable, model: $preferences['model'] ?? null, effort: $preferences['effort'] ?? null,
            timeout: $preferences['timeout'], trainingWorkspace: $trainingWorkspace,
        );
    }

    /**
     * Cada chamada corresponde a uma entrega. Só o fluxo solicitante pode decidir prosseguir.
     *
     * @throws InputValidationError Se uma chamada nova tentar responder a uma pausa ou sair do isolamento da aula.
     */
    public function run(
        ExecutionRequest|ExecutionContinuation $turn, ?string $answer = null, bool $reconstruct = false,
    ): ExecutionResult {
        if ($this->trainingWorkspace !== null && (! $turn instanceof ExecutionRequest
            || $turn->workingDirectory !== $this->trainingWorkspace || $turn->specialistPath !== null
            || $turn->additionalDirectories || $turn->attachments || $turn->developerInstructions
            || $turn->prompt !== null || $turn->structuredOutput === false || $turn->model !== null
            || $turn->reasoningEffort !== null || $turn->timeoutSeconds !== null)) {
            throw new InputValidationError('O treinamento aceita apenas uma entrada estruturada na configuração isolada da aula.');
        }
        if ($turn instanceof ExecutionRequest) {
            if ($answer !== null || $reconstruct) {
                throw new InputValidationError('Uma resposta ou reconstrução exige uma pausa da execução.');
            }

            return $this->executor->execute($turn);
        }

        return $this->executor->resume($turn, creatorResponse: $answer, reconstruct: $reconstruct);
    }

    public function activity(): array
    {
        return $this->backend instanceof CodexConversationBackend ? $this->backend->activity() : [];
    }
}
