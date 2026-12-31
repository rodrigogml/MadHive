<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Project\Service\ProjectSqlitePreview;
use PHPUnit\Framework\TestCase;
use SQLite3;

final class ProjectSqlitePreviewTest extends TestCase
{
    public function test_limite_e_verificado_antes_de_abrir_a_copia(): void
    {
        $reader = new ProjectSqlitePreview;
        self::assertSame(413, $reader->read(__FILE__, 128 * 1024 * 1024 + 1, 0)->getStatusCode());
        self::assertSame(415, $reader->read(__FILE__, 128 * 1024 * 1024, 0)->getStatusCode());
    }

    public function test_catalogo_vazio_e_definicoes_extensas_usam_limites_por_objeto(): void
    {
        $handle = tmpfile();
        $file = stream_get_meta_data($handle)['uri'];
        $reader = new ProjectSqlitePreview;
        try {
            $db = new SQLite3($file);
            $db->exec('CREATE TABLE exemplo (id); DROP TABLE exemplo');
            clearstatcache();
            self::assertSame([], $reader->read($file, filesize($file), 0)->getData(true)['entries']);
            $literal = str_repeat('á', 5000);
            $db->exec("CREATE TABLE notas (texto TEXT DEFAULT '$literal')");
            $db->close();
            clearstatcache();
            $result = $reader->read($file, filesize($file), 0)->getData(true);
            self::assertSame(1, $result['total']);
            self::assertTrue($result['entries'][0]['truncated']);
            self::assertSame(4096, mb_strlen($result['entries'][0]['definition']));
            self::assertSame(422, $reader->read($file, filesize($file), -1)->getStatusCode());
            self::assertSame(415, $reader->read($file, filesize($file) - 1, 0)->getStatusCode());
        } finally {
            fclose($handle);
        }
    }
}
