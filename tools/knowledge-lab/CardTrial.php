<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Briefing\Service\DiscoveryRepertoire;
use App\Execution\Service\SpecialistExecutor;
use InvalidArgumentException;
use LogicException;

require_once __DIR__.'/CandidateCatalog.php';

/** Isola uma decisão global do Briefing e congela a definição que Flora receberá no ensaio. */
final class CardTrial
{
    private const CARD = 'engineering.quality';

    private const DIRECTORY = __DIR__.'/fixtures/quality/';

    public static function start(string $name, string $variant, array $preferences): array
    {
        $case = self::scenario($name);
        $opening = match ($variant) {
            'vigente' => (new DiscoveryRepertoire)->opening($case['opening'], [self::CARD]),
            'candidata', 'revisada' => self::candidate($case['opening'], $variant),
            default => throw new InvalidArgumentException('Escolha vigente, candidata ou revisada.'),
        };

        return InterviewRounds::initial() + [
            'case' => 'card', 'trial' => $name, 'variant' => $variant,
            'signature' => self::signature($case), 'limit' => 3,
            'preferences' => $preferences, 'step' => 0, 'next' => 'client',
            'opening' => $opening, 'revision' => $opening['revision'],
            'cards' => InterviewRounds::criteria($opening['cards']),
            'history' => [], 'disclosures' => [], 'channelCards' => [], 'timeline' => [],
            'continuation' => null, 'result' => null,
        ];
    }

    private static function candidate(string $request, string $variant): array
    {
        $file = self::DIRECTORY.'candidate.json';
        if (! is_file($file)) {
            throw new LogicException('A candidata de Qualidade ainda não foi preparada.');
        }
        $patch = json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

        return (new CandidateCatalog)->evaluate(self::CARD, $patch['original'], $patch[$variant],
            static fn (string $root) => (new DiscoveryRepertoire($root))->opening($request, [self::CARD]));
    }

    private static function scenario(string $name): array
    {
        $cases = json_decode(file_get_contents(self::DIRECTORY.'cases.json'), true, flags: JSON_THROW_ON_ERROR);

        return $cases[$name] ?? throw new InvalidArgumentException('Cenário de Qualidade desconhecido.');
    }

    private static function signature(array $case): string
    {
        return hash('sha256', json_encode($case, JSON_THROW_ON_ERROR));
    }

    /** A decisão é textual. A comparação expõe as evidências sem pontuar por coincidência de palavras. */
    public static function compare(array $current, array $candidate): array
    {
        if (($current['variant'] ?? null) !== 'vigente' || ! in_array($candidate['variant'] ?? null, ['candidata', 'revisada'], true)) {
            throw new InvalidArgumentException('Compare a vigente com uma das duas candidatas.');
        }
        foreach ([$current, $candidate] as $run) {
            if ($run['case'] !== 'card' || $run['next'] !== 'ended'
                || ! isset($run['result']['reason'])) {
                throw new InvalidArgumentException('Informe ensaios concluídos, primeiro o vigente e depois a candidata.');
            }
        }
        if ($current['trial'] !== $candidate['trial'] || $current['signature'] !== $candidate['signature']
            || $current['preferences'] !== $candidate['preferences'] || $current['limit'] !== $candidate['limit']
            || $current['revision'] === $candidate['revision']
            || $current['cards']['/topics/quality'] !== array_diff_key($candidate['cards']['/topics/quality'],
                ['probes' => true, 'recommendation' => true])) {
            throw new InvalidArgumentException('Compare duas revisões distintas com o mesmo caso, configuração e limite.');
        }

        $report = ['trial' => $current['trial']];
        foreach ([$current, $candidate] as $run) {
            $report[$run['variant']] = [
                'revision' => $run['revision'], 'card' => $run['cards']['/topics/quality'],
                'questions' => count($run['questions']), 'history' => $run['history'],
                'check' => $run['check'] ?? null, 'progress' => $run['progress']['/topics/quality'] ?? null,
                'result' => $run['result'],
            ];
        }

        return $report;
    }

    public static function advance(array $state, SpecialistExecutor $executor): array
    {
        $case = self::scenario($state['trial']);
        if (self::signature($case) !== $state['signature']) {
            throw new LogicException('A ficha de teste mudou. Inicie outro ensaio.');
        }
        $state['step']++;
        if ($state['next'] === 'client') {
            $state = Interview::client($executor, $case, $state);
            // O recorte é fixo. Não ativar outros cartões durante a comparação.
            $state['timeline'][] = ['turn' => count($state['history']), 'sent' => [], 'delta' => []];
            $state['next'] = 'plan';

            return $state;
        }

        $state = (new InterviewRounds)->advance($state, $executor);
        if (($state['agenda']['mode'] ?? null) === 'ask' && count($state['questions']) >= $state['limit']
            && in_array($state['next'], ['discovery', 'pause'], true)) {
            $state = InterviewRounds::finish($state, 'limit');
        }
        if ($state['next'] === 'assessment') {
            $state['next'] = 'ended';
        }

        return $state;
    }
}
