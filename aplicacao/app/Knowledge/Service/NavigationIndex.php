<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

/** Indexa os caminhos de todas as dimensões validadas pelo schema, antes de recortar a árvore por fase. */
final class NavigationIndex
{
    private array $groups = [];

    public private(set) array $paths = [];

    public private(set) array $issues = [];

    /** O caminho indexado termina no grupo imediato e na referência do cartão. Os demais ancestrais podem mudar. */
    public static function linkId(array $path): string
    {
        $parent = $path[count($path) - 2];
        $card = array_last($path)['card'];

        return "{$parent['id']}/{$card['id']}";
    }

    public function addDimension(array $dimension): void
    {
        $this->collect($dimension, [], "navigation/{$dimension['id']}.json#");
    }

    private function collect(array $group, array $parents, string $location): void
    {
        $id = $group['id'];
        if (isset($this->groups[$id])) {
            $this->issues[] = [
                'severity' => 'error', 'code' => 'group.duplicate',
                'message' => "O ID de grupo $id se repete em {$this->groups[$id]} e $location.",
            ];
        } else {
            $this->groups[$id] = $location;
        }

        $children = $group['children'];
        unset($group['children']);
        $parents[] = $group;
        $links = [];
        foreach ($children as $position => $child) {
            $source = "$location/children/$position";
            if (isset($child['group'])) {
                $this->collect($child['group'], $parents, "$source/group");

                continue;
            }

            $path = [...$parents, $child];
            $link = self::linkId($path);
            if (isset($links[$link])) {
                $this->issues[] = [
                    'severity' => 'error', 'code' => 'link.duplicate',
                    'message' => "O vínculo $link se repete em {$links[$link]} e $source/card.",
                ];
            } else {
                $links[$link] = "$source/card";
            }
            $this->paths[$child['card']['id']][] = $path;
        }
    }
}
