<?php

declare(strict_types=1);

namespace App\Project\Service;

use Exception;
use Illuminate\Http\JsonResponse;
use SQLite3;
use UnexpectedValueException;

/** Consulta exclusivamente o catálogo de uma cópia temporária do SQLite. Nunca abre o banco original com SQLite. */
final class ProjectSqlitePreview
{
    private const MAX_BYTES = 128 * 1024 * 1024;

    /**
     * Lê uma página do esquema sem consultar dados, executar definições ou anexar bancos.
     * Retorna 413 por tamanho e 415 se não for possível obter uma cópia autônoma do arquivo.
     *
     * @throws UnexpectedValueException Se falhar a leitura ou criação do arquivo temporário.
     */
    public function read(string $file, int $size, int $offset): JsonResponse
    {
        if ($size > self::MAX_BYTES) {
            return new JsonResponse(['message' => 'O banco excede o limite de 128 MiB para leitura do catálogo.'], 413);
        }
        if (@file_get_contents($file, length: 16) !== "SQLite format 3\0") {
            return $this->unsupported();
        }
        if ($this->hasJournal($file)) {
            return $this->busy();
        }

        $copy = @tmpfile();
        if (! $copy) {
            throw new UnexpectedValueException;
        }
        try {
            $source = @fopen($file, 'rb');
            if (! $source) {
                throw new UnexpectedValueException;
            }
            try {
                $copied = stream_copy_to_stream($source, $copy, $size + 1);
            } finally {
                fclose($source);
            }
            if ($copied !== $size || ! fflush($copy) || $this->hasJournal($file)) {
                return $this->busy();
            }

            return $this->catalog(stream_get_meta_data($copy)['uri'], $offset);
        } finally {
            fclose($copy);
        }
    }

    private function catalog(string $copy, int $offset): JsonResponse
    {
        $limit = 50;
        try {
            $db = new SQLite3($copy, SQLITE3_OPEN_READONLY);
            $db->enableExceptions(true);
            $db->exec('PRAGMA query_only=ON; PRAGMA trusted_schema=OFF; PRAGMA temp_store=MEMORY');
            $total = (int) $db->querySingle('SELECT count(*) FROM main.sqlite_schema');
            if ($offset < 0 || ($offset && $offset >= $total)) {
                return new JsonResponse(['message' => 'Esta página não está disponível.'], 422);
            }
            $result = $db->query("SELECT type, substr(name,1,512) AS name, substr(tbl_name,1,512) AS owner,
                substr(coalesce(sql,''),1,4097) AS definition FROM main.sqlite_schema ORDER BY rowid
                LIMIT $limit OFFSET $offset");
            $entries = [];
            while ($row = $result->fetchArray(SQLITE3_ASSOC)) {
                if (! in_array($row['type'], ['table', 'view', 'index', 'trigger'], true)) {
                    return $this->unsupported();
                }
                $row['truncated'] = mb_strlen($row['definition']) > 4096;
                $row['definition'] = mb_substr($row['definition'], 0, 4096);
                $entries[] = $row;
            }
            $result->finalize();

            return new JsonResponse(['kind' => 'sqlite'] + compact('total', 'offset', 'limit', 'entries'), 200, [], JSON_INVALID_UTF8_SUBSTITUTE);
        } catch (Exception) {
            return $this->unsupported();
        } finally {
            if (isset($db)) {
                $db->close();
            }
        }
    }

    private function hasJournal(string $file): bool
    {
        clearstatcache();

        return @filesize($file.'-wal') > 0 || @filesize($file.'-journal') > 0;
    }

    private function busy(): JsonResponse
    {
        return new JsonResponse(['message' => 'O banco tem alterações em andamento. Use uma cópia estável para ver o catálogo.'], 415);
    }

    private function unsupported(): JsonResponse
    {
        return new JsonResponse(['message' => 'Não foi possível ler um catálogo SQLite válido.'], 415);
    }
}
