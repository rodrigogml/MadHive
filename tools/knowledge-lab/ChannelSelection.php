<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Briefing\Service\DiscoveryRepertoire;
use Opis\JsonSchema\Validator;
use UnexpectedValueException;

/** Recalcula os caminhos de cada canal a partir das falas públicas, sem escrever no Briefing. */
final readonly class ChannelSelection
{
    public array $branches;

    private array $clarifications;

    private array $conflictRules;

    public function __construct(private DiscoveryRepertoire $repertoire = new DiscoveryRepertoire)
    {
        $index = $repertoire->channelIndex();
        $branches = $index['branches'];
        $this->clarifications = array_column($branches, 'clarify', 'id');
        $this->conflictRules = $index['conflicts'];
        foreach ($branches as $i => $branch) {
            if (isset($index['hints'][$branch['id']])) {
                $branches[$i]['clarify'] .= ' '.$index['hints'][$branch['id']];
            }
        }
        $this->branches = $branches;
    }

    /**
     * Recebe somente as mudanças identificadas na última fala. Omissão conserva o valor anterior.
     * Retirar uma condição também retira as respostas dela. Uma reabertura exige novas evidências.
     */
    public function apply(array $known, array $delta, string $statement, array $previous): array
    {
        $channels = array_column($known, null, 'id');
        $groups = array_column($this->branches, 'cards', 'id');
        $seen = [];
        $conflicts = [];
        foreach ($delta as $entry) {
            $id = $entry['id'];
            if (isset($seen[$id]) || ! preg_match('/\A[a-z][a-z0-9]*(-[a-z0-9]+)*\z/', $id)
                || trim($entry['evidence']) === '' || ! str_contains($statement, $entry['evidence'])) {
                throw new UnexpectedValueException('Canal repetido, inválido ou sem evidência literal na fala atual.');
            }
            $seen[$id] = true;
            if (! $entry['active']) {
                if (! isset($channels[$id]) || $entry['facts'] || $entry['answers']) {
                    throw new UnexpectedValueException('Retire apenas um canal existente, sem atribuir novas decisões.');
                }
                unset($channels[$id]);

                continue;
            }

            $facts = array_column($channels[$id]['facts'] ?? [], 'applies', 'branch');
            $answers = array_column($channels[$id]['answers'] ?? [], 'value', 'card');
            $newFacts = array_column($entry['facts'], 'applies', 'branch');
            $newAnswers = array_column($entry['answers'], 'value', 'card');
            if (count($newFacts) !== count($entry['facts']) || count($newAnswers) !== count($entry['answers'])
                || array_diff_key($newFacts, $groups)) {
                throw new UnexpectedValueException('Ramo desconhecido ou evidência repetida no mesmo canal.');
            }
            $facts = $newFacts + $facts;
            $available = [];
            foreach ($groups as $branch => $ids) {
                if (($facts[$branch] ?? null) === true) {
                    $available += array_fill_keys($ids, true);
                }
            }
            if (array_diff_key($newAnswers, $available)) {
                throw new UnexpectedValueException('Uma resposta exige um cartão de ramo ativo neste canal.');
            }
            $answers = array_intersect_key($newAnswers + $answers, $available);
            $answers = array_filter($answers, static fn ($value) => $value !== null);
            foreach ($this->conflictRules as $rule) {
                $items = $answers[$rule['list']] ?? null;
                if (is_array($items) && count($items) >= $rule['minItems']
                    && ($answers[$rule['card']] ?? null) === $rule['equals']) {
                    $conflicts[str_replace('{context}', $id, $rule['path'])] = $rule['message'];
                    unset($answers[$rule['card']]);
                }
            }
            $channels[$id] = [
                'id' => $id,
                'facts' => array_map(static fn ($branch, $applies) => compact('branch', 'applies'), array_keys($facts), $facts),
                'answers' => array_map(static fn ($card, $value) => compact('card', 'value'), array_keys($answers), $answers),
            ];
        }

        $known = array_values($channels);
        $route = Investigation::channels($this->branches);
        $selection = $clarify = [];
        foreach ($known as $channel) {
            $id = $channel['id'];
            $facts = array_column($channel['facts'], 'applies', 'branch');
            $answers = array_column($channel['answers'], 'value', 'card');
            $selection[$id] = $route->resolve('briefing', $facts, $answers);
            foreach ($this->clarifications as $branch => $question) {
                if (! isset($facts[$branch])) {
                    $clarify[$id][$branch] = $question;
                }
            }
        }

        $cards = [];
        $sent = [];
        foreach ($this->repertoire->channelCards($known) as $card) {
            $path = $card['path'];
            if (isset($cards[$path])) {
                throw new UnexpectedValueException('Destinos ambíguos entre os cartões do canal.');
            }
            $answered = in_array($card['id'], $selection[$card['context']]['use'], true);
            $card['investigationRole'] = $answered ? 'consume' : 'decide';
            if ($answered) {
                self::validateDecision($path, $card['current']);
            }
            $cards[$path] = $card;
            if (($previous[$path] ?? null) !== $card) {
                $sent[] = $path;
            }
        }
        $removed = array_keys(array_diff_key($previous, $cards));
        $trace = compact('delta', 'selection', 'sent', 'removed', 'clarify', 'conflicts');

        return compact('known', 'cards', 'trace');
    }

    /** Valida o tipo pelo destino no esquema do Briefing, inclusive o formato dos elementos e a unicidade da lista. */
    public static function validateDecision(string $path, array $decision): void
    {
        $schema = json_decode(file_get_contents(__DIR__.'/../../docs/discovery/descoberta.schema.json'), flags: JSON_THROW_ON_ERROR);
        [, , , $group, , $key] = explode('/', $path);
        $target = $schema->{'$defs'}->context->properties->$group->properties->decisions->properties->$key ?? null;
        if ($target === null) {
            throw new UnexpectedValueException("Destino fora do contrato do Briefing: {$path}.");
        }
        $contract = (object) ['$defs' => $schema->{'$defs'}, 'allOf' => [$target]];
        if (! (new Validator)->validate((object) $decision, $contract)->isValid()) {
            throw new UnexpectedValueException("Decisão incompatível com o Briefing em {$path}.");
        }
    }
}
