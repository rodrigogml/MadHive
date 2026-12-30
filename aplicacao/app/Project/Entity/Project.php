<?php

declare(strict_types=1);

namespace App\Project\Entity;

use Illuminate\Database\Eloquent\Model;
use UnexpectedValueException;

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

    /** O nome legado do arquivo e a extensão do repertório acompanham a pasta, mesmo após um novo cadastro. */
    public function usesMadHiveBriefing(): bool
    {
        return $this->path === realpath(dirname(base_path()));
    }

    /**
     * Retorna null se o documento ainda não existe em uma pasta acessível.
     *
     * @throws UnexpectedValueException Se o caminho não permitir uma leitura direta dentro da pasta cadastrada.
     */
    public function briefingPath(): ?string
    {
        $filename = $this->usesMadHiveBriefing() ? 'madhive.json' : 'briefing.json';
        $path = $this->path;
        foreach (['mh-docs', 'discovery', $filename] as $component) {
            if (! is_dir($path) || ! is_readable($path) || realpath($path) !== $path) {
                throw new UnexpectedValueException('Pasta do Briefing inacessível.');
            }
            $path = rtrim($path, DIRECTORY_SEPARATOR).DIRECTORY_SEPARATOR.$component;
            if (is_link($path)) {
                throw new UnexpectedValueException('O caminho do Briefing contém um link.');
            }
            if (! file_exists($path)) {
                return null;
            }
        }

        if (! is_file($path) || realpath($path) !== $path) {
            throw new UnexpectedValueException('Arquivo do Briefing inacessível.');
        }

        return $path;
    }
}
