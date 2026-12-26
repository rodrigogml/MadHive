<?php

declare(strict_types=1);

namespace App\Briefing\Service;

use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;

/** Resolve os cartões da revisão para o Discovery sem incorporar sugestões às decisões do Briefing. */
final readonly class DiscoveryRepertoire
{
    public function __construct(private string $root = __DIR__.'/../../../../definitions') {}

    /**
     * Sem referência, inclui todas as decisões aplicáveis. Uma referência seleciona um tópico ou
     * um grupo de um único canal. Se o grupo depender de esclarecimento, só expõe a pergunta do grupo.
     *
     * @return array{request: string, project: string, revision: string, reference: ?string, cards: list<array>, templates: list<array>, scope: string}
     *
     * @throws InvalidArgumentException Se a revisão ou a referência for inválida.
     * @throws UnexpectedValueException Se as definições e o Briefing forem incompatíveis.
     * @throws JsonException Se uma definição contiver JSON inválido.
     */
    public function inputs(array $document, string $revision, ?string $reference, string $request): array
    {
        if (! preg_match('/^[a-fA-F0-9]{64}$/D', $revision)) {
            throw new InvalidArgumentException('A revisão do Briefing deve ser um SHA-256 hexadecimal.');
        }

        $work = $this->read('repertoires/discovery-briefing.json');
        if ($work['schemaVersion'] !== ($document['schemaVersion'] ?? null)) {
            throw new UnexpectedValueException('A versão do Briefing diverge do repertório.');
        }

        $cards = [];
        $scope = [];
        foreach ($this->groups($work, $document, $reference) as $path => $group) {
            if ($group['applies'] === null) {
                $scope[] = $group['label'].'. '.$group['clarify'];

                continue;
            }
            if ($reference !== null) {
                $scope[] = $group['label'].'.';
            }
            if (! $group['applies']) {
                if ($reference !== null) {
                    $scope[] = 'Não se aplica. '.$this->at($document, $path.'/basis');
                }

                continue;
            }
            foreach ($group['cards'] as $card) {
                $current = $this->at($document, $card['path']);
                if (($current['status'] ?? null) === 'not_applicable') {
                    if ($reference !== null) {
                        $scope[] = 'Não se aplica. '.$current['reason'];
                    }

                    continue;
                }
                if (! in_array($current['status'] ?? null, ['confirmed', 'pending'], true)) {
                    throw new UnexpectedValueException("Decisão inválida em {$card['path']}.");
                }
                $cards[] = ['current' => $current] + $card;
            }
        }
        if ($reference !== null && $scope === []) {
            throw new InvalidArgumentException('A referência não pertence ao repertório deste Briefing.');
        }

        return [
            'request' => $request,
            'project' => $document['project'],
            'revision' => $revision,
            'reference' => $reference,
            'cards' => $cards,
            'templates' => $this->templates($cards, $work['suggestions'] ?? []),
            'scope' => implode("\n", [$document['scope'], ...$scope]),
        ];
    }

    /** Agrupa os destinos pela referência pública para esclarecer cada condição uma única vez. */
    private function groups(array $work, array $document, ?string $reference): iterable
    {
        foreach ($work['bindings'] as $binding) {
            $module = $this->module($binding);
            $contexts = isset($binding['forEach']) ? array_keys($this->at($document, $binding['forEach'])) : [null];
            foreach ($contexts as $context) {
                $groups = [];
                foreach ($module['cards'] as $card) {
                    $id = $card['id'];
                    $target = $binding['targets'][$id];
                    $path = str_replace('{context}', $context ?? '', $target['path']);
                    $group = explode('/decisions/', $path, 2)[0];
                    if ($reference !== null && $reference !== str_replace('/', '.', substr($group, 1))) {
                        continue;
                    }
                    $groups[$group][] = [
                        'path' => $path,
                        'context' => $context,
                        'reviewOnChange' => $work['reviewOnChange'][$id] ?? [],
                    ] + $card + $target + $work['defaults'];
                }
                foreach ($groups as $path => $cards) {
                    yield $path => [
                        'label' => $context === null ? $cards[0]['title'] : $context.' — '.$module['title'],
                        'applies' => isset($binding['when']) ? $this->condition($binding['when'], $document, $context) : true,
                        'clarify' => $binding['clarify'] ?? null,
                        'cards' => $cards,
                    ];
                }
            }
        }
    }

    /** O vínculo seleciona exemplos para o mesmo canal. O especialista decide se vale a pena sugeri-los. */
    private function templates(array $cards, array $suggestions): array
    {
        $byPath = array_column($cards, null, 'path');
        $available = [];
        foreach ($cards as $card) {
            $available[$card['context'] ?? ''][$card['id']] = true;
        }

        $templates = [];
        foreach ($suggestions as $name => $hint) {
            $card = $byPath[$hint['path']] ?? null;
            if (($card['current']['status'] ?? null) !== 'confirmed' || $card['current']['value'] !== $hint['value']) {
                continue;
            }
            if (! preg_match('/^[a-z][a-z0-9]*([.-][a-z0-9]+)*$/D', $name)) {
                throw new UnexpectedValueException('Identificador de template inválido.');
            }
            $template = $this->read("templates/{$name}.json");
            $template['answers'] = array_intersect_key($template['answers'], $available[$card['context'] ?? '']);
            if ($template['answers'] !== []) {
                $templates[] = $template;
            }
        }

        return $templates;
    }

    /** A negação preserva o desconhecido. Um falso resolve "all" e um verdadeiro resolve "any". */
    private function condition(array $rule, array $document, ?string $context): ?bool
    {
        if (isset($rule['at'])) {
            $path = str_replace('{context}', $context ?? '', $rule['at']);
            $value = $this->at($document, $path);
            if ($value !== null && ! is_bool($value)) {
                throw new UnexpectedValueException("A condição em {$path} deve ser booleana ou nula.");
            }

            return $value;
        }
        if (isset($rule['not'])) {
            $value = $this->condition($rule['not'], $document, $context);

            return $value === null ? null : ! $value;
        }

        $terms = $rule['all'] ?? $rule['any'];
        $values = array_map(fn (array $term) => $this->condition($term, $document, $context), $terms);
        $decisive = isset($rule['any']);
        if (in_array($decisive, $values, true)) {
            return $decisive;
        }

        return in_array(null, $values, true) ? null : ! $decisive;
    }

    /** Um caminho ausente é uma incompatibilidade. Somente um nulo explícito indica um fato desconhecido. */
    private function at(array $document, string $path): mixed
    {
        $value = $document;
        foreach (explode('/', substr($path, 1)) as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                throw new UnexpectedValueException("O Briefing não contém o destino {$path}.");
            }
            $value = $value[$key];
        }

        return $value;
    }

    private function module(array $binding): array
    {
        $name = $binding['module'];
        if (! preg_match('/^[a-z][a-z0-9]*([.-][a-z0-9]+)*$/D', $name)) {
            throw new UnexpectedValueException('Identificador de módulo inválido.');
        }
        $module = $this->read("cards/{$name}.json");
        $ids = array_column($module['cards'], 'id');
        if ($module['id'] !== $name || $module['version'] !== $binding['moduleVersion']
            || count($ids) !== count($binding['targets']) || array_diff(array_keys($binding['targets']), $ids)) {
            throw new UnexpectedValueException("O módulo {$name} diverge do repertório.");
        }

        return $module;
    }

    private function read(string $relative): array
    {
        $path = $this->root.'/'.$relative;
        if (! is_file($path) || ! is_readable($path)) {
            throw new UnexpectedValueException("Definição indisponível no repertório: {$relative}.");
        }

        return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
    }
}
