<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use UnexpectedValueException;

require_once __DIR__.'/UsageScenario.php';

/** Distribui as perguntas entre dimensões. Uma proposta de ordem nunca remove uma lacuna do repertório. */
final class RoundSchedule
{
    /** Uma segunda leitura só cabe quando a primeira reabriu um tópico e a pessoa trouxe nova evidência. */
    public static function needsCheck(array $state, string $action): bool
    {
        if ($action !== 'continue' || $state['next'] !== 'discovery'
            || ($state['agenda']['mode'] === 'ask' && array_intersect($state['remaining'], array_keys($state['cards'])))) {
            return false;
        }

        return ! isset($state['check']) || self::canFollowUp($state);
    }

    private static function canFollowUp(array $state): bool
    {
        $check = $state['check'];
        $path = $check['reopened'];
        if ($path === null || isset($check['followUp'])) {
            return false;
        }

        $entry = $state['progress'][$path] ?? null;

        return ($entry['status'] ?? null) === 'resolved'
            && ($entry['turn'] ?? 0) > $check['turn'];
    }

    /** A conferência pode reabrir uma decisão. Não pode resolver, dispensar ou apagar evidências do cliente. */
    public static function check(array $state, array $cards, array $updates): array
    {
        $followUp = isset($state['check']);
        $path = $updates[0]['path'] ?? null;
        if ($followUp && (! self::canFollowUp($state) || ($updates && $path !== $state['check']['reopened']))) {
            throw new UnexpectedValueException('A segunda conferência exige uma resposta nova e se limita ao tópico reaberto.');
        }
        $state['next'] = 'discovery';
        $result = ['turn' => count($state['history']), 'reopened' => $path];
        if ($followUp) {
            $state['check']['followUp'] = $result;
        } else {
            $state['check'] = $result;
        }
        if (! $updates) {
            return $state;
        }
        $update = $updates[0];
        if (count($updates) !== 1 || ! isset($state['cards'][$path]) || $cards[$path]['requirement'] !== 'required'
            || ($state['progress'][$path]['status'] ?? null) !== 'resolved' || $update['status'] !== 'open'
            || $update['quote'] !== null || trim($update['gap'] ?? '') === '' || trim($update['impact'] ?? '') === '') {
            throw new UnexpectedValueException('A conferência só pode reabrir uma decisão global obrigatória já considerada suficiente.');
        }
        $state['urgency'] = null;
        $state['progress'][$path] = array_replace($state['progress'][$path], array_intersect_key($update, array_flip(['status', 'gap', 'impact'])));
        $state['coverage'] = self::coverage($cards, $state['progress']);
        $state['minimum'] = false;
        $state['remaining'] = [$path, ...array_values(array_filter($state['remaining'], fn ($other) => $cards[$other]['requirement'] === 'required' || ($state['progress'][$other]['promote'] ?? false)))];
        $state['offered'] = [];

        return self::schedule($state, $cards, null, null);
    }

    public static function apply(array $state, array $cards, array $plan): array
    {
        $previous = $state['agenda']['target'] ?? null;
        $advanced = self::record($state, $cards, $plan['updates']);
        $state['scenario'] = UsageScenario::fromPlan($state, $cards, $plan['scenario'] ?? null);
        if ($state['scenario']['probe'] !== null) {
            array_unshift($plan['order'], $state['scenario']['probe']['path']);
        }
        if ($previous === '@offer') {
            $state['selected'] = self::choice($state['offered'], $plan);
        } elseif (in_array($plan['action'], ['select', 'all'], true)) {
            throw new UnexpectedValueException('Escolha sem oferta de aprofundamento.');
        }
        if ($previous && $previous !== '@offer') {
            $trace = $state['timeline'][array_key_last($state['timeline'])];
            $state['questions'][array_key_last($state['questions'])]['advanced'] = $advanced || (bool) ($trace['delta'] ?? []);
        }

        $state['coverage'] = self::coverage($cards, $state['progress']);
        $state['minimum'] = ! array_any($state['coverage'], fn ($group) => $group['status'] === 'insufficient');
        $state['pauseReason'] = $plan['action'] === 'pause' ? 'client' : null;
        $state['remaining'] = self::order($state, $cards, $plan['order']);
        $state['urgency'] = self::urgency($state, $cards, $plan['urgency'] ?? null);
        if ($plan['action'] === 'finish' || ! $state['remaining']) {
            return self::agenda($state, 'summarize');
        }
        if ($state['minimum'] && $state['selected'] === null) {
            $state['offered'] = $state['remaining'];
            if ($previous === '@offer') {
                $state['pauseReason'] ??= 'unclear_choice';
            }

            return self::agenda($state, 'offer', '@offer');
        }

        return self::schedule($state, $cards, $previous, $plan['clarification']);
    }

    /** Uma fala pode preencher parte de um cartão e resolver vários outros. Preserva as fontes dos dois casos. */
    private static function record(array &$state, array $cards, array $updates): bool
    {
        $last = $state['history'][array_key_last($state['history'])]['text'];
        $seen = [];
        $advanced = false;
        foreach ($updates as $update) {
            $path = $update['path'];
            $card = $cards[$path] ?? null;
            $status = $update['status'];
            $quote = $update['quote'];
            $pending = in_array($status, ['open', 'deferred'], true);
            if (! $card || isset($seen[$path])) {
                throw new UnexpectedValueException("Caminho inativo ou repetido no plano: {$path}.");
            }
            $seen[$path] = true;
            if ($card['current']['status'] === 'confirmed') {
                // A resposta tipada e validada pelo seletor sempre prevalece sobre uma paráfrase.
                continue;
            }
            if (($quote !== null && ! str_contains($last, $quote)) || ($quote === null && ($status !== 'open' || $update['promote']))) {
                throw new UnexpectedValueException("O plano exige evidência literal da última fala em {$path}.");
            }
            if (($pending && ($update['gap'] === null || $update['impact'] === null))
                || (! $pending && ($update['finding'] === null || isset($state['channelCards'][$path])))
                || ($update['promote'] && $card['requirement'] !== 'preferred')) {
                throw new UnexpectedValueException("Decisão incompleta ou incompatível no plano em {$path}.");
            }

            $before = $state['progress'][$path] ?? [];
            if ($quote === null && $before) {
                continue;
            }
            if ($quote === null) {
                $update['finding'] = null;
            }
            if ($pending) {
                $update['finding'] ??= $before['finding'] ?? null;
            }
            $update['promote'] = $update['promote'] || ($before['promote'] ?? false);
            $update['turn'] = count($state['history']);
            $state['progress'][$path] = $update;
            if ($quote !== null) {
                $state['sources'][$path][] = ['turn' => $update['turn'], 'quote' => $quote];
            }
            $advanced = $advanced || ($quote !== null && (($before['status'] ?? 'open') !== $status
                || ($before['finding'] ?? null) !== $update['finding']));
        }

        return $advanced;
    }

    private static function choice(array $offered, array $plan): ?array
    {
        if ($plan['action'] === 'select' && (! $plan['selected'] || array_diff($plan['selected'], $offered))) {
            throw new UnexpectedValueException('Selecione apenas aprofundamentos oferecidos ao cliente.');
        }

        return match ($plan['action']) {
            'all' => $offered,
            'select' => array_values(array_unique($plan['selected'])),
            'finish' => [],
            default => null,
        };
    }

    private static function order(array $state, array $cards, array $order): array
    {
        $queue = [];
        foreach (array_unique([...$order, ...array_keys($cards)]) as $path) {
            $card = $cards[$path] ?? null;
            if (! $card) {
                throw new UnexpectedValueException("O plano ordenou um caminho fora do recorte: {$path}.");
            }
            if (($state['progress'][$path]['status'] ?? 'open') !== 'open' || $card['requirement'] === 'observe') {
                continue;
            }
            $group = $state['coverage'][$card['dimension']];
            if (in_array($path, $state['minimum'] ? ($state['selected'] ?? $group['preferred']) : $group['required'], true)) {
                $queue[] = $path;
            }
        }

        return $queue;
    }

    /** A antecipação vale por um plano. Jamais muda a aplicabilidade ou confirma uma decisão. */
    private static function urgency(array $state, array $cards, ?array $signal): ?array
    {
        if ($signal === null) {
            return null;
        }
        $path = $signal['path'];
        $source = $state['history'][$signal['turn'] - 1] ?? null;
        if (! isset($cards[$path]) || ($source['role'] ?? null) !== 'client'
            || trim($signal['quote']) === '' || ! str_contains($source['text'], $signal['quote'])) {
            throw new UnexpectedValueException('A antecipação exige um cartão ativo e evidência literal da fala indicada do cliente.');
        }
        if ($state['minimum'] || ! in_array($path, $state['remaining'], true)) {
            return null;
        }

        return $signal;
    }

    private static function schedule(array $state, array $cards, ?string $previous, ?string $clarify): array
    {
        $queue = $state['remaining'];
        $current = array_filter($state['questions'], fn ($item) => $item['round'] === $state['round']);
        $counts = array_count_values(array_column($current, 'dimension'));
        $dimension = $previous === null ? null : ($cards[$previous]['dimension'] ?? null);
        $urgent = $state['urgency']['path'] ?? null;
        $regular = $later = [];
        foreach ($queue as $path) {
            if ($path !== $urgent && ($cards[$path]['priority'] ?? 'normal') === 'low') {
                $later[] = $path;
            } elseif ($path === $urgent) {
                array_unshift($regular, $path);
            } else {
                $regular[] = $path;
            }
        }
        $state['remaining'] = [...$regular, ...$later];
        if (in_array($clarify, $regular, true) && $cards[$clarify]['dimension'] === $dimension && ($counts[$dimension] ?? 0) === 1) {
            return self::agenda($state, 'ask', $clarify);
        }
        // Uma dimensão sem perguntas não deve trazer um detalhe secundário à frente da função principal.
        foreach ([$regular, $later] as $group) {
            foreach ([0, 1] as $used) {
                foreach ($group as $path) {
                    if (($counts[$cards[$path]['dimension']] ?? 0) === $used) {
                        return self::agenda($state, 'ask', $path);
                    }
                }
            }
        }
        if (! array_any($current, fn ($item) => $item['advanced'] ?? false)) {
            $state['pauseReason'] ??= 'no_progress';
        }
        $state['round']++;

        return self::agenda($state, 'ask', $state['remaining'][0]);
    }

    /** O mesmo resumo mostra o que permite avançar e o que ainda pode melhorar a precisão. */
    private static function coverage(array $cards, array $progress): array
    {
        $coverage = [];
        foreach ($cards as $path => $card) {
            if ($card['requirement'] === 'observe') {
                continue;
            }
            $dimension = $card['dimension'];
            $coverage[$dimension] ??= ['status' => 'exempt', 'required' => [], 'preferred' => []];
            $status = $progress[$path]['status'] ?? 'open';
            if ($status === 'exempt') {
                continue;
            }
            if ($status !== 'resolved') {
                $requirement = ($progress[$path]['promote'] ?? false) ? 'required' : $card['requirement'];
                $coverage[$dimension][$requirement][] = $path;
            }
            $coverage[$dimension]['status'] = match (true) {
                (bool) $coverage[$dimension]['required'] => 'insufficient',
                (bool) $coverage[$dimension]['preferred'] => 'minimum',
                default => 'sufficient',
            };
        }

        return $coverage;
    }

    private static function agenda(array $state, string $mode, ?string $target = null): array
    {
        $state['agenda'] = compact('mode', 'target');
        $state['next'] = $state['pauseReason'] === null ? 'discovery' : 'pause';

        return $state;
    }

    /** Retomar preserva a agenda pronta e a pausa BigHeads, sem reenviar a resposta ao planejador. */
    public static function resume(array $state): array
    {
        if (! in_array($state['case'], ['iterativo', 'card'], true) || $state['next'] !== 'pause') {
            throw new UnexpectedValueException('Somente uma entrevista por rodadas em pausa pode ser retomada.');
        }
        $state['step']++;
        $state['next'] = 'discovery';
        $state['pauseReason'] = null;

        return $state;
    }
}
