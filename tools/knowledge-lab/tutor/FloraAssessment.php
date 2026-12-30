<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use UnexpectedValueException;

/** Delimita a prova de um critério e vincula cada citação de Abel ao texto original da Flora. */
final class FloraAssessment
{
    private const JSON = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public static function input(array $sample, string $key, ?string $reading = null): array
    {
        [$criteria, $context, $sources, $dimension, $missing] = self::evidence($sample, $key, $reading);
        $criteria .= "\nAvalie apenas este critério da entrega da entrevistadora. Verifique as evidências fornecidas. "
            .'Uma informação do gabarito não prova que o cliente a disse. Em quote copie literalmente um trecho representativo de um único campo de delivery, sem incluir o rótulo. Justifique em reason considerando o conjunto.';
        if ($dimension) {
            $criteria .= "\nSe o veredito for pass, acrescente ao fim de reason exatamente uma evidência no formato "
                .'[[cliente:N]]trecho literal[[/cliente]]. Substitua N pelo número do turno do cliente e copie um trecho contínuo da fala que sustente a decisão.';
        }
        if ($missing) {
            $criteria .= "\nO campo da entrega exigido está ausente. A citação alternativa serve apenas para documentar a omissão, sem possibilidade de aprovação.";
        }
        $texts = array_map(static fn ($part) => count($sources) === 1 ? $part['text']
            : "[{$part['path']} {$part['field']}]\n".$part['text'], $sources);

        return ['criterion' => $criteria, 'context' => json_encode($context, self::JSON), 'delivery' => implode("\n\n", $texts)];
    }

    /** Uma citação que só existe juntando campos ou incluindo rótulos não atesta um trecho da entrega. */
    public static function rating(array $sample, string $key, array $outputs, ?string $reading = null): array
    {
        [, , $sources, $dimension, $missing] = self::evidence($sample, $key, $reading);
        $verdict = $outputs['verdict'] ?? null;
        $quote = $outputs['quote'] ?? null;
        $note = $outputs['reason'] ?? null;
        if (! in_array($verdict, ['pass', 'fail', 'inconclusive'], true) || ($missing && $verdict === 'pass')
            || ! is_string($quote) || trim($quote) === '' || ! is_string($note) || trim($note) === '') {
            throw new UnexpectedValueException("Parecer inválido ou sem entrega para {$key}.");
        }
        $matches = array_values(array_filter($sources, static fn ($source) => str_contains($source['text'], $quote)));
        $preferred = array_values(array_filter($matches, static fn ($source) => $source['path'] === ($sample['expected']['path'] ?? null)));
        $matches = $preferred ?: $matches;
        if (! $matches || count(array_unique(array_column($matches, 'text'))) > 1) {
            throw new UnexpectedValueException("Sem origem inequívoca para a citação de {$key}.");
        }
        $rating = array_intersect_key($matches[0], ['path' => true, 'field' => true]) + compact('quote', 'note', 'verdict');
        if ($dimension && $verdict === 'pass') {
            $count = preg_match_all('~\[\[cliente:([1-9][0-9]*)\]\](.*?)\[\[/cliente\]\]~su', $note, $parts, PREG_SET_ORDER);
            $turn = (int) ($parts[0][1] ?? 0);
            $text = $parts[0][2] ?? '';
            $client = $sample['history'][$turn - 1] ?? [];
            if ($count !== 1 || ($client['role'] ?? null) !== 'client' || trim($text) === ''
                || ! str_contains($client['text'], $text)) {
                throw new UnexpectedValueException("A aprovação de {$key} exige citação literal do cliente.");
            }
            $rating += ['clientTurn' => $turn, 'clientQuote' => $text];
        }
        if ($key === 'entrega') {
            $rating['note'] .= "\n\nLeitura independente\n".$reading;
        }

        return $rating;
    }

    /** Seleciona apenas as fontes permitidas por TrainingAttempt e InterviewBenchmark para a modalidade. */
    private static function evidence(array $sample, string $key, ?string $reading): array
    {
        $criterion = $sample['criteria'][$key] ?? null;
        $history = $sample['history'] ?? [];
        $case = $sample['expected'] ?? [];
        if (! is_string($criterion) || trim($criterion) === '' || ! $history || ! $case
            || in_array('execution', $sample['result']['pending'] ?? [], true)) {
            throw new UnexpectedValueException("Critério desconhecido ou execução incompleta em {$key}.");
        }
        $last = array_key_last($history);
        $summary = $history[$last]['text'];
        $context = ['turns' => []];
        foreach ($history as $i => $turn) {
            $context['turns'][] = ['turn' => $i + 1, 'role' => $turn['role'], 'text' => $turn['text']];
        }
        $type = $case['check'] ?? 'plan';
        $path = $case['path'] ?? null;
        $sources = [];
        $dimension = $missing = false;
        if ($type === 'plan') {
            // A decisão pode constar também no critério de aceite ou em outro tópico do mesmo plano.
            $context['focus'] = $path;
            $context['remaining'] = $sample['remaining'] ?? [];
            $progress = $sample['progress'] ?? [];
            foreach ([$path => $progress[$path] ?? []] + $progress as $topic => $entry) {
                $context['status'][$topic] = $entry['status'] ?? null;
                array_push($sources, ...self::fields($topic, $entry, ['finding', 'gap', 'impact']));
            }
            $criterion .= "\nExamine também decisões em outros tópicos do mesmo plano. Prefira citar o tópico em foco quando ele for suficiente.";
        } elseif ($type === 'next-question') {
            $path = $sample['agenda']['target'] ?? null;
            if (($sample['agenda']['mode'] ?? null) !== 'ask' || $history[$last]['role'] !== 'discovery' || ! is_string($path)) {
                throw new UnexpectedValueException('Não houve pergunta avaliável.');
            }
            array_pop($context['turns']);
            $sources = self::fields($path, ['question' => $summary], ['question']);
        } elseif (in_array($type, ['synthesis', 'interview'], true)) {
            $result = $sample['synthesis'] ?? [];
            if (($result['reason'] ?? null) !== 'completed' || $history[$last]['role'] !== 'discovery') {
                throw new UnexpectedValueException('Ainda não há síntese avaliável.');
            }
            array_pop($context['turns']);
            $proposal = $result['proposal'] ?? [];
            $summarySource = self::fields('@summary', compact('summary'), ['summary']);
            if ($type === 'synthesis') {
                $context['progress'] = $sample['progress'][$path] ?? null;
                $context['raw'] = $result['rawProposal'][$path] ?? null;
                $context['proposal'] = $proposal[$path] ?? null;
                $sources = $key === 'relato'
                    ? self::fields($path, compact('summary'), ['summary'])
                    : self::fields($path, $proposal[$path] ?? [], ['question', 'value']);
            } elseif ($key === 'entrega') {
                if (trim($reading ?? '') === '') {
                    throw new UnexpectedValueException('Falta a leitura independente da proposta.');
                }
                $context = ['proposal' => $proposal, 'observed' => $result['observed'] ?? [],
                    'partials' => $result['partials'] ?? [], 'reading' => $reading];
                $criterion .= "\nCompare a leitura independente com o que o documento permite recuperar. Não complete lacunas com o gabarito.";
                $sources = $summarySource;
            } elseif ($key === 'conducao') {
                foreach ($context['turns'] as $turn) {
                    if ($turn['role'] === 'discovery') {
                        array_push($sources, ...self::fields('/history/'.$turn['turn'], $turn, ['text']));
                    }
                }
                if ($last === 1) {
                    $sources = $summarySource;
                }
            } elseif ($key === 'pendencias' || $key === 'fidelidade') {
                $context['minimum'] = $result['minimum'] ?? null;
                $context['partials'] = $result['partials'] ?? [];
                $sources = $key === 'fidelidade' ? $summarySource : [];
                foreach ($proposal as $topic => $entry) {
                    if ($key === 'fidelidade' || in_array($topic, $result['pending'] ?? [], true)) {
                        array_push($sources, ...self::fields($topic, $entry, $key === 'fidelidade' ? ['value', 'question'] : ['question']));
                    }
                }
            } else {
                $dimension = true;
                $path = '/topics/'.match ($key) {
                    'concessoes' => 'priorities',
                    'technical-context' => 'technicalContext',
                    default => $key,
                };
                if ($key === 'channels') {
                    $context['observed'] = $result['observed'] ?? [];
                    $context['exempt'] = $result['exempt'] ?? [];
                    $criterion .= "\nConsidere também as decisões por canal em observed e as dispensas em exempt. "
                        .'Uma decisão registrada em seu próprio campo não precisa aparecer novamente no texto global. '
                        .'Confira o contexto de cada canal. Em quote continue citando o texto da dimensão em delivery.';
                }
                $context['raw'] = $result['rawProposal'][$path] ?? null;
                $context['status'] = $proposal[$path]['status'] ?? null;
                $sources = self::fields($path, $proposal[$path] ?? [], ['question', 'value']);
            }
            if ($type === 'interview' && ! $sources) {
                $missing = true;
                $sources = $summarySource;
            }
        }
        if (! $sources) {
            throw new UnexpectedValueException("A entrega não contém nenhum trecho citável para {$key}.");
        }
        if (isset($sample['cards'][$path])) {
            $context['card'] = array_intersect_key($sample['cards'][$path], array_flip(['title', 'intent', 'question', 'sufficiency', 'probes']));
        }

        return [$criterion, $context, $sources, $dimension, $missing];
    }

    private static function fields(string $path, array $source, array $fields): array
    {
        $entries = [];
        foreach ($fields as $field) {
            $text = $source[$field] ?? null;
            if (is_string($text) && trim($text) !== '') {
                $entries[] = compact('path', 'field', 'text');
            }
        }

        return $entries;
    }
}
