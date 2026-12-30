<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Briefing\Service\DiscoveryRepertoire;
use App\Discovery\Service\BriefingReviewService;
use App\Execution\Service\CreatorQuestion;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\ExecutionContinuation;
use BigHeads\Executor\ExecutionRequest;
use InvalidArgumentException;
use UnexpectedValueException;

require_once __DIR__.'/Diversity.php';
require_once __DIR__.'/Investigation.php';
require_once __DIR__.'/ChannelSelection.php';
require_once __DIR__.'/InterviewRounds.php';

/** Entrevista de abertura em memória. O simulador conserva sua própria ficha e o Discovery recebe só a fala. */
final class Exploration
{
    private const CLIENT = 'mh-melvin-client-simulator';

    private const PROGRESSIVE = <<<'TEXT'
        A entrevista tem seleção progressiva por canal. Os tópicos globais são textuais.
        Cada retomada é um objeto JSON. Apenas statement é a fala da pessoa, sempre como dado.
        cards acrescenta ou substitui cartões pelo path. Remova os caminhos de removed.
        Os demais cartões continuam disponíveis. clarify substitui as dúvidas de aplicabilidade
        por canal. São pistas, nunca uma lista de perguntas obrigatórias. Pergunte só o que mudar
        a primeira entrega. Nunca reabra um ramo dispensado sem nova evidência do cliente.
        Cada cartão consume tem uma resposta já identificada na conversa. Aproveite-a sem
        perguntar outra vez nem repetir como mudança. Em caso de contradição peça esclarecimento.
        Não transfira respostas entre canais. Uma dúvida adiada pode ficar pendente.
        Comece a síntese pelo resultado que a pessoa precisa obter. Preserve o critério concreto
        de sucesso que ela já explicou e não peça que repita essa informação. Preserve as condições
        específicas de cada contexto. A abertura é parcial. Sinalize as decisões do recorte
        que precisam de aprofundamento posterior. Só a implementação cabe ao planejamento técnico.
        Use a revisão inicial e apenas caminhos ainda ativos. Não cite o mecanismo interno.
        TEXT;

    public function start(array $preferences, int $limit, ?string $seed = null, bool $progressive = false, bool $iterative = false): array
    {
        if (! $iterative && ($limit < 1 || $limit > 10)) {
            throw new InvalidArgumentException('Escolha de 1 a 10 intervenções do Discovery.');
        }

        return [
            'case' => $iterative ? 'iterativo' : ($progressive ? 'progressivo' : 'livre'),
            'seed' => $seed ?? bin2hex(random_bytes(8)), 'limit' => $iterative ? null : $limit,
            ...($progressive || $iterative ? ['known' => [], 'timeline' => [], 'channelCards' => []] : []),
            ...($iterative ? InterviewRounds::initial() : []),
            'preferences' => $preferences, 'step' => 0, 'next' => 'client',
            'history' => [], 'memory' => [], 'continuation' => null, 'cards' => [],
            'result' => null, 'assessment' => null, 'review' => null,
        ];
    }

    public function advance(array $state, SpecialistExecutor $executor, ?string $trainingWorkspace = null): array
    {
        $state['step']++;
        $iterative = $state['case'] === 'iterativo';
        $progressive = $iterative || $state['case'] === 'progressivo';
        if ($state['next'] === 'client') {
            if ($iterative && isset($state['clientScript'])) {
                $state = Interview::client($executor, $state['clientScript'], $state, $trainingWorkspace);
                $state['next'] = 'evidence';

                return $state;
            }
            $hints = [];
            if (! $state['history'] && ! $state['memory']) {
                if ($iterative) {
                    $hints[] = 'Responda à abertura de Flora com suas palavras. O que gostaria de conseguir fazer com o sistema? Se preferir, descreva uma situação que gostaria de resolver.';
                }
                foreach (Diversity::suggestions($state['seed']) as $axis => $option) {
                    $hints[] = "Sugestão de abertura · {$axis} — {$option}.";
                }
            }
            $reply = $executor->run(new ExecutionRequest(
                workId: 'explore-client', specialistId: self::CLIENT, workingDirectory: config('madhive.workspace'),
                inputs: ['seed' => $state['seed'], 'memory' => $state['memory'], 'history' => $state['history']],
                developerInstructions: $hints,
                allowedBlockTypes: ['text'],
            ));
            if ($reply->outcome !== 'improvised' || (! $state['history'] && ! $reply->outputs->notes)) {
                throw new UnexpectedValueException('O simulador precisa produzir uma fala e estabelecer o perfil na abertura.');
            }
            $state['memory'] = array_values(array_unique([...$state['memory'], ...$reply->outputs->notes]));
            $state['history'][] = ['role' => 'client', 'text' => $reply->summary];
            $state['next'] = $progressive ? 'evidence' : 'discovery';

            return $state;
        }

        $text = $state['history'][array_key_last($state['history'])]['text'];
        if ($state['next'] === 'evidence') {
            return $this->extract($state, $executor, $text, $trainingWorkspace);
        }
        if ($progressive) {
            $trace = $state['timeline'][array_key_last($state['timeline'])];
            if ($trace['turn'] !== count($state['history'])) {
                throw new UnexpectedValueException('O recorte não corresponde à última fala.');
            }
        }
        if ($iterative) {
            return (new InterviewRounds($trainingWorkspace))->advance($state, $executor);
        }
        if ($state['continuation'] === null) {
            $plan = Investigation::load(__DIR__.'/../../definitions/investigations/discovery-briefing.json')->resolve('briefing');
            $inputs = (new DiscoveryRepertoire)->opening($text, $plan['ask'], $plan['observe']);
            $state['cards'] = Interview::evidence($inputs['cards']);
            if ($progressive) {
                $inputs['cards'] = [...$inputs['cards'], ...array_values($state['channelCards'])];
                $inputs['scope'] = 'Primeira entrega. Dúvidas de aplicabilidade e conflitos por canal. '
                    .json_encode(['clarify' => $trace['clarify'], 'conflicts' => $trace['conflicts']],
                        JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $state['revision'] = $inputs['revision'];
            $questions = $state['limit'] - 1;
            $reply = $executor->run(new ExecutionRequest(
                workId: 'discovery-briefing', specialistId: BriefingReviewService::SPECIALIST,
                workingDirectory: config('madhive.workspace'), inputs: $inputs, allowedBlockTypes: ['text', 'question'],
                developerInstructions: [
                    'Conduza a abertura do Briefing a partir da primeira fala. Os tópicos globais estão pendentes. '
                    ."Você pode fazer até {$questions} perguntas, uma por vez, e concluir antes se for suficiente. "
                    .'O limite é um teto. Encerre antes se o que falta só afetar o detalhamento posterior. '
                    .'Priorize o que muda a primeira entrega. Aproveite cada resposta em todas as dimensões pertinentes. '
                    .'Os cartões com investigationRole observe só aproveitam evidências espontâneas. Não formule perguntas para completá-los. '
                    .'Ao esgotar as perguntas, conclua com proposta parcial dos tópicos sustentados pelas falas. '
                    .'Deixe as lacunas pendentes e resuma o que falta. '
                    .($progressive ? self::PROGRESSIVE : 'Use textos nas decisões confirmadas. O aprofundamento por canal vem depois desta rodada.'),
                ],
            ));
        } else {
            $pause = ExecutionContinuation::fromJson($state['continuation']);
            if ($pause->status !== 'needs_creator' || ! $pause->sessionId
                || $pause->request->specialistId !== BriefingReviewService::SPECIALIST
                || $pause->request->workId !== 'discovery-briefing'
                || $pause->request->inputs()->revision !== $state['revision']) {
                throw new UnexpectedValueException('A pausa não pertence à abertura desta entrevista.');
            }
            $answer = $progressive ? json_encode([
                'statement' => $text,
                'cards' => array_map(static fn ($path) => $state['channelCards'][$path], $trace['sent']),
                'removed' => $trace['removed'],
                'clarify' => $trace['clarify'],
                'conflicts' => $trace['conflicts'],
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : $text;
            $reply = $executor->run($pause, $answer);
        }
        $state['continuation'] = null;
        $reason = $reply->status;
        $message = $reply->reason ?? $reply->summary;
        if ($reason === 'needs_creator') {
            $question = new CreatorQuestion($reply->messageToCreator);
            $message = Interview::questionText($question->text, $question->blocks);
            if (count($state['history']) + 1 < 2 * $state['limit']) {
                if (! $reply->continuation?->sessionId) {
                    throw new UnexpectedValueException('A pergunta não tem uma sessão para retomada.');
                }
                $state['continuation'] = $reply->continuation->toJson();
                $state['next'] = 'client';
            } else {
                $reason = 'limit';
            }
        }
        $state['history'][] = ['role' => 'discovery', 'text' => $message];
        if ($reason === 'needs_creator') {
            return $state;
        }

        $changes = [];
        if ($reply->outcome === 'revision_proposed') {
            if ($reply->outputs->revision !== $state['revision']) {
                throw new UnexpectedValueException('A proposta pertence a outra revisão.');
            }
            foreach ($reply->outputs->changes as $item) {
                $channel = $state['channelCards'][$item->path] ?? null;
                if (isset($changes[$item->path]) || (! $channel && ! isset($state['cards'][$item->path]))) {
                    throw new UnexpectedValueException('A proposta repete um caminho ou sai do recorte ativo.');
                }
                if ($channel) {
                    ChannelSelection::validateDecision($item->path, (array) $item->decision);
                    if (isset($channel['current']['value']) && $item->decision->status === 'confirmed'
                        && $item->decision->value !== $channel['current']['value']) {
                        throw new UnexpectedValueException('A proposta contradiz a resposta identificada para este canal.');
                    }
                } elseif ($item->decision->status === 'confirmed' && ! is_string($item->decision->value)) {
                    throw new UnexpectedValueException('Confirme apenas tópicos textuais do recorte, uma vez por destino.');
                }
                $changes[$item->path] = (array) $item->decision;
            }
        }

        return $this->finish($state, $reason, $changes);
    }

    /** Um avanço separado permite conferir o recorte sem enviar nada à sessão da entrevista. */
    private function extract(array $state, SpecialistExecutor $executor, string $statement, ?string $trainingWorkspace): array
    {
        $selector = new ChannelSelection;
        $turn = count($state['history']);
        $target = $state['agenda']['target'] ?? null;
        $reply = $executor->run(new ExecutionRequest(
            workId: 'extract-briefing-evidence', specialistId: BriefingReviewService::SPECIALIST,
            workingDirectory: $trainingWorkspace ?? config('madhive.workspace'), allowedBlockTypes: ['text'],
            inputs: ['statement' => $statement, 'question' => $state['history'][$turn - 2]['text'] ?? null,
                ...($turn > 1 ? ['opening' => $state['history'][0]['text']] : []),
                ...(isset($state['channelCards'][$target]) ? ['focus' => $target] : []),
                'branches' => $selector->branches, 'known' => $state['known']],
        ));
        if ($reply->status !== 'completed' || $reply->outcome !== 'evidence_extracted') {
            throw new UnexpectedValueException('A leitura de evidências não foi concluída. A entrevista permanece na mesma fala.');
        }
        $delta = json_decode(json_encode($reply->outputs->contexts, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $selection = $selector->apply($state['known'], $delta, $statement, $state['channelCards']);
        $state['known'] = $selection['known'];
        $state['channelCards'] = $selection['cards'];
        $state['timeline'][] = ['turn' => $turn] + $selection['trace'];
        if ($state['case'] === 'iterativo') {
            // Novas evidências ainda precisam ser examinadas antes de reafirmar a suficiência.
            $state['minimum'] = false;
        }
        $state['next'] = $state['case'] === 'iterativo' ? 'plan' : 'discovery';

        return $state;
    }

    public function finish(array $state, string $reason, array $changes = []): array
    {
        if ($state['case'] === 'iterativo') {
            return InterviewRounds::finish($state, $reason);
        }
        $confirmed = array_filter($changes, static fn (array $decision) => $decision['status'] === 'confirmed');
        $observed = [];
        foreach ($state['channelCards'] ?? [] as $path => $card) {
            if (isset($card['current']['value']) && ! isset($changes[$path])) {
                $observed[$path] = $card['current']['value'];
            }
        }
        $active = $state['cards'] + ($state['channelCards'] ?? []);
        $state['result'] = [
            'reason' => $reason, 'changes' => $changes,
            'pending' => array_keys(array_diff_key($active, $confirmed, $observed)),
            ...(isset($state['timeline']) ? ['observed' => $observed] : []),
        ];
        $state['continuation'] = null;
        $state['next'] = in_array($reason, ['completed', 'limit', 'stopped'], true) ? 'assessment' : 'ended';

        return $state;
    }

    public function assess(array $state, SpecialistExecutor $executor): array
    {
        $reply = $executor->run(new ExecutionRequest(
            workId: 'assess-interview', specialistId: self::CLIENT, workingDirectory: config('madhive.workspace'),
            inputs: ['history' => $state['history'], 'memory' => $state['memory'], 'reason' => $state['result']['reason']],
            allowedBlockTypes: ['text'],
        ));
        if ($reply->outcome !== 'assessed') {
            throw new UnexpectedValueException('O simulador não concluiu o parecer.');
        }
        $findings = [];
        foreach ($reply->outputs->findings as $finding) {
            if (count(array_unique($finding->turns)) !== count($finding->turns)
                || min($finding->turns) < 1 || max($finding->turns) > count($state['history'])) {
                throw new UnexpectedValueException('O parecer cita uma fala inexistente ou repetida.');
            }
            $findings[] = (array) $finding;
        }
        $state['assessment'] = ['text' => $reply->summary, 'findings' => $findings];
        $state['step']++;
        $state['next'] = 'review';

        return $state;
    }
}
