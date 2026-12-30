<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use UnexpectedValueException;

/**
 * A consulta corporativa independe do projeto. O leitor de Briefing pode acrescentar a extensão
 * do MadHive sem mudar a árvore ou permitir que o produto substitua cartões corporativos.
 */
final class KnowledgeCatalog
{
    private array $warnings = [];

    public function __construct(private readonly string $root = __DIR__.'/../../../../definitions') {}

    /** A preparação de uma publicação usa a mesma origem da leitura, inclusive em catálogos isolados. */
    public function root(): string
    {
        return $this->root;
    }

    /**
     * @return array{version:string,dimensions:list<array>,modules:list<array>,repertoires:list<array>,templates:list<array>,warnings:list<string>}
     *
     * @throws UnexpectedValueException Quando não há um índice válido para identificar a revisão corporativa.
     */
    public function read(bool $withMadHiveExtension = false): array
    {
        $this->warnings = [];
        $files = new DefinitionFiles($this->root);
        $index = $files->read('knowledge.json', 'knowledge');
        // Só adapte cartões individuais já referenciados pelo índice antigo. Os módulos originais
        // continuam disponíveis para consulta mesmo quando não têm posição na árvore.
        $modules = $this->modules(array_filter(
            $this->documents($files, 'cards', 'module'),
            static fn (array $module) => isset($module['contractVersion']) || isset($index['modules'][$module['id']]),
        ));
        $cards = [];
        $indexed = [];
        foreach ($modules as $id => $module) {
            $definitions = array_column($module['cards'], null, 'id');
            $cards += $definitions;
            if (($index['modules'][$id] ?? null) === $module['version']) {
                $indexed += $definitions;
            }
        }
        foreach ($index['modules'] as $id => $version) {
            if (($modules[$id]['version'] ?? null) !== $version) {
                $this->warnings[] = "knowledge.json · Módulo $id na versão v$version indisponível em cards/$id.json.";
            }
        }

        $templates = $this->templates($this->documents($files, 'templates', 'template'), $cards);
        $works = $this->documents($files, 'repertoires', 'repertoire');
        if ($withMadHiveExtension && isset($works['discovery-briefing'])) {
            try {
                [$modules, $works['discovery-briefing']] = $this->extendBriefing($files, $modules, $cards, $works['discovery-briefing']);
            } catch (UnexpectedValueException $exception) {
                $this->warnings[] = $exception->getMessage();
            }
        }
        $repertoires = $this->repertoires($works, $modules, $templates);

        return [
            'version' => $index['version'],
            'dimensions' => $this->dimensions($files, $index['dimensions'], $indexed),
            'modules' => array_values($modules),
            'repertoires' => $repertoires,
            'templates' => array_values($templates),
            'warnings' => array_values(array_unique($this->warnings)),
        ];
    }

    /** A extensão é aditiva e atômica. Se houver conflito, o repertório base permanece consultável. */
    private function extendBriefing(DefinitionFiles $files, array $modules, array $cards, array $work): array
    {
        $file = 'extensions/madhive/discovery-briefing.json';
        $extension = $files->read($file, 'extension');
        if ($extension['id'] !== 'madhive.briefing' || $extension['specialist'] !== $work['specialist']
            || $extension['extendsVersion'] !== $work['version']) {
            throw new UnexpectedValueException("$file · A extensão não corresponde ao especialista e à versão do repertório.");
        }

        foreach ($extension['modules'] ?? [] as $module) {
            $id = $module['id'];
            if (isset($modules[$id])) {
                throw new UnexpectedValueException("$file · Módulo $id duplicado.");
            }
            foreach ($module['cards'] as $card) {
                if (isset($cards[$card['id']]) || $this->repeatedChoices($card)) {
                    throw new UnexpectedValueException("$file · Cartão {$card['id']} ou alternativas duplicadas.");
                }
                $cards[$card['id']] = $card;
            }
            $module['sourceFile'] = "definitions/$file";
            $modules[$id] = $module;
        }

        $bound = array_merge(...array_column($work['bindings'], 'targets'));
        $paths = array_column($bound, 'path');
        foreach ($extension['bindings'] as $binding) {
            $module = $modules[$binding['module']] ?? null;
            $expected = array_column($module['cards'] ?? [], null, 'id');
            if (($module['version'] ?? null) !== $binding['moduleVersion'] || count($expected) !== count($binding['targets'])
                || array_diff_key($expected, $binding['targets']) || array_intersect_key($bound, $expected)) {
                throw new UnexpectedValueException("$file · Confira a versão e os cartões do módulo {$binding['module']}.");
            }
            $prefix = isset($binding['forEach']) ? $binding['forEach'].'/{context}/' : null;
            foreach ($binding['targets'] as $target) {
                $path = $target['path'];
                if (substr_count($path, '{context}') !== (int) isset($prefix) || ($prefix && ! str_starts_with($path, $prefix))) {
                    throw new UnexpectedValueException("$file · Contexto inválido em $path.");
                }
                foreach ($paths as $existing) {
                    if ($this->sameTarget($existing, $path)) {
                        throw new UnexpectedValueException("$file · Destino $path já vinculado.");
                    }
                }
                $paths[] = $path;
            }
            $bound += $binding['targets'];
            $work['bindings'][] = $binding;
        }
        foreach ($extension['reviewOnChange'] ?? [] as $id => $links) {
            $work['reviewOnChange'][$id] = array_values(array_unique([...($work['reviewOnChange'][$id] ?? []), ...$links]));
        }

        return [$modules, $work];
    }

    /** Um destino por contexto também ocupa o caminho concreto de cada canal, como /contexts/web/… */
    private function sameTarget(string $first, string $second): bool
    {
        $left = explode('/', $first);
        $right = explode('/', $second);
        if (count($left) !== count($right)) {
            return false;
        }
        foreach ($left as $i => $part) {
            if ($part !== $right[$i] && $part !== '{context}' && $right[$i] !== '{context}') {
                return false;
            }
        }

        return true;
    }

    private function documents(DefinitionFiles $files, string $folder, string $kind): array
    {
        $documents = [];
        foreach ($files->entries($folder) as $file) {
            try {
                $documents[pathinfo($file, PATHINFO_FILENAME)] = $files->read("$folder/$file", $kind);
            } catch (UnexpectedValueException $exception) {
                $this->warnings[] = $exception->getMessage();
            }
        }

        return $documents;
    }

    /** Um ID ambíguo precisa sair de todas as ocorrências, sem escolher um vencedor pela ordem dos arquivos. */
    private function modules(array $modules): array
    {
        $cards = array_merge(...array_column($modules, 'cards'));
        $counts = array_count_values(array_column($cards, 'id'));
        foreach ($modules as $name => $module) {
            $valid = [];
            foreach ($module['cards'] as $card) {
                $id = $card['id'];
                if ($counts[$id] !== 1) {
                    $this->warnings[] = "cards/$name.json · Identificador de cartão duplicado ($id).";

                    continue;
                }
                if ($this->repeatedChoices($card)) {
                    $this->warnings[] = "cards/$name.json · O cartão $id repete um valor de alternativa.";

                    continue;
                }
                $valid[] = $card;
            }
            if ($valid) {
                $modules[$name]['cards'] = $valid;
            } else {
                unset($modules[$name]);
            }
        }

        return $modules;
    }

    private function repeatedChoices(array $card): bool
    {
        $choices = array_column($card['choices'] ?? [], 'value');

        return count($choices) !== count(array_unique(array_map('json_encode', $choices)));
    }

    private function dimensions(DefinitionFiles $files, array $references, array $indexed): array
    {
        $result = [];
        $counts = array_count_values(array_column($references, 'id'));
        foreach ($references as ['id' => $id, 'version' => $version]) {
            $file = "dimensions/$id.json";
            if ($counts[$id] > 1) {
                $this->warnings[] = "knowledge.json · A dimensão $id foi declarada com mais de uma versão.";

                continue;
            }
            try {
                $dimension = $files->read($file, 'dimension');
                if ($dimension['version'] !== $version) {
                    $this->warnings[] = "$file · A versão esperada no índice é v$version.";

                    continue;
                }
                $dimension['children'] = $this->nodes($dimension['children'], $indexed, $dimension['facts'] ?? [], $file);
                $result[] = $dimension;
            } catch (UnexpectedValueException $exception) {
                $this->warnings[] = $exception->getMessage();
            }
        }

        return $result;
    }

    /** Cada condição por resposta usa um cartão irmão anterior, incondicional e do mesmo escopo. */
    private function nodes(array $nodes, array $indexed, array $facts, string $file): array
    {
        $valid = [];
        $answers = [];
        $counts = array_count_values(array_map(fn (array $node) => $node['group'] ?? $node['card'], $nodes));
        foreach ($nodes as $node) {
            $id = $node['group'] ?? $node['card'];
            if ($counts[$id] > 1) {
                $this->warnings[] = "$file · Identificador $id repetido no mesmo ramo.";

                continue;
            }
            if (isset($node['when']) && ($error = $this->conditionError($node['when'], $facts, $answers))) {
                $this->warnings[] = "$file · Condição de $id inválida. $error";

                continue;
            }
            if (isset($node['group'])) {
                $node['children'] = $this->nodes($node['children'], $indexed, $facts, $file);
            } elseif (! isset($indexed[$id])) {
                $this->warnings[] = "$file · Cartão $id ausente dos módulos desta versão do índice.";

                continue;
            } elseif (! isset($node['when']) && ! isset($node['scope'])) {
                $answers[$id] = array_column($indexed[$id]['choices'] ?? [], 'value');
            }
            $valid[] = $node;
        }

        return $valid;
    }

    private function conditionError(array $rule, array $facts, array $answers): ?string
    {
        if (isset($rule['fact'])) {
            return isset($facts[$rule['fact']]) ? null : "Fato {$rule['fact']} não declarado.";
        }
        if (isset($rule['answer'])) {
            $source = $rule['answer'];
            foreach ($rule['in'] as $answer) {
                if (! in_array($answer, $answers[$source] ?? [], true)) {
                    return "Verifique a origem e as alternativas de $source.";
                }
            }

            return null;
        }
        foreach ($rule['all'] ?? $rule['any'] ?? [$rule['not']] as $term) {
            if ($error = $this->conditionError($term, $facts, $answers)) {
                return $error;
            }
        }

        return null;
    }

    private function templates(array $templates, array $cards): array
    {
        foreach ($templates as $name => $template) {
            foreach ($template['answers'] as $id => $answer) {
                if (! isset($cards[$id]) || ! is_string($answer) || trim($answer) === '') {
                    $this->warnings[] = "templates/$name.json · Confira o cartão $id e o exemplo de resposta.";
                    unset($templates[$name]['answers'][$id]);
                }
            }
            if (! $templates[$name]['answers']) {
                unset($templates[$name]);
            }
        }

        return $templates;
    }

    private function repertoires(array $repertoires, array $modules, array $templates): array
    {
        $result = [];
        foreach ($repertoires as $name => $work) {
            $file = "repertoires/$name.json";
            $targets = [];
            $bindings = [];
            foreach ($work['bindings'] as $binding) {
                $id = $binding['module'];
                $module = $modules[$id] ?? null;
                if (! $module || $module['version'] !== $binding['moduleVersion']) {
                    $this->warnings[] = "$file · Módulo $id na versão v{$binding['moduleVersion']} indisponível.";

                    continue;
                }
                $cards = array_column($module['cards'], null, 'id');
                $links = array_intersect_key($binding['targets'], $cards);
                if (count($links) !== count($binding['targets']) || count($links) !== count($cards)) {
                    $this->warnings[] = "$file · Os destinos não correspondem aos cartões do módulo $id.";
                }
                if ($links) {
                    $targets += $links;
                    $binding['targets'] = $links;
                    $bindings[] = $binding;
                }
            }
            if (! $bindings) {
                continue;
            }
            $work['bindings'] = $bindings;
            foreach ($work['suggestions'] ?? [] as $template => $hint) {
                if (! isset($templates[$template])) {
                    $this->warnings[] = "$file · Template $template indisponível.";
                    unset($work['suggestions'][$template]);
                }
            }
            foreach ($work['reviewOnChange'] ?? [] as $id => $links) {
                $valid = array_values(array_intersect($links, array_keys($targets)));
                if (! isset($targets[$id]) || $valid !== $links) {
                    $this->warnings[] = "$file · Verifique os vínculos de revisão de $id.";
                    if (isset($targets[$id]) && $valid) {
                        $work['reviewOnChange'][$id] = $valid;
                    } else {
                        unset($work['reviewOnChange'][$id]);
                    }
                }
            }
            $result[] = $work;
        }

        return $result;
    }
}
