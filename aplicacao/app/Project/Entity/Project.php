<?php

declare(strict_types=1);

namespace App\Project\Entity;

use Illuminate\Database\Eloquent\Model;

/** O cadastro associa o projeto à pasta do servidor. Excluir o registro preserva todos os arquivos do projeto. */
final class Project extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $hidden = ['path_key', 'logo_data', 'created_at', 'updated_at'];

    /** A chave permite indexar caminhos longos sem aplicar a collation do banco a nomes de pastas. */
    public function assignDirectory(string $canonicalPath): void
    {
        $this->path = $canonicalPath;
        $this->path_key = hash('sha256', PHP_OS_FAMILY === 'Windows' ? mb_strtolower($canonicalPath) : $canonicalPath);
    }

    /** O nome legado pertence à pasta do MadHive, mesmo se ela for cadastrada novamente. */
    public function briefingPath(): ?string
    {
        $filename = $this->path === realpath(dirname(base_path())) ? 'madhive.json' : 'briefing.json';
        $path = rtrim($this->path, DIRECTORY_SEPARATOR);
        foreach (['mh-docs', 'discovery', $filename] as $component) {
            $path .= DIRECTORY_SEPARATOR.$component;
            if (is_link($path) || realpath($path) !== $path) {
                return null;
            }
        }

        return is_file($path) ? $path : null;
    }
}
