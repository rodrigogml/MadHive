<?php

declare(strict_types=1);

namespace App\Project\Service;

use App\Project\Entity\Project;
use UnexpectedValueException;

/** Resolve arquivos regulares de um projeto para download ou leitura de um anexo. */
final class ProjectFileAccess
{
    public const CHAT_FILE_LIMIT = 10;

    public const CHAT_BYTE_LIMIT = 65536;

    public function __construct(private ProjectDirectory $directories) {}

    /**
     * @param  list<string>  $names
     * @return array<string,string> Endereços canônicos indexados pelos nomes solicitados.
     *
     * @throws UnexpectedValueException Se a pasta ou um arquivo não puder ser acessado diretamente (HTTP 422 ou 404 conforme a ação).
     */
    public function paths(Project $project, string $path, array $names): array
    {
        $folder = $this->directories->projectFolder($project->path, $path);
        $entries = array_column($this->directories->entriesAt($folder), 'type', 'name');
        $paths = [];
        foreach ($names as $name) {
            if (($entries[$name] ?? null) !== 'file') {
                throw new UnexpectedValueException('Arquivo indisponível.');
            }
            $file = rtrim($folder, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$name;
            clearstatcache(true);
            if (@realpath($file) !== $file || is_link($file) || ! is_file($file) || ! is_readable($file)) {
                throw new UnexpectedValueException('Arquivo indisponível.');
            }
            $paths[$name] = $file;
        }

        return $paths;
    }

    /**
     * Captura somente os arquivos de texto indicados para o turno atual (até 64 KiB no conjunto).
     *
     * @return list<array{name:string,content:string}>
     *
     * @throws UnexpectedValueException Se o projeto, o arquivo ou sua codificação não estiver disponível para o Chat (HTTP 422).
     */
    public function chatSnapshot(array $attachments): array
    {
        $groups = [];
        foreach ($attachments as $item) {
            $groups[$item['project']][$item['path'] ?? ''][] = $item['name'];
        }
        $paths = [];
        foreach ($groups as $id => $folders) {
            $project = Project::query()->find($id);
            if (! $project || $project->id !== $id) {
                throw new UnexpectedValueException('Projeto do anexo indisponível.');
            }
            foreach ($folders as $path => $names) {
                $paths[$id][$path] = $this->paths($project, (string) $path, $names);
            }
        }

        $remaining = self::CHAT_BYTE_LIMIT;
        $files = [];
        foreach ($attachments as $item) {
            $name = $item['name'];
            $content = @file_get_contents($paths[$item['project']][$item['path'] ?? ''][$name], length: $remaining + 1);
            if ($content === false) {
                throw new UnexpectedValueException('Não foi possível ler o arquivo '.$name.'.');
            }
            if (strlen($content) > $remaining) {
                throw new UnexpectedValueException('O conjunto de anexos pode ter até 64 KiB de texto.');
            }
            if (! mb_check_encoding($content, 'UTF-8') || str_contains($content, "\0")) {
                throw new UnexpectedValueException('O Chat aceita arquivos de texto em UTF-8. Confira o arquivo '.$name.'.');
            }
            $remaining -= strlen($content);
            $files[] = ['name' => $name, 'content' => $content];
        }

        return $files;
    }
}
