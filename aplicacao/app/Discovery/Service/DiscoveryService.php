<?php

declare(strict_types=1);

namespace App\Discovery\Service;

use App\Discovery\Component\SimulatedDiscoveryBackend;
use BigHeads\Executor\BigHeadsExecutor;
use BigHeads\Executor\CodexCli;
use BigHeads\Executor\Exception\BigHeadsError;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionMismatchError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutionRequest;
use BigHeads\Executor\ExecutorConfig;

/** Conduz a entrevista textual do piloto em modo de leitura, um turno por chamada. */
final readonly class DiscoveryService
{
    public const SPECIALIST = 'tlf-sdd-1-discovery-briefing';

    private BigHeadsExecutor $executor;

    /**
     * @param  string  $catalogPath  Raiz do BigHeads que contém a pasta catalog.
     * @param  string  $workspace  Cópia local da calculadora definida pelo servidor.
     * @param  bool  $simulate  Desative somente para executar o Codex CLI.
     *
     * @throws ConfigurationError Se o caminho do catálogo for inválido.
     */
    public function __construct(
        string $catalogPath,
        private string $workspace,
        private bool $simulate = true,
        ?string $executable = null,
        ?string $model = null,
        ?string $effort = null,
        int $timeout = 120,
        ?ExecutionBackend $backend = null,
    ) {
        $this->executor = new BigHeadsExecutor(
            new ExecutorConfig(
                catalogPaths: [$catalogPath.'/catalog'],
                executable: $executable ?? (PHP_OS_FAMILY === 'Windows' ? 'codex.exe' : 'codex'),
                model: $model,
                reasoningEffort: $effort,
                sandbox: 'read-only',
                timeoutSeconds: $timeout,
                skipGitRepoCheck: true,
                developerInstructions: [
                    'Conduza a entrevista em português do Brasil, uma pergunta textual por vez.',
                    'Use somente o Briefing fornecido e o pedido da conversa. Restrinja a revisão ao cartão solicitado. Não execute comandos nem use integrações externas.',
                    'Este ensaio autoriza somente leitura. Não altere arquivos. Esclareça uma lacuna com needs_creator. Quando houver informação suficiente, pare antes de salvar e devolva continue com um resumo da proposta para o criador.',
                ],
            ),
            backend: $simulate ? new SimulatedDiscoveryBackend : ($backend ?? new CodexCli),
        );
    }

    /**
     * Inicia com um pedido ou responde a uma pausa privada da mesma conversa.
     * Uma continuação técnica recebe texto vazio. Somente o servidor deve guardar
     * a continuação e controlar seu consumo. Um erro de transporte pode ocorrer
     * após o envio, portanto a chamada não deve ser repetida automaticamente.
     *
     * @return array{text: string, status: 'needs_creator'|'continue'|'completed'|'failed', continuation: ?string}
     *
     * @throws OutputValidationError Se o Discovery declarar uma gravação ou não devolver texto.
     * @throws BigHeadsError Se o pedido, o catálogo, a sessão, o transporte ou o resultado forem inválidos.
     */
    public function turn(string $text, ?string $continuation): array
    {
        if ($continuation === null) {
            $result = $this->executor->execute($this->request($text));
        } else {
            $pause = ExecutionContinuation::fromJson($continuation);
            $this->checkPause($pause);
            $answer = $pause->status === 'continue' && $text === '' ? null : $text;
            $result = $this->executor->resume($pause, creatorResponse: $answer);
        }

        if ($result->status === 'needs_creator' && ! $result->continuation?->sessionId) {
            throw new SessionMismatchError('O Discovery não devolveu uma sessão para retomar a pergunta.');
        }
        $message = match ($result->status) {
            'needs_creator' => $result->messageToCreator,
            'continue' => $result->summary,
            'failed' => $result->reason,
            'completed' => throw new OutputValidationError('O Discovery declarou uma gravação em um ensaio somente de leitura.'),
        };
        if (! is_string($message)) {
            throw new OutputValidationError('O piloto exige uma mensagem textual do Discovery.');
        }

        return [
            'text' => $message,
            'status' => $result->status,
            'continuation' => $result->continuation?->toJson(),
        ];
    }

    private function request(string $text): ExecutionRequest
    {
        if (str_contains($text, "\0") || preg_match('/\S/u', $text) !== 1) {
            throw new InputValidationError('Informe um pedido em texto UTF-8 para iniciar a entrevista.');
        }

        return new ExecutionRequest(
            workId: 'discovery-briefing',
            specialistId: self::SPECIALIST,
            workingDirectory: $this->workspace,
            inputs: ['project_root' => '.', 'source_document' => 'briefing.json', 'request' => $text],
            allowedBlockTypes: ['text'],
        );
    }

    /** O executor confere a versão e o diretório do pacote. Aqui fixamos o projeto, as opções e o transporte. */
    private function checkPause(ExecutionContinuation $pause): void
    {
        $original = $pause->request->inputs()?->request ?? null;
        $simulated = $pause->sessionId === SimulatedDiscoveryBackend::sessionId($pause->executionId);
        if ($simulated !== $this->simulate || ! is_string($original)
            || $this->requestData($pause->request) !== $this->requestData($this->request($original))) {
            throw new SessionMismatchError('A pausa não corresponde à configuração desta entrevista.');
        }
    }

    /** Compara tipos e valores sem depender da identidade do objeto JSON nem da ordem de suas propriedades. */
    private function requestData(ExecutionRequest $request): array
    {
        $data = $request->toArray();
        $data['inputs'] = (array) $data['inputs'];
        ksort($data['inputs']);

        return $data;
    }
}
