<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

/** Concilia o estado de cobertura com a síntese sem apagar a resposta original da especialista. */
final class BriefingSynthesis
{
    public static function compose(array $state, array $raw): array
    {
        $result = $state['result'];
        $proposal = [];
        $partials = [];

        foreach (array_intersect_key($raw, $state['channelCards']) as $path => $decision) {
            if (array_key_exists($path, $result['observed'])) {
                if ($decision['status'] === 'confirmed' && $decision['value'] === $result['observed'][$path]) {
                    $proposal[$path] = $decision;
                }
            } elseif ($decision['status'] === 'pending' && ! isset($result['exempt'][$path])) {
                $proposal[$path] = $decision;
            }
        }

        foreach (array_diff_key($state['cards'], $result['exempt']) as $path => $card) {
            $entry = $state['progress'][$path] ?? [];
            $decision = $raw[$path] ?? [];
            if (isset($result['changes'][$path])) {
                $proposal[$path] = ($decision['status'] ?? null) === 'confirmed' ? $decision : $result['changes'][$path];

                continue;
            }
            // Uma observação espontânea pode ter evidência, mesmo sem participar da fila de perguntas.
            if (! $entry && (! $decision || $card['requirement'] === 'observe')) {
                continue;
            }
            $question = trim($decision['question'] ?? $entry['gap'] ?? $card['question'] ?? '');
            if ($question === '') {
                continue;
            }
            $proposal[$path] = ['status' => 'pending', 'question' => $question];
            $finding = trim($entry['finding'] ?? '');
            $source = self::source($state, $path);
            if ($finding === '' || $source === '' || ! in_array($entry['status'] ?? null, ['open', 'deferred'], true)) {
                continue;
            }

            $partials[$path] = array_intersect_key($entry, array_flip(['status', 'finding', 'gap', 'impact']));
            if (! str_contains($question, $finding)) {
                $proposal[$path]['question'] = $finding."\n\n".$question;
            }
            $proposal[$path]['source'] = $source;
        }

        return $result + ['rawProposal' => $raw, 'proposal' => $proposal, 'partials' => $partials];
    }

    private static function source(array $state, string $path): string
    {
        $quotes = [];
        foreach ($state['sources'][$path] ?? [] as $source) {
            $message = $state['history'][($source['turn'] ?? 0) - 1] ?? [];
            $quote = $source['quote'] ?? '';
            if (($message['role'] ?? '') === 'client' && trim($quote) !== '' && str_contains($message['text'], $quote)) {
                $quotes[] = $quote;
            }
        }

        return implode("\n", array_unique($quotes));
    }
}
