<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\Exception\CardReviewChanged;
use UnexpectedValueException;

/** O cartão, seus caminhos e os consumidores corporativos formam uma única revisão para a Hexa. */
final readonly class CardReview
{
    public function __construct(private KnowledgeCatalog $catalog) {}

    /** Anota apenas o catálogo do navegador corporativo. A leitura do Briefing mantém o contrato de origem. */
    public function catalog(): array
    {
        $catalog = $this->catalog->read();
        foreach ($catalog['modules'] as $i => $module) {
            foreach ($module['cards'] as $j => $card) {
                $catalog['modules'][$i]['cards'][$j]['reviewRevision'] = $this->snapshot($catalog, $module, $card)['revision'];
            }
        }

        return $catalog;
    }

    /**
     * O cliente identifica a seleção. Todo o conteúdo é resolvido no servidor no momento do envio.
     *
     * @return array{focus:string, revision:string, resources:list<array{id:string,kind:string,content:string}>}
     *
     * @throws CardReviewChanged Se a definição ou uma de suas dependências mudou desde a consulta.
     */
    public function resolve(string $id, string $revision): array
    {
        $navigation = new NavigationCatalog($this->catalog->root());
        try {
            $current = $navigation->review($id);
        } catch (UnexpectedValueException) {
            $current = null;
        }
        if ($current && hash_equals($current['revision'], $revision)) {
            return $current;
        }

        try {
            $catalog = $this->catalog->read();
        } catch (UnexpectedValueException) {
            abort(422, 'Não foi possível consultar o catálogo corporativo. Confira as definições antes de reenviar.');
        }

        foreach ($catalog['modules'] as $module) {
            foreach ($module['cards'] as $card) {
                if ($card['id'] !== $id) {
                    continue;
                }
                $snapshot = $this->snapshot($catalog, $module, $card);
                if (! hash_equals($snapshot['revision'], $revision)) {
                    throw new CardReviewChanged;
                }

                return $snapshot;
            }
        }
        if ($current) {
            throw new CardReviewChanged;
        }
        abort(422, 'O cartão selecionado não está disponível no catálogo corporativo.');
    }

    /** Calcula o mesmo recorte para a definição vigente ou para um candidato já validado em memória. */
    public function snapshot(array $catalog, array $module, array $card): array
    {
        $id = $card['id'];
        unset($module['cards']);
        $resources = [
            $this->resource('card', $id, $card),
            $this->resource('module', $module['id'], $module),
        ];
        foreach ($catalog['dimensions'] as $dimension) {
            $dimension['children'] = $this->branches($dimension['children'], $id);
            if ($dimension['children']) {
                $facts = $this->references($dimension['children'], 'fact');
                if ($facts) {
                    $dimension['facts'] = array_intersect_key($dimension['facts'], $facts);
                } else {
                    unset($dimension['facts']);
                }
                $resources[] = $this->resource('dimension', $dimension['id'], $dimension);
            }
        }

        $templates = [];
        foreach ($catalog['templates'] as $template) {
            if (isset($template['answers'][$id])) {
                $template['answers'] = [$id => $template['answers'][$id]];
                $templates[$template['id']] = $this->resource('template', $template['id'], $template);
            }
        }
        foreach ($catalog['repertoires'] as $work) {
            $bindings = [];
            foreach ($work['bindings'] as $binding) {
                if (isset($binding['targets'][$id])) {
                    $binding['targets'] = [$id => $binding['targets'][$id]];
                    $bindings[] = $binding;
                }
            }
            if ($bindings) {
                $work['bindings'] = $bindings;
                $suggestions = array_intersect_key($work['suggestions'] ?? [], $templates);
                $links = $this->reviewLinks($work['reviewOnChange'] ?? [], $id);
                unset($work['suggestions'], $work['reviewOnChange']);
                if ($suggestions) {
                    $work['suggestions'] = $suggestions;
                }
                if ($links) {
                    $work['reviewOnChange'] = $links;
                }
                $resources[] = $this->resource('repertoire', $work['work'], $work);
            }
        }
        $resources = [...$resources, ...array_values($templates)];

        return [
            'focus' => $id,
            'revision' => hash('sha256', json_encode($resources, JSON_THROW_ON_ERROR)),
            'resources' => $resources,
        ];
    }

    /** Mantém todos os caminhos até o cartão e as bifurcações que dependem da sua resposta. */
    private function branches(array $nodes, string $id): array
    {
        $result = [];
        foreach ($nodes as $node) {
            if (isset($node['children'])) {
                $node['children'] = $this->branches($node['children'], $id);
            }
            if (($node['card'] ?? null) === $id || ! empty($node['children'])
                || isset($this->references($node['when'] ?? [], 'answer')[$id])) {
                $result[] = $node;
            }
        }

        return $result;
    }

    private function references(array $tree, string $key): array
    {
        $ids = [];
        array_walk_recursive($tree, static function ($value, $field) use ($key, &$ids) {
            if ($field === $key) {
                $ids[$value] = true;
            }
        });

        return $ids;
    }

    /** Preserva o impacto nos dois sentidos, sem anexar vínculos exclusivos de outros cartões. */
    private function reviewLinks(array $links, string $id): array
    {
        $related = [];
        foreach ($links as $source => $targets) {
            if ($source === $id) {
                $related[$source] = $targets;
            } elseif (in_array($id, $targets, true)) {
                $related[$source] = [$id];
            }
        }

        return $related;
    }

    private function resource(string $kind, string $id, array $content): array
    {
        return [
            'id' => $kind === 'card' ? $id : "$kind:$id",
            'kind' => $kind,
            'content' => json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ];
    }
}
