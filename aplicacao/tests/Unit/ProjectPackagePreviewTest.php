<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Project\Service\ProjectPackagePreview;
use Illuminate\Http\JsonResponse;
use PHPUnit\Framework\TestCase;
use ZipArchive;

final class ProjectPackagePreviewTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        $this->file = tempnam(sys_get_temp_dir(), 'mh-package-');
    }

    protected function tearDown(): void
    {
        if (file_exists($this->file)) {
            unlink($this->file);
        }
    }

    private function pack(array $parts): void
    {
        $zip = new ZipArchive;
        self::assertTrue($zip->open($this->file, ZipArchive::CREATE | ZipArchive::OVERWRITE));
        foreach ($parts as $path => $content) {
            $zip->addFromString((string) $path, $content);
        }
        self::assertTrue($zip->close());
        clearstatcache(true, $this->file);
    }

    private function read(string $kind = 'archive', array $options = []): JsonResponse
    {
        return (new ProjectPackagePreview)->read($this->file, $kind, $options);
    }

    private function workbook(string $rows): array
    {
        return [
            'xl/workbook.xml' => '<workbook xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>'
                .'<sheet name="Contas" r:id="id2"/><sheet name="Ações" r:id="id1"/></sheets></workbook>',
            'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="id1" Target="worksheets/a.xml"/>'
                .'<Relationship Id="id2" Target="/xl/worksheets/b.xml"/></Relationships>',
            'xl/worksheets/a.xml' => '<worksheet><sheetData/></worksheet>',
            'xl/worksheets/b.xml' => '<worksheet><sheetData>'.$rows.'</sheetData></worksheet>',
            'xl/vbaProject.bin' => 'MACRO_INERTE',
        ];
    }

    public function test_lista_pacote_em_paginas_sem_ler_entradas_nem_mudar_o_arquivo(): void
    {
        $entries = ['ação/' => '', 'ação/arquivo.jar' => 'NAO_LER'];
        for ($i = 0; $i < 100; $i++) {
            $entries['pasta/'.$i] = 'abc';
        }
        $this->pack($entries);
        $before = file_get_contents($this->file);
        $page = $this->read()->getData(true);
        self::assertSame('archive', $page['kind']);
        self::assertSame(102, $page['total']);
        self::assertCount(100, $page['entries']);
        self::assertTrue($page['entries'][0]['directory']);
        self::assertSame('ação/arquivo.jar', $page['entries'][1]['name']);
        self::assertSame(7, $page['entries'][1]['size']);
        self::assertStringNotContainsString('NAO_LER', json_encode($page));
        $end = $this->read(options: ['offset' => 100])->getData(true);
        self::assertSame(['pasta/98', 'pasta/99'], array_column($end['entries'], 'name'));
        self::assertSame(422, $this->read(options: ['offset' => 102])->getStatusCode());
        self::assertSame($before, file_get_contents($this->file));
    }

    public function test_distingue_pacote_vazio_arquivo_sem_bytes_e_indice_acima_do_limite(): void
    {
        self::assertSame(415, $this->read()->getStatusCode());
        file_put_contents($this->file, "PK\x05\x06".str_repeat("\0", 18));
        clearstatcache(true, $this->file);
        self::assertSame([], $this->read()->getData(true)['entries']);
        file_put_contents($this->file, "PK\x05\x06".pack('vvvvVVv', 0, 0, 25001, 25001, 0, 0, 0));
        clearstatcache(true, $this->file);
        self::assertSame(413, $this->read()->getStatusCode());
    }

    public function test_pacote_protegido_lista_apenas_metadados_e_recusa_leitura_da_planilha(): void
    {
        $this->pack($this->workbook(''));
        $zip = new ZipArchive;
        $zip->open($this->file);
        self::assertTrue($zip->setEncryptionName('xl/workbook.xml', ZipArchive::EM_AES_256, 'senha-de-teste'));
        self::assertTrue($zip->close());
        clearstatcache(true, $this->file);
        self::assertTrue($this->read()->getData(true)['entries'][0]['encrypted']);
        self::assertSame(415, $this->read('spreadsheet')->getStatusCode());
    }

    public function test_planilha_usa_aba_correta_e_preserva_enderecos_valores_e_texto_sem_calcular_formulas(): void
    {
        $this->pack($this->workbook(
            '<row r="2"><c r="AA2" t="s"><v>0</v></c><c r="XFD2"><f>FORMULA()</f><v>12.50</v></c></row>'
            .'<row r="9999"><c r="A9999" t="inlineStr"><is><t> &lt;b&gt; </t></is></c><c r="AA9999"><f>SEM_CACHE()</f></c></row>'
        ) + ['xl/sharedStrings.xml' => '<sst><si><r><t>Aç</t></r><r><t>ão</t></r></si></sst>']);
        $response = $this->read('spreadsheet');
        self::assertSame(200, $response->getStatusCode(), $response->getContent());
        $page = $response->getData(true);
        self::assertSame(['Contas', 'Ações'], $page['sheets']);
        self::assertSame(['A', 'AA', 'XFD'], $page['columns']);
        self::assertSame([
            ['number' => 2, 'cells' => ['', 'Ação', '12.50']],
            ['number' => 9999, 'cells' => [' <b> ', '', '']],
        ], $page['rows']);
        self::assertStringNotContainsString('MACRO_INERTE', $response->getContent());
        self::assertStringNotContainsString('FORMULA', $response->getContent());
        self::assertStringNotContainsString('SEM_CACHE', $response->getContent());
        $empty = $this->read('spreadsheet', ['sheet' => 1])->getData(true);
        self::assertSame(1, $empty['sheet']);
        self::assertSame([], $empty['rows']);
        self::assertSame(0, $empty['total']);
    }

    public function test_planilha_pagina_por_registro_sem_alocar_linhas_ausentes(): void
    {
        $this->pack($this->workbook(str_repeat('<row/>', 100).'<row r="1048576"><c><v>9</v></c></row>'));
        $page = $this->read('spreadsheet', ['offset' => 100])->getData(true);
        self::assertSame(101, $page['total']);
        self::assertSame([['number' => 1048576, 'cells' => ['9']]], $page['rows']);
        self::assertSame(422, $this->read('spreadsheet', ['sheet' => 9])->getStatusCode());
        self::assertSame(422, $this->read('spreadsheet', ['offset' => -1])->getStatusCode());
    }

    public function test_rejeita_pacotes_invalidos_travessia_e_links_simbolicos(): void
    {
        file_put_contents($this->file, 'PK'.str_repeat("\0", 55));
        self::assertSame(415, $this->read()->getStatusCode());
        foreach (['a/../segredo', '/absoluto', 'C:/absoluto', 'pasta\\arquivo'] as $path) {
            $this->pack([$path => 'nada']);
            self::assertSame(415, $this->read()->getStatusCode());
        }
        $this->pack(['link' => 'destino']);
        $zip = new ZipArchive;
        $zip->open($this->file);
        $zip->setExternalAttributesIndex(0, ZipArchive::OPSYS_UNIX, 0120777 << 16);
        $zip->close();
        clearstatcache(true, $this->file);
        self::assertSame(415, $this->read()->getStatusCode());
    }

    public function test_impede_xml_externo_malformado_ou_com_entidades(): void
    {
        foreach ([
            'xl/_rels/workbook.xml.rels' => '<Relationships><Relationship Id="id2" Target="https://example.invalid/x.xml"/></Relationships>',
            'xl/workbook.xml' => '<!DOCTYPE workbook [<!ENTITY a SYSTEM "file:///inexistente">]><workbook>&a;</workbook>',
            'xl/worksheets/a.xml' => '<worksheet><sheetData></worksheet>',
            'xl/sharedStrings.xml' => '<sst><si><t><t>valor</t></t></si></sst>',
        ] as $path => $xml) {
            $this->pack([$path => $xml] + $this->workbook(''));
            self::assertSame(415, $this->read('spreadsheet', ['sheet' => $path === 'xl/worksheets/a.xml' ? 1 : 0])->getStatusCode());
        }
        $this->pack(['xl/worksheets/b.xml' => str_repeat(' ', 65531).'<!DOCTYPE worksheet><worksheet/>'] + $this->workbook(''));
        self::assertSame(415, $this->read('spreadsheet')->getStatusCode());
    }

    public function test_limita_expansao_profundidade_largura_e_repeticoes_de_strings_compartilhadas(): void
    {
        foreach ([
            str_repeat(' ', 2 * 1024 * 1024),
            str_repeat('<n>', 49).str_repeat('</n>', 49),
            '<row>'.str_repeat('<c/>', 257).'</row>',
            '<row>'.str_repeat('<c t="s"><v>0</v></c>', 100).'</row>',
        ] as $rows) {
            $this->pack($this->workbook($rows) + ['xl/sharedStrings.xml' => '<sst><si><t>'.str_repeat('a', 11000).'</t></si></sst>']);
            self::assertSame(413, $this->read('spreadsheet')->getStatusCode());
        }
    }
}
