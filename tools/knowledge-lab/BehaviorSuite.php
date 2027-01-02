<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;

/** Contrato de evolução de um especialista. A decisão de aceitar uma tentativa pertence ao avaliador. */
final class BehaviorSuite
{
    private const ROOT = ['specialist', 'revision', 'objectives', 'cases'];

    private const FIELDS = ['path', 'status', 'repeat', 'protected', 'goals'];

    private const QUESTION_FIELDS = ['check', 'repeat', 'protected', 'goals'];

    public function __construct(public readonly array $manifest)
    {
        if (! self::fields($manifest, self::ROOT) || ! self::id($manifest['specialist'])
            || ! is_int($manifest['revision']) || $manifest['revision'] < 1
            || ! is_array($manifest['cases']) || ! $manifest['cases']) {
            throw new InvalidArgumentException('Manifesto de testes comportamentais inválido.');
        }
        self::descriptions($manifest['objectives'], 'objetivos');
        $unused = $manifest['objectives'];
        foreach ($manifest['cases'] as $name => $case) {
            if (! self::id($name) || ! self::validCase($case)) {
                throw new InvalidArgumentException("Caso de treinamento inválido em {$name}.");
            }
            self::descriptions($case['protected'], "proteções de {$name}");
            self::descriptions($case['goals'], "metas de {$name}");
            if ((! $case['protected'] && ! $case['goals']) || array_intersect_key($case['protected'], $case['goals'])
                || array_diff_key($case['goals'], $manifest['objectives'])) {
                throw new InvalidArgumentException("Critérios ausentes, repetidos ou sem objetivo em {$name}.");
            }
            $unused = array_diff_key($unused, $case['goals']);
        }
        if ($unused) {
            throw new InvalidArgumentException('Faltam testes de evolução para '.implode(', ', array_keys($unused)).'.');
        }
    }

    private static function validCase(mixed $case): bool
    {
        if (! is_array($case) || ! is_int($case['repeat'] ?? null) || $case['repeat'] < 1) {
            return false;
        }
        if (self::fields($case, self::QUESTION_FIELDS)) {
            return $case['check'] === 'next-question';
        }

        if (($case['check'] ?? null) === 'interview') {
            return self::fields($case, ['check', 'mode', 'completion', 'repeat', 'protected', 'goals'])
                && in_array($case['mode'], ['full', 'focused', 'adapted', 'document'], true)
                && in_array($case['completion'], ['minimum', 'partial'], true);
        }

        if (($case['check'] ?? null) === 'synthesis') {
            return self::fields($case, ['check', ...self::FIELDS]) && is_string($case['path'])
                && preg_match('~\A/cards/[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*\z~', $case['path'])
                && in_array($case['status'], ['open', 'resolved', 'deferred'], true);
        }

        return self::fields($case, self::FIELDS) && is_string($case['path'])
            && preg_match('~\A/cards/[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*\z~', $case['path'])
            && in_array($case['status'], ['open', 'resolved', 'deferred', 'exempt'], true);
    }

    /** Cada repetição é uma obrigação independente, mesmo que outra já tenha sido aprovada. */
    public function slots(): array
    {
        $slots = [];
        foreach ($this->manifest['cases'] as $name => $case) {
            for ($i = 1; $i <= $case['repeat']; $i++) {
                $slots["{$name}.{$i}"] = $name;
            }
        }

        return $slots;
    }

    public function criteria(string $slot): array
    {
        if (! preg_match('/\A(.+)\.([1-9][0-9]*)\z/', $slot, $parts)
            || ! isset($this->manifest['cases'][$parts[1]])
            || $parts[2] > $this->manifest['cases'][$parts[1]]['repeat']) {
            throw new InvalidArgumentException("A repetição {$slot} não pertence à suíte.");
        }
        $case = $this->manifest['cases'][$parts[1]];

        return $case['protected'] + $case['goals'];
    }

    /** Expõe o corte da tentativa antes de reservar ou executar uma única chamada. */
    public function targets(): array
    {
        $protected = $goals = 0;
        $scenarios = [];
        foreach ($this->manifest['cases'] as $name => $case) {
            $protected += count($case['protected']) * $case['repeat'];
            $goals += count($case['goals']) * $case['repeat'];
            if ($case['goals']) {
                $scenarios[$name] = $case['goals'];
            }
        }

        return [
            'revision' => $this->manifest['revision'], 'cases' => count($this->manifest['cases']),
            'runs' => count($this->slots()), 'protectedChecks' => $protected, 'goalChecks' => $goals,
            'objectives' => $this->manifest['objectives'], 'scenarios' => $scenarios,
        ];
    }

    /** Produz a próxima revisão em memória. Somente o responsável pela aprovação pode adotá-la. */
    public function promote(): array
    {
        $next = $this->manifest;
        if ($next['revision'] === PHP_INT_MAX) {
            throw new InvalidArgumentException('A revisão da suíte não pode ser incrementada.');
        }
        $next['revision']++;
        $next['objectives'] = [];
        foreach ($next['cases'] as $name => $case) {
            $next['cases'][$name]['protected'] += $case['goals'];
            $next['cases'][$name]['goals'] = [];
        }

        return $next;
    }

    /** Compara o texto literal das garantias aceitas, sem tentar julgar equivalência por paráfrase. */
    public function assertPreserves(array $accepted): void
    {
        $previous = new self($accepted);
        if ($this->manifest['specialist'] !== $previous->manifest['specialist']
            || $this->manifest['revision'] < $previous->manifest['revision']) {
            throw new InvalidArgumentException('Especialista divergente ou revisão anterior à aceita.');
        }
        foreach ($previous->manifest['cases'] as $name => $old) {
            $current = $this->manifest['cases'][$name] ?? null;
            if (! $current || ($current['check'] ?? null) !== ($old['check'] ?? null)
                || ($current['path'] ?? null) !== ($old['path'] ?? null)
                || ($current['status'] ?? null) !== ($old['status'] ?? null)
                || ($current['mode'] ?? null) !== ($old['mode'] ?? null)
                || ($current['completion'] ?? null) !== ($old['completion'] ?? null)
                || $current['repeat'] < $old['repeat'] || array_diff_assoc($old['protected'], $current['protected'])) {
                throw new InvalidArgumentException("O caso {$name} perdeu uma garantia da revisão aceita.");
            }
        }
    }

    private static function fields(mixed $record, array $keys): bool
    {
        return is_array($record) && count($record) === count($keys) && ! array_diff($keys, array_keys($record));
    }

    private static function id(mixed $value): bool
    {
        return is_string($value) && preg_match('/\A[a-z][a-z0-9]*(?:[.-][a-z0-9]+)*\z/', $value);
    }

    private static function descriptions(mixed $entries, string $group): void
    {
        if (! is_array($entries)) {
            throw new InvalidArgumentException("Esperado um mapa de {$group}.");
        }
        foreach ($entries as $id => $description) {
            if (! self::id($id) || ! is_string($description) || ! preg_match('/\S/u', $description)) {
                throw new InvalidArgumentException("Identificador ou descrição inválida em {$group}.");
            }
        }
    }
}
