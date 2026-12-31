<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Project\Service\ProjectTextPreview;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

final class ProjectTextPreviewTest extends TestCase
{
    private string $file;

    private ProjectTextPreview $preview;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = Storage::fake('text-preview-'.getmypid())->path('dados.log');
        $this->preview = new ProjectTextPreview;
    }

    #[TestWith(['utf-8'])]
    #[TestWith(['utf-16le'])]
    #[TestWith(['utf-16be'])]
    #[TestWith(['utf-32le'])]
    #[TestWith(['utf-32be'])]
    public function test_bom_e_trechos_nos_dois_sentidos_preservam_todos_os_caracteres(string $encoding): void
    {
        $source = "\u{FEFF}Ação\r\n🐝\r\n漢字\t \n";
        $bytes = mb_convert_encoding($source, $encoding, 'UTF-8');
        file_put_contents($this->file, $bytes);
        foreach ([1, 7, 12, 17] as $limit) {
            foreach (['offset', 'before'] as $direction) {
                $forward = $direction === 'offset';
                $position = $forward ? 0 : strlen($bytes);
                $version = null;
                $result = '';
                do {
                    $options = ['paged' => true, $direction => $position];
                    $response = $this->preview->read($this->file, '', 'text', $limit, $options);
                    self::assertSame(200, $response->getStatusCode(), $response->getContent());
                    $document = $response->getData(true);
                    $page = $document['page'];
                    $version ??= $page['version'];
                    self::assertSame($encoding, $document['encoding']);
                    self::assertSame($version, $page['version']);
                    self::assertSame(strlen($bytes), $page['size']);
                    self::assertSame($position, $page[$forward ? 'start' : 'end']);
                    self::assertGreaterThan($page['start'], $page['end']);
                    self::assertFalse(str_ends_with($document['text'], "\r"));
                    $result = $forward ? $result.$document['text'] : $document['text'].$result;
                    $position = $page[$forward ? 'end' : 'start'];
                } while ($forward ? $position < strlen($bytes) : $position > 0);
                self::assertSame($source, $result);
            }
        }
    }

    #[TestWith(['windows-1252', "café\r\n€"])]
    #[TestWith(['iso-8859-1', "preço\r\n£"])]
    #[TestWith(['utf-16le', "notas\r\n🐝"])]
    #[TestWith(['utf-16be', "notas\r\n🐝"])]
    public function test_texto_sem_bom_respeita_a_escolha_manual(string $encoding, string $source): void
    {
        $bytes = mb_convert_encoding($source, $encoding, 'UTF-8');
        file_put_contents($this->file, $bytes);
        $response = $this->preview->read($this->file, '', 'text', 1024, ['paged' => true]);
        self::assertSame(415, $response->getStatusCode());
        self::assertSame('encoding', $response->getData(true)['code']);
        $response = $this->preview->read($this->file, '', 'text', 1024, ['paged' => true, 'encoding' => $encoding]);
        self::assertSame(['kind' => 'text', 'text' => $source, 'encoding' => $encoding], $response->getData(true));
    }

    public function test_assinatura_binaria_e_controles_nao_aceitam_codificacao_manual(): void
    {
        foreach (["GIF89a\x02\0\x02\0", '%PDF-1.7', "abc\x00def", "a\x01b\x02c\x03", "\0\0\0\0"] as $bytes) {
            file_put_contents($this->file, $bytes);
            foreach ([[], ['encoding' => 'windows-1252'], ['encoding' => 'utf-16le']] as $options) {
                $response = $this->preview->read($this->file, '', 'text', 1024, $options);
                self::assertSame(415, $response->getStatusCode());
                self::assertArrayNotHasKey('code', $response->getData(true));
            }
        }
    }

    public function test_fim_incompleto_nunca_e_descartado_ou_substituido(): void
    {
        foreach (["texto\xF0\x9F", "\xEF\xBB\xBFabc\xC3", "\xFF\xFEa\x00\x00\xD8",
            "\xFE\xFF\x00a\x00", "\x00\x00\xFE\xFF\x00\x00\x00a\x00"] as $bytes) {
            file_put_contents($this->file, $bytes);
            $response = $this->preview->read($this->file, '', 'text', 4, ['paged' => true, 'before' => strlen($bytes)]);
            self::assertSame(415, $response->getStatusCode());
            self::assertArrayNotHasKey('text', $response->getData(true));
        }
    }

    public function test_pagina_grande_respeita_o_teto_e_detecta_substituicao_com_o_mesmo_tamanho(): void
    {
        $bytes = str_repeat('x', 3 * 1024 * 1024);
        file_put_contents($this->file, $bytes);
        $first = $this->preview->read($this->file, '', 'text', 2 * 1024 * 1024, ['paged' => true])->getData(true);
        self::assertSame(256 * 1024, $first['page']['end']);
        self::assertSame($first['page']['end'], strlen($first['text']));
        $bytes[intdiv(strlen($bytes), 2)] = 'y';
        file_put_contents($this->file, $bytes);
        $response = $this->preview->read($this->file, '', 'text', 2 * 1024 * 1024, [
            'paged' => true, 'offset' => $first['page']['end'], 'version' => $first['page']['version'],
        ]);
        self::assertSame(409, $response->getStatusCode());
        self::assertStringContainsString('Atualizar', $response->getData(true)['message']);
    }

    public function test_posicao_no_meio_do_par_substituto_e_invalida(): void
    {
        file_put_contents($this->file, mb_convert_encoding("\u{FEFF}🐝!", 'utf-16le', 'UTF-8'));
        $this->expectException(ValidationException::class);
        $this->preview->read($this->file, '', 'text', 4, ['paged' => true, 'offset' => 4]);
    }

    public function test_arquivo_removido_antes_da_leitura_fica_indisponivel(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->preview->read($this->file, '', 'text', 1024, []);
    }
}
