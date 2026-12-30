<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use Opis\JsonSchema\Validator;
use UnexpectedValueException;

/** Seleção por etapa em um único escopo. A ordem de navegação do catálogo não determina perguntas. */
final readonly class Investigation
{
    private const SCHEMAS = __DIR__.'/../../definitions/schemas/';

    private function __construct(private array $stages, private array $choices) {}

    /** Os vínculos por canal já expressam quais decisões cada condição controla. */
    public static function channels(array $branches): self
    {
        $nodes = [];
        foreach ($branches as $branch) {
            $nodes[] = [
                'when' => ['fact' => $branch['id']],
                'children' => array_map(static fn (string $id) => ['card' => $id, 'role' => 'decide'], $branch['cards']),
            ];
        }

        return new self(['briefing' => $nodes], []);
    }

    /**
     * Uma abertura global resolve os IDs pelo DiscoveryRepertoire. Para experimentar ramificações,
     * o laboratório recebe também o módulo candidato e verifica os valores usados nos gatilhos.
     */
    public static function load(string $route, ?string $module = null): self
    {
        $validator = new Validator;
        $validator->resolver()->registerFile('https://madhive.invalid/schemas/knowledge.schema.json',
            realpath(self::SCHEMAS.'knowledge.schema.json'));
        $data = self::validated($validator, $route, 'investigation');
        $choices = [];
        if ($module !== null) {
            $catalog = self::validated($validator, $module, 'repertoire');
            if ($catalog['kind'] !== 'module') {
                throw new UnexpectedValueException('A investigação exige um módulo de cartões.');
            }
            foreach ($catalog['cards'] as $card) {
                $id = $card['id'];
                if (isset($choices[$id])) {
                    throw new UnexpectedValueException("Cartão repetido no módulo: {$id}.");
                }
                $choices[$id] = array_column($card['choices'] ?? [], 'value');
            }
        }

        $route = new self($data['stages'], $choices);
        foreach ($route->stages as $stage => $nodes) {
            $pending = self::stageCards($nodes);
            $route->checkNodes($nodes, $pending, $stage);
        }

        return $route;
    }

    private static function validated(Validator $validator, string $file, string $schema): array
    {
        $raw = file_get_contents($file);
        $value = json_decode($raw, flags: JSON_THROW_ON_ERROR);
        $contract = json_decode(file_get_contents(self::SCHEMAS.$schema.'.schema.json'), flags: JSON_THROW_ON_ERROR);
        if (! $validator->validate($value, $contract)->isValid()) {
            throw new UnexpectedValueException('Definição incompatível com o contrato de investigação ou repertório.');
        }

        return json_decode($raw, true, flags: JSON_THROW_ON_ERROR);
    }

    private static function stageCards(array $nodes): array
    {
        $cards = [];
        foreach ($nodes as $node) {
            if (isset($node['card'])) {
                $cards[$node['card']] = true;
            } else {
                $cards += self::stageCards($node['children']);
            }
        }

        return $cards;
    }

    private function checkNodes(array $nodes, array &$pending, string $stage): void
    {
        foreach ($nodes as $node) {
            if (isset($node['when'])) {
                $this->checkCondition($node['when'], $pending);
            }
            if (isset($node['children'])) {
                $this->checkNodes($node['children'], $pending, $stage);

                continue;
            }
            $id = $node['card'];
            if (! isset($pending[$id]) || ($this->choices && ! isset($this->choices[$id]))) {
                throw new UnexpectedValueException("Cartão desconhecido ou repetido em {$stage}: {$id}.");
            }
            unset($pending[$id]);
        }
    }

    private function checkCondition(array $rule, array $pending): void
    {
        if (isset($rule['answer'])) {
            if (isset($pending[$rule['answer']])) {
                throw new UnexpectedValueException('A condição depende do próprio cartão ou de outro posterior na etapa.');
            }
            $values = $this->choices[$rule['answer']] ?? [];
            foreach ($rule['in'] as $value) {
                if (! in_array($value, $values, true)) {
                    throw new UnexpectedValueException('Condição sem cartão ou alternativa correspondente no módulo.');
                }
            }
        }
        if (isset($rule['not'])) {
            $this->checkCondition($rule['not'], $pending);
        }
        foreach ($rule['all'] ?? $rule['any'] ?? [] as $term) {
            $this->checkCondition($term, $pending);
        }
    }

    /**
     * Respostas são decisões suficientes, nunca hipóteses. Ausência e null são desconhecidos.
     * ask indica candidatos a investigar, sem impor uma pergunta por cartão.
     */
    public function resolve(string $stage, array $facts = [], array $answers = []): array
    {
        if (! isset($this->stages[$stage])) {
            throw new InvalidArgumentException('Etapa ausente deste percurso.');
        }
        foreach ($facts as $value) {
            if ($value !== null && ! is_bool($value)) {
                throw new InvalidArgumentException('Um fato precisa ser verdadeiro, falso ou desconhecido.');
            }
        }
        foreach ($answers as $id => $value) {
            if ($value !== null && $this->choices && ! isset($this->choices[$id])) {
                throw new InvalidArgumentException("Resposta de cartão desconhecido: {$id}.");
            }
            if ($value !== null && ! empty($this->choices[$id]) && ! in_array($value, $this->choices[$id], true)) {
                throw new InvalidArgumentException("Resposta fora das opções de {$id}.");
            }
        }
        $result = ['ask' => [], 'use' => [], 'observe' => [], 'wait' => [], 'skip' => []];
        $this->select($this->stages[$stage], true, $facts, $answers, $result);

        return $result;
    }

    private function select(array $nodes, ?bool $parent, array $facts, array $answers, array &$result): void
    {
        foreach ($nodes as $node) {
            $active = $parent;
            if ($active === true && isset($node['when'])) {
                $active = $this->applies($node['when'], $facts, $answers);
            }
            if (isset($node['children'])) {
                $this->select($node['children'], $active, $facts, $answers, $result);

                continue;
            }
            $id = $node['card'];
            $bucket = match (true) {
                $active === false => 'skip',
                $active === null => 'wait',
                isset($answers[$id]) => 'use',
                $node['role'] === 'consume' => 'wait',
                $node['role'] === 'observe' => 'observe',
                default => 'ask',
            };
            $result[$bucket][] = $id;
        }
    }

    private function applies(array $rule, array $facts, array $answers): ?bool
    {
        if (isset($rule['fact'])) {
            return $facts[$rule['fact']] ?? null;
        }
        if (isset($rule['answer'])) {
            $actual = $answers[$rule['answer']] ?? null;

            return $actual === null ? null : in_array($actual, $rule['in'], true);
        }
        if (isset($rule['not'])) {
            $value = $this->applies($rule['not'], $facts, $answers);

            return $value === null ? null : ! $value;
        }

        $all = isset($rule['all']);
        $unknown = false;
        foreach ($rule['all'] ?? $rule['any'] as $term) {
            $value = $this->applies($term, $facts, $answers);
            if ($value === ! $all) {
                return $value;
            }
            $unknown = $unknown || $value === null;
        }

        return $unknown ? null : $all;
    }
}
