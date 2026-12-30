<?php

declare(strict_types=1);

namespace App\Briefing\Service;

use App\Knowledge\Service\DefinitionFiles;
use InvalidArgumentException;
use JsonException;
use UnexpectedValueException;

/** Resolve os cartões da revisão para o Discovery sem incorporar sugestões às decisões do Briefing. */
final readonly class DiscoveryRepertoire
{
    public function __construct(private string $root = __DIR__.'/../../../../definitions') {}

    /**
     * Antes de conhecer os canais, oferece somente os objetivos globais escolhidos para a abertura.
     * Uma associação nova no mesmo módulo não ganha espaço na entrevista por proximidade.
     *
     * @param  list<string>  $objectives  IDs de cartões do trabalho, sem condições nem contexto.
     * @param  list<string>  $observations  Cartões que aceitam somente evidências espontâneas.
     *
     * @throws UnexpectedValueException Se um objetivo faltar, for ambíguo ou depender de uma condição.
     */
    public function opening(string $request, array $objectives, array $observations = []): array
    {
        $work = $this->read('repertoires/discovery-briefing.json');
        $required = array_fill_keys($objectives, 'decide') + array_fill_keys($observations, 'observe');
        if (count($required) !== count($objectives) + count($observations)) {
            throw new UnexpectedValueException('Um cartão só pode aparecer uma vez na abertura.');
        }
        $work['bindings'] = array_filter($work['bindings'], static fn (array $binding) => ! isset($binding['forEach']) && ! isset($binding['when'])
            && array_intersect_key($binding['targets'], $required) !== []);

        $cards = [];
        $seen = [];
        foreach ($this->groups($work, [], null) as $group) {
            foreach ($group['cards'] as $card) {
                $id = $card['id'];
                if (! isset($required[$id])) {
                    continue;
                }
                if (isset($seen[$id]) || isset($cards[$card['path']])
                    || ! preg_match('~^/topics/[a-z][a-zA-Z0-9]*$~D', $card['path'])) {
                    throw new UnexpectedValueException('O objetivo da abertura exige um tópico global inequívoco.');
                }
                $seen[$id] = true;
                $entry = [
                    'investigationRole' => $required[$id],
                    'current' => ['status' => 'pending', 'question' => 'A esclarecer na abertura.'],
                ];
                if ($required[$id] === 'observe') {
                    $entry['coverage'] = 'optional';
                }
                $cards[$card['path']] = $entry + $card;
            }
        }
        if (! $cards || array_diff_key($required, $seen)) {
            throw new UnexpectedValueException('A abertura exige objetivos do Briefing independentes de condições ou canais.');
        }

        return [
            'request' => $request, 'project' => 'Projeto em definição', 'reference' => null,
            'revision' => hash('sha256', json_encode([$request, $work['version'], $cards], JSON_THROW_ON_ERROR)),
            'cards' => array_values($cards), 'templates' => [],
            'scope' => 'Primeira entrevista sobre o produto. A entrega e os canais ainda serão definidos.',
        ];
    }

    /**
     * Expõe os gatilhos da entrevista sem carregar as definições dos módulos.
     *
     * @return list<array{id: string, clarify: string, cards: list<string>}>
     */
    public function branches(): array
    {
        return $this->channelIndex()['branches'];
    }

    /** As pistas de extração e as regras de conflito não fazem parte das perguntas públicas. */
    public function channelIndex(): array
    {
        $work = $this->read('repertoires/discovery-briefing.json');
        $branches = $hints = $conflicts = [];
        foreach ($this->channelBindings($work) as $id => $binding) {
            $targets = $binding['targets'];
            $branches[] = ['id' => $id, 'clarify' => $binding['clarify'], 'cards' => array_keys($targets)];
            if (isset($binding['evidenceHint'])) {
                $hints[$id] = $binding['evidenceHint'];
            }
            foreach ($binding['conflicts'] ?? [] as $rule) {
                if (! isset($targets[$rule['list'] ?? ''], $targets[$rule['card'] ?? ''])
                    || $rule['card'] === $rule['list'] || ! is_bool($rule['equals'] ?? null)
                    || ! is_int($rule['minItems'] ?? null) || $rule['minItems'] < 1 || trim($rule['message'] ?? '') === '') {
                    throw new UnexpectedValueException("Regra de conflito inválida no ramo {$id}.");
                }
                $conflicts[] = ['path' => $targets[$rule['card']]['path']] + $rule;
            }
        }

        return compact('branches', 'hints', 'conflicts');
    }

    /**
     * Cada canal conserva as próprias respostas. Só abre o módulo quando ao menos um canal
     * confirmar o fato, mesmo se houver respostas anteriores em um ramo agora dispensado.
     *
     * @param  list<array{id: string, facts: list<array{branch: string, applies: ?bool}>, answers: list<array{card: string, value: bool|list<string>|null}>}>  $known
     * @return list<array>
     */
    public function channelCards(array $known): array
    {
        $work = $this->read('repertoires/discovery-briefing.json');
        $bindings = $this->channelBindings($work);
        $active = [];
        $answers = [];
        foreach ($known as $channel) {
            $context = $channel['id'];
            $facts = array_column($channel['facts'], 'applies', 'branch');
            $values = array_column($channel['answers'], 'value', 'card');
            if (isset($answers[$context]) || count($facts) !== count($channel['facts']) || count($values) !== count($channel['answers'])) {
                throw new InvalidArgumentException('Canal, fato ou resposta repetida na entrevista.');
            }
            $answers[$context] = $values;
            foreach ($facts as $id => $applies) {
                if (! isset($bindings[$id])) {
                    throw new InvalidArgumentException("Ramo desconhecido no canal {$context}.");
                }
                if ($applies === true) {
                    $active[$id][$context][$id] = ['applies' => true];
                }
            }
        }

        $cards = [];
        foreach ($bindings as $id => $binding) {
            if (! isset($active[$id])) {
                continue;
            }
            $work['bindings'] = [$binding];
            foreach ($this->groups($work, ['contexts' => $active[$id]], null) as $group) {
                foreach ($group['cards'] as $card) {
                    $value = $answers[$card['context']][$card['id']] ?? null;
                    $card['current'] = $value === null
                        ? ['status' => 'pending', 'question' => $card['question']]
                        : ['status' => 'confirmed', 'value' => $value, 'source' => 'Declaração do cliente na entrevista.'];
                    $cards[] = $card;
                }
            }
        }

        return $cards;
    }

    /** Um fato simples por ramo e um único destino por cartão dentro de cada canal. */
    private function channelBindings(array $work): array
    {
        $bindings = [];
        $cards = [];
        $paths = [];
        foreach ($work['bindings'] as $binding) {
            if (($binding['forEach'] ?? null) !== '/contexts') {
                continue;
            }
            if (! preg_match('~^/contexts/\{context\}/([a-z][a-zA-Z0-9]*)/applies$~D', $binding['when']['at'] ?? '', $match)
                || trim($binding['clarify'] ?? '') === '' || empty($binding['targets'])) {
                throw new UnexpectedValueException('O ramo de canal exige um fato de aplicabilidade, um esclarecimento e cartões.');
            }
            $id = $match[1];
            if (isset($bindings[$id])) {
                throw new UnexpectedValueException("Ramo de canal repetido: {$id}.");
            }
            foreach ($binding['targets'] as $card => $target) {
                $path = $target['path'] ?? '';
                if (! preg_match('~^/contexts/\{context\}/'.$id.'/decisions/[a-z][a-zA-Z0-9]*$~D', $path)
                    || isset($cards[$card]) || isset($paths[$path])) {
                    throw new UnexpectedValueException("Vínculo incompatível ou repetido para {$card} no ramo {$id}.");
                }
                $cards[$card] = $paths[$path] = true;
            }
            $bindings[$id] = $binding;
        }

        return $bindings;
    }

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
            // A revisão geral só pode propor mudanças em decisões existentes naquela revisão.
            if ($reference === null && $this->absentOptionalTopic($document, $path)) {
                continue;
            }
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

    /** Tópicos acrescentados ao contrato podem estar ausentes em documentos anteriores. */
    private function absentOptionalTopic(array $document, string $path): bool
    {
        if (! preg_match('~^/topics/([a-z][a-zA-Z0-9]*)$~D', $path, $topic)
            || ! is_array($document['topics'] ?? null) || array_key_exists($topic[1], $document['topics'])) {
            return false;
        }

        $schema = json_decode(file_get_contents(__DIR__.'/../../../../docs/discovery/descoberta.schema.json'), true, flags: JSON_THROW_ON_ERROR);
        $topics = $schema['properties']['topics'];

        return isset($topics['properties'][$topic[1]]) && ! in_array($topic[1], $topics['required'], true);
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
        if (! isset($module['kind'])) {
            $module = (new DefinitionFiles($this->root))->read("cards/{$name}.json", 'module');
            // O contrato de entrada anterior da Flora exige question. Envie o objetivo, sem roteiro fixo.
            $module['cards'][0]['question'] = $module['cards'][0]['intent'];
        }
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
