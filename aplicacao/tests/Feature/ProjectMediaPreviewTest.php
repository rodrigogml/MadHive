<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Project\Service\ProjectMediaPreview;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;
use UnexpectedValueException;

final class ProjectMediaPreviewTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = Storage::fake('media-previews-'.getmypid())->path('');
        config(['madhive.preview.image' => 5242880, 'madhive.preview.font' => 5242880, 'madhive.preview.media' => 52428800]);
    }

    private function read(string $bytes, string $extension, string $kind, int $status = 200): Response
    {
        $file = $this->directory.uniqid().'.'.$extension;
        file_put_contents($file, $bytes);
        $response = (new ProjectMediaPreview)->read($file, $extension, $kind);
        self::assertSame($status, $response->getStatusCode(), $extension);
        if ($status === 200) {
            self::assertInstanceOf(BinaryFileResponse::class, $response);
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
            self::assertSame($bytes, file_get_contents($response->getFile()->getPathname()));
        } else {
            self::assertNotEmpty(json_decode($response->getContent(), true)['message']);
        }

        return $response;
    }

    public function test_imagem_referenciada_por_markdown_mantem_tipo_e_conteudo_e_recusa_formato_divergente(): void
    {
        $png = file_get_contents(base_path('docs/conhecimento/menu.png'));
        self::assertSame('image/png', $this->read($png, 'png', 'image')->headers->get('Content-Type'));
        $this->read($png, 'jpg', 'image', 415);
        $this->read('<svg onload="alert(1)"/>', 'png', 'image', 415);
        $this->read('', 'gif', 'image', 415);
        $this->read(substr_replace($png, pack('NN', 6000, 4001), 16, 8), 'png', 'image', 413);
        $this->read(substr_replace($png, pack('NN', 16385, 1), 16, 8), 'png', 'image', 413);
        $this->read(substr_replace($png, pack('NN', 6000, 4000), 16, 8), 'png', 'image');
    }

    public function test_bmp_e_ico_conferem_dimensoes_internas(): void
    {
        $image = imagecreatetruecolor(2, 2);
        ob_start();
        imagebmp($image);
        $bmp = ob_get_clean();
        self::assertSame('image/bmp', $this->read($bmp, 'bmp', 'image')->headers->get('Content-Type'));
        ob_start();
        imagepng($image);
        $png = ob_get_clean();
        $makeIcon = fn ($data) => pack('vvvCCCCvvVV', 0, 1, 1, 2, 2, 0, 0, 1, 32, strlen($data), 22).$data;
        $ico = $makeIcon($png);
        self::assertSame('image/x-icon', $this->read($ico, 'ico', 'image')->headers->get('Content-Type'));
        $dib = substr_replace(substr($bmp, 14), pack('V', 4), 8, 4);
        $this->read($makeIcon($dib), 'ico', 'image');
        foreach (['', $png, substr($ico, 0, -1), $makeIcon(str_repeat("\0", 30)),
            substr_replace($ico, "\0\0", 4, 2), substr_replace($ico, "\x10", 6, 1)] as $invalid) {
            $this->read($invalid, 'ico', 'image', 415);
        }
    }

    public function test_fontes_exigem_assinatura_tabelas_e_expansao_limitada(): void
    {
        $woff2 = file_get_contents(base_path('../prototipos/assets/inter.woff2'));
        $woff = 'wOFF'.pack('NNnnN', 65536, 68, 1, 0, 32).str_repeat("\0", 48);
        $tables = pack('n', 1).str_repeat("\0", 26);
        foreach (['woff2' => $woff2, 'woff' => $woff, 'ttf' => "\0\1\0\0".$tables, 'otf' => 'OTTO'.$tables] as $extension => $data) {
            self::assertSame('font/'.$extension, $this->read($data, $extension, 'font')->headers->get('Content-Type'));
            $this->read('', $extension, 'font', 415);
            $this->read($data, $extension === 'ttf' ? 'otf' : 'ttf', 'font', 415);
        }
        $this->read($woff2, 'woff', 'font', 415);
        $this->read(substr($woff2, 0, -1), 'woff2', 'font', 415);
        $this->read(substr_replace($woff, pack('N', 20971520), 16, 4), 'woff', 'font');
        $this->read(substr_replace($woff, pack('N', 20971521), 16, 4), 'woff', 'font', 413);
    }

    public function test_identifica_conteiner_e_codec_sem_confiar_apenas_em_id3_ou_ogg(): void
    {
        $ogg = "OggS\0".str_repeat("\0", 21)."\1\x10";
        $frame = "\xff\xfb\x90\x64".str_repeat("\0", 413);
        $id = "ID3\4\0\0\0\0\0\1A";
        $wav = 'RIFF'.pack('V', 36).'WAVEfmt '.str_repeat("\0", 28);
        $webm = "\x1a\x45\xdf\xa3\x87\x42\x82\x84webm";
        $mp4 = pack('N', 20).'ftypisom'.pack('N', 0).'mp42';
        foreach ([
            ['wav', $wav, 'audio/wav'], ['mp3', $frame, 'audio/mpeg'], ['mp3', $id.$frame, 'audio/mpeg'],
            ['ogg', $ogg."\1vorbis\0", 'audio/ogg'], ['opus', $ogg.'OpusHead', 'audio/ogg'],
            ['ogg', $ogg."\x80theora\0", 'video/ogg'], ['webm', $webm, 'video/webm'], ['mp4', $mp4, 'video/mp4'],
        ] as [$extension, $data, $mime]) {
            self::assertSame($mime, $this->read($data, $extension, 'media')->headers->get('Content-Type'));
            $this->read('<html>inválido</html>', $extension, 'media', 415);
        }
        foreach (['ID3', $id.'abc', $id.'abcd', substr_replace($id.$frame, "\xff", 6, 1)] as $data) {
            $this->read($data, 'mp3', 'media', 415);
        }
        $this->read($ogg."\1vorbis\0", 'opus', 'media', 415);
        $this->read($ogg.'Inválido', 'ogg', 'media', 415);
        $this->read(str_replace('isom', 'avif', $mp4), 'mp4', 'media', 415);
        $this->read($wav, 'wav', 'font', 415);
    }

    public function test_limite_em_bytes_inclusivo_por_tipo_e_arquivo_ausente(): void
    {
        foreach ([
            'image' => ['png', file_get_contents(base_path('docs/conhecimento/menu.png'))],
            'font' => ['woff2', file_get_contents(base_path('../prototipos/assets/inter.woff2'))],
            'media' => ['mp3', "\xff\xfb\x90\x64".str_repeat("\0", 413)],
        ] as $kind => [$extension, $data]) {
            config(['madhive.preview.'.$kind => strlen($data)]);
            $this->read($data, $extension, $kind);
            $this->read($data.'X', $extension, $kind, 413);
        }
        $this->expectException(UnexpectedValueException::class);
        (new ProjectMediaPreview)->read($this->directory.'ausente.png', 'png', 'image');
    }
}
