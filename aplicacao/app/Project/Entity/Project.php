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
}
