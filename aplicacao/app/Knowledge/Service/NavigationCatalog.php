<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\ValueObject\NavigationStage;
use UnexpectedValueException;

/** Lê as dimensões recursivas sem consultar índices, módulos ou repertórios. */
final readonly class NavigationCatalog
{
    public function __construct(private string $root = __DIR__.'/../../../../definitions') {}

    /** A revisão continua identificando todas as posições, inclusive quando a consulta escolhe uma fase. */
    public function read(?NavigationStage $stage = null): array
    {
        ['dimensions' => $dimensions, 'cards' => $cards, 'issues' => $issues] = $this->inspect();
        if ($stage !== null) {
            $ids = $selected = [];
            foreach ($dimensions as $dimension) {
                $group = $this->selectGroup($dimension, [], $stage, $ids);
                if ($group !== null) {
                    $selected[] = $group;
                }
            }
            $dimensions = $selected;
            $cards = array_values(array_filter($cards, static fn (array $card) => isset($ids[$card['id']])));
        }

        return ['dimensions' => $dimensions, 'cards' => $cards, 'warnings' => array_column($issues, 'message')];
    }

    /** Um grupo com padrão de outra fase ainda pode conter uma exceção aplicável. */
    private function selectGroup(array $group, array $parents, NavigationStage $stage, array &$ids): ?array
    {
        $children = $group['children'];
        unset($group['children']);
        $parents[] = $group;
        $selected = [];
        foreach ($children as $child) {
            if (isset($child['group'])) {
                $nested = $this->selectGroup($child['group'], $parents, $stage, $ids);
                if ($nested !== null) {
                    $selected[] = ['group' => $nested];
                }
            } elseif (NavigationStage::forPosition($parents, $child['card']) === $stage) {
                $selected[] = $child;
                $ids[$child['card']['id']] = true;
            }
        }

        return $selected ? $group + ['children' => $selected] : null;
    }

    /** O comando e o navegador consultam o mesmo conjunto de arquivos e diagnósticos. */
    public function validate(): array
    {
        try {
            $result = $this->inspect();
        } catch (UnexpectedValueException $error) {
            $result = ['dimensions' => [], 'cards' => [], 'issues' => [self::invalid($error->getMessage())]];
        }

        return [
            'valid' => ! in_array('error', array_column($result['issues'], 'severity'), true),
            'dimensions' => count($result['dimensions']),
            'cards' => count($result['cards']),
            'issues' => $result['issues'],
        ];
    }

    private static function invalid(string $message): array
    {
        return ['severity' => 'error', 'code' => 'definition.invalid', 'message' => $message];
    }

    private function inspect(): array
    {
        $files = new DefinitionFiles($this->root);
        [$dimensions, $paths, $warnings] = $this->index($files);
        $cards = [];
        foreach ($paths as $id => $locations) {
            try {
                $origin = [];
                $card = $files->read("cards/$id.json", 'card', $origin);
                $revision = self::snapshot($card, $locations, $origin)['revision'];
                $cards[] = $card + ['reviewRevision' => $revision] + array_intersect_key($origin, ['sourceAnswer' => true]);
            } catch (UnexpectedValueException $error) {
                $warnings[] = $error->getMessage();
            }
        }

        if (! $dimensions && ! $warnings) {
            $warnings[] = 'navigation · Nenhuma dimensão encontrada.';
        }
        $issues = [
            ...array_map(self::invalid(...), $warnings),
            ...(new NavigationDependencies)->check($paths, $cards),
        ];

        return compact('dimensions', 'cards', 'issues');
    }

    /** Resolve apenas IDs vindos dos arquivos validados, mesmo no reenvio de um anexo do chat. */
    public function review(string $id): ?array
    {
        $files = new DefinitionFiles($this->root);
        [, $paths] = $this->index($files);

        if (! isset($paths[$id])) {
            return null;
        }
        $origin = [];
        $card = $files->read("cards/$id.json", 'card', $origin);

        return self::snapshot($card, $paths[$id], $origin);
    }

    private function index(DefinitionFiles $files): array
    {
        $dimensions = $paths = $warnings = [];
        foreach ($files->entries('navigation') as $file) {
            try {
                $dimension = $files->read("navigation/$file", 'navigation');
                $this->collect($dimension, [], $paths);
                $dimensions[] = $dimension;
            } catch (UnexpectedValueException $error) {
                $warnings[] = $error->getMessage();
            }
        }

        return [$dimensions, $paths, $warnings];
    }

    private function collect(array $group, array $parents, array &$paths): void
    {
        $children = $group['children'];
        unset($group['children']);
        $parents[] = $group;
        foreach ($children as $child) {
            if (isset($child['group'])) {
                $this->collect($child['group'], $parents, $paths);
            } else {
                $paths[$child['card']['id']][] = [...$parents, $child];
            }
        }
    }

    private static function snapshot(array $card, array $paths, array $origin): array
    {
        $id = $card['id'];
        $flags = JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
        $resources = [
            ['id' => $id, 'kind' => 'card', 'content' => json_encode($card, $flags)],
            ['id' => "dimension:$id", 'kind' => 'dimension', 'content' => json_encode(['paths' => $paths] + $origin, $flags)],
        ];

        return [
            'focus' => $id, 'revision' => hash('sha256', json_encode($resources, JSON_THROW_ON_ERROR)),
            'resources' => $resources,
        ];
    }
}
