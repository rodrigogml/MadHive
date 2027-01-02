<?php

declare(strict_types=1);

namespace App\DatabaseExplorer;

use Illuminate\Validation\ValidationException;
use PDO;
use PDOException;
use Symfony\Component\HttpKernel\Exception\HttpException;

interface DatabaseReader
{
    /**
     * Lê um ramo do catálogo, uma estrutura ou uma página de dados.
     * O chamador fornece a sessão autorizada e identifica o perfil e a revisão em _profile.
     *
     * @throws ValidationException Para filtros, limites ou cursores inválidos.
     * @throws HttpException Para objetos indisponíveis (403/404) ou respostas acima do limite (413).
     * @throws PDOException O chamador deve descartar detalhes privados do erro do banco.
     */
    public function read(PDO $connection, string $action, array $input): array;
}
