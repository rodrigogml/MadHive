<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use UnexpectedValueException;

/** Lê as dimensões recursivas sem consultar índices, módulos ou repertórios. */
final readonly class NavigationCatalog
{
    public function __construct(private string $root = __DIR__.'/../../../../definitions') {}

    public function read(): array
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

        return compact('dimensions', 'cards', 'warnings');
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
