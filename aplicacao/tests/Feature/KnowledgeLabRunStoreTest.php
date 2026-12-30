<?php

declare(strict_types=1);

namespace Tests\Feature;

use FilesystemIterator;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\RunStore;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/RunStore.php';

final class KnowledgeLabRunStoreTest extends TestCase
{
    private const PAUSE = [
        'step' => 2, 'next' => 'client', 'continuation' => ['sessionId' => 'sessao-sintetica-privada'],
    ];

    private string $directory;

    private RunStore $store;

    protected function setUp(): void
    {
        parent::setUp();
        Crypt::swap(new Encrypter(random_bytes(32), 'aes-256-cbc'));
        $this->directory = sys_get_temp_dir().'/mh-knowledge-lab-'.bin2hex(random_bytes(12));
        mkdir($this->directory, 0700);
        $this->store = new RunStore($this->directory);
    }

    protected function tearDown(): void
    {
        try {
            foreach (new FilesystemIterator($this->directory) as $file) {
                unlink($file->getPathname());
            }
            rmdir($this->directory);
        } finally {
            parent::tearDown();
        }
    }

    public function test_continuacao_cifrada_pode_ser_retomada_por_outra_instancia(): void
    {
        $id = $this->store->create(self::PAUSE);
        $contents = file_get_contents($this->directory.'/'.$id.'.enc');
        self::assertStringNotContainsString(self::PAUSE['continuation']['sessionId'], $contents);
        self::assertSame(['id' => $id, 'state' => self::PAUSE],
            json_decode(Crypt::decryptString($contents), true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(self::PAUSE, (new RunStore($this->directory))->read($id));
    }

    public function test_recusa_pausa_cifrada_de_outro_ensaio(): void
    {
        $first = $this->store->create(self::PAUSE);
        $second = $this->store->create(self::PAUSE);
        copy($this->directory.'/'.$first.'.enc', $this->directory.'/'.$second.'.enc');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('A pausa pertence a outro ensaio.');
        $this->store->read($second);
    }

    #[TestWith([1, 'client'])]
    #[TestWith([2, 'ended'])]
    public function test_passo_antigo_ou_ensaio_encerrado_impede_a_operacao(int $step, string $next): void
    {
        $state = ['step' => 2, 'next' => $next];
        $id = $this->store->create($state);
        try {
            $this->store->update($id, $step, fn () => self::fail('A operação deveria ser recusada.'));
            self::fail('A pausa foi aceita.');
        } catch (LogicException $error) {
            self::assertStringContainsString('Passo desatualizado ou ensaio encerrado', $error->getMessage());
        }
        self::assertSame($state, $this->store->read($id));
    }

    public function test_falha_preserva_a_pausa_e_libera_o_passo_para_nova_tentativa(): void
    {
        $id = $this->store->create(self::PAUSE);
        $failure = new RuntimeException('Falha simulada.');
        try {
            $this->store->update($id, 2, fn () => throw $failure);
            self::fail('A falha deveria ser propagada.');
        } catch (RuntimeException $error) {
            self::assertSame($failure, $error);
        }
        self::assertSame(self::PAUSE, $this->store->read($id));

        $next = ['step' => 3, 'next' => 'discovery', 'continuation' => self::PAUSE['continuation']];
        self::assertSame($next, $this->store->update($id, 2, fn () => $next));
        self::assertSame($next, $this->store->read($id));
    }

    public function test_duas_instancias_nao_podem_avancar_a_mesma_pausa_ao_mesmo_tempo(): void
    {
        $id = $this->store->create(self::PAUSE);
        $other = new RunStore($this->directory);
        $this->store->update($id, 2, function (array $state) use ($other, $id): array {
            self::assertSame(self::PAUSE, $state);
            try {
                $other->update($id, 2, fn () => self::fail('A segunda operação não deveria iniciar.'));
                self::fail('O avanço simultâneo foi aceito.');
            } catch (LogicException $error) {
                self::assertSame('Já existe uma operação neste ensaio.', $error->getMessage());
            }

            return ['step' => 3, 'next' => 'ended', 'continuation' => null];
        });
        self::assertSame(['step' => 3, 'next' => 'ended', 'continuation' => null], $other->read($id));
    }

    public function test_identificador_com_caminho_nao_da_acesso_a_pausa_existente(): void
    {
        $id = $this->store->create(self::PAUSE);
        $this->expectException(InvalidArgumentException::class);
        $this->store->read('./'.$id);
    }

    #[TestWith([''])]
    #[TestWith(['0123456789abcdef'])]
    public function test_identificador_invalido_ou_inexistente_nao_cria_arquivos(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        try {
            $this->store->update($id, 0, fn () => self::fail('O ensaio não existe.'));
        } finally {
            self::assertSame([], array_diff(scandir($this->directory), ['.', '..']));
        }
    }
}
