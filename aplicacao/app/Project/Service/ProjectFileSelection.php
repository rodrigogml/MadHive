<?php

declare(strict_types=1);

namespace App\Project\Service;

use Illuminate\Validation\ValidationException;
use UnexpectedValueException;

/** Resolve a seleção da busca ou da pasta antes de baixar ou alterar qualquer item. */
final class ProjectFileSelection
{
    public function __construct(private ProjectDirectory $directories) {}

    /**
     * Preserva a ordem da seleção e processa cada árvore uma vez, mesmo se ela incluir filhos selecionados.
     *
     * @return list<array{path:string,name:string,type:'directory'|'file'}>
     *
     * @throws ValidationException Se houver itens inválidos, repetidos ou ausentes (HTTP 422).
     * @throws UnexpectedValueException Se uma pasta de origem estiver inacessível.
     */
    public function resolve(string $root, array $entries): array
    {
        $selected = [];
        $folders = [];
        foreach ($entries as $entry) {
            $name = $entry['name'] ?? null;
            $path = $entry['path'] ?? '';
            if (! is_array($entry) || ! array_key_exists('path', $entry)
                || ! is_string($name) || ! $this->directories->projectEntryName($name)
                || ! is_string($path) || mb_strlen($path) > 4096) {
                throw ValidationException::withMessages(['items' => 'Informe nomes de itens e pastas relativos à raiz do projeto.']);
            }
            $key = $this->key($path, $name);
            if (isset($selected[$key])) {
                throw ValidationException::withMessages(['items' => 'A seleção contém um item repetido.']);
            }
            $folders[$path] ??= $this->directories->projectFolder($root, $path);
            $selected[$key] = compact('path', 'name');
        }

        foreach ($this->candidates($root, $folders) as $item) {
            $key = $this->key($item['path'], $item['name']);
            if (isset($selected[$key]) && $selected[$key]['name'] === $item['name']) {
                $selected[$key]['type'] = $item['type'];
            }
        }

        $resolved = [];
        foreach ($selected as $entry) {
            if (! isset($entry['type'])) {
                throw ValidationException::withMessages(['items' => 'A seleção mudou. Atualize a lista e selecione os itens novamente.']);
            }
            $parent = $this->key('', $entry['path']);
            while ($parent !== '') {
                if (isset($selected[$parent])) {
                    continue 2;
                }
                $parent = substr($parent, 0, (int) strrpos($parent, '/'));
            }
            $resolved[] = $entry;
        }

        return $resolved;
    }

    private function key(string $path, string $name): string
    {
        $key = $path === '' ? $name : $path.'/'.$name;

        return PHP_OS_FAMILY === 'Windows' ? mb_strtolower($key) : $key;
    }

    private function candidates(string $root, array $folders): iterable
    {
        // Uma varredura no Windows evita iniciar o PowerShell para cada pasta de uma busca ampla.
        if (PHP_OS_FAMILY === 'Windows' && count($folders) > 4) {
            yield from $this->directories->projectTree($root);

            return;
        }
        foreach ($folders as $path => $folder) {
            foreach ($this->directories->entriesAt($folder) as $entry) {
                yield ['path' => (string) $path] + $entry;
            }
        }
    }
}
