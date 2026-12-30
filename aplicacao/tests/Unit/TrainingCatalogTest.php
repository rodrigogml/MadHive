<?php

declare(strict_types=1);

namespace Tests\Unit;

use BigHeads\Executor\Exception\CatalogError;
use BigHeads\Executor\SpecialistCatalog;
use Illuminate\Filesystem\Filesystem;
use InvalidArgumentException;
use MadHive\KnowledgeLab\TrainingCatalog;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/tutor/TrainingCatalog.php';

/** O pacote de prova contém dados privados até fora de tests/ para detectar cópias indiscriminadas. */
final class TrainingCatalogTest extends TestCase
{
    private const INSTRUCTIONS = "Revise [o guia](references/guia.md#exemplo).\r\nLeia .* com atenção. Leia aaa.\r\n";

    private string $root;

    private string $source;

    private string $private;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir().'/mh-training-'.bin2hex(random_bytes(12));
        $this->source = $this->root.'/mh-aluno';
        $this->private = $this->root.'/aula/catalogos';
        mkdir($this->source.'/references', 0700, true);
        mkdir($this->source.'/tests/behavior', 0700, true);
        file_put_contents($this->source.'/specialist.toml', <<<'TOML'
            [specialist]
            id = "mh-aluno"
            name = "Aluno"
            short_description = "Confere a redação do pedido."
            version = 1
            [[works]]
            id = "review"
            category = "audit"
            description = "Conferir o pedido."
            startup_prompt = "Revise."
            [[works.outcomes]]
            id = "checked"
            description = "Conferido."
            TOML);
        file_put_contents($this->source.'/specialist.md', self::INSTRUCTIONS);
        file_put_contents($this->source.'/references/guia.md', 'Instrução de apoio.');
        foreach (['input-schema.review.json', 'output-schema.json'] as $name) {
            file_put_contents($this->source.'/'.$name, '{"type":"object"}');
        }
        foreach (['tests/behavior/suite.json', 'gabarito.json', 'input-schema.privado.json', 'references/parecer.md', 'notas.md'] as $name) {
            file_put_contents($this->source.'/'.$name, 'Privado');
        }
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->root);
    }

    public function test_bigheads_recebe_um_pacote_sem_provas_nem_arquivos_avulsos(): void
    {
        $first = TrainingCatalog::create($this->private, $this->source);
        file_put_contents($this->source.'/tests/behavior/suite.json', 'Nova prova privada');
        $second = TrainingCatalog::create($this->private, $this->source);

        self::assertNotSame($first->id(), $second->id());
        self::assertNotSame($first->catalog(), $second->catalog());
        self::assertSame(realpath($this->private), dirname($first->catalog()));
        self::assertSame($first->revision(), $second->revision());
        self::assertMatchesRegularExpression('/^[a-f0-9]{64}$/D', $first->revision());
        $specialists = (new SpecialistCatalog($first->catalog()))->listSpecialists();
        self::assertSame(['mh-aluno'], array_column($specialists, 'id'));
        self::assertSame(self::INSTRUCTIONS, $specialists[0]->instructions);
        $package = $specialists[0]->directory;
        self::assertSame(['.', '..', 'input-schema.review.json', 'output-schema.json', 'references', 'specialist.md', 'specialist.toml'], scandir($package));
        self::assertSame(['.', '..', 'guia.md'], scandir($package.'/references'));
        self::assertSame('Instrução de apoio.', file_get_contents($package.'/references/guia.md'));
    }

    public function test_cada_edicao_parte_da_copia_exata_e_permite_retomar_sem_a_origem(): void
    {
        $original = TrainingCatalog::create($this->private, $this->source);
        $candidate = $original->revise($original->revision(), '.*', '$1 ou $2');
        self::assertNotSame($original->catalog(), $candidate->catalog());
        self::assertNotSame($original->revision(), $candidate->revision());
        self::assertSame(self::INSTRUCTIONS, $original->instructions());
        self::assertSame(self::INSTRUCTIONS, file_get_contents($this->source.'/specialist.md'));
        self::assertSame('Privado', file_get_contents($this->source.'/tests/behavior/suite.json'));
        foreach (['specialist.toml', 'input-schema.review.json', 'output-schema.json', 'references/guia.md'] as $file) {
            self::assertFileEquals($this->source.'/'.$file, $candidate->catalog().'/mh-aluno/'.$file);
        }

        rename($this->source, $this->root.'/fora');
        $resumed = TrainingCatalog::resume($this->private, $candidate->id(), $candidate->revision());
        self::assertSame($candidate->catalog(), $resumed->catalog());
        self::assertSame(str_replace('.*', '$1 ou $2', self::INSTRUCTIONS), $resumed->instructions());
        $next = $resumed->revise($candidate->revision(), 'Leia aaa.', 'Conclua.');
        self::assertSame(str_replace('Leia aaa.', 'Conclua.', $candidate->instructions()), $next->instructions());
        self::assertSame(self::INSTRUCTIONS, $original->instructions());
    }

    public function test_especialista_sem_referencias_dispensa_diretorio_e_nao_importa_pareceres(): void
    {
        file_put_contents($this->source.'/specialist.md', 'Faça a revisão.');
        $catalog = TrainingCatalog::create($this->private, $this->source);
        self::assertDirectoryDoesNotExist($catalog->catalog().'/mh-aluno/references');
        $next = $catalog->revise($catalog->revision(), 'Faça', 'Inicie');
        self::assertSame('Inicie a revisão.', $next->instructions());
    }

    #[TestWith(['', 'texto'])]
    #[TestWith(['   ', 'texto'])]
    #[TestWith(['Leia', 'texto'])]
    #[TestWith(['aa', 'texto'])]
    #[TestWith(['ausente', 'texto'])]
    #[TestWith(['atenção', 'atenção'])]
    #[TestWith(['atenção', ''])]
    #[TestWith(['atenção', "\xef\xbb\xbftexto"])]
    #[TestWith(['atenção', "texto\0"])]
    #[TestWith(['atenção', "\xff"])]
    #[TestWith([self::INSTRUCTIONS, "\n"])]
    public function test_edicao_ambigua_ou_invalida_nao_gera_outra_copia(string $before, string $after): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $this->expectException(InvalidArgumentException::class);
        try {
            $catalog->revise($catalog->revision(), $before, $after);
        } finally {
            self::assertSame(self::INSTRUCTIONS, $catalog->instructions());
            self::assertSame(['.', '..', $catalog->id()], scandir($this->private));
        }
    }

    #[TestWith(['resume'])]
    #[TestWith(['revise'])]
    public function test_nao_aceita_revisao_de_outra_versao(string $action): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        file_put_contents($this->source.'/references/guia.md', 'Outra orientação.');
        $other = TrainingCatalog::create($this->private, $this->source);
        self::assertNotSame($catalog->revision(), $other->revision());
        $this->expectException(UnexpectedValueException::class);
        if ($action === 'resume') {
            TrainingCatalog::resume($this->private, $catalog->id(), $other->revision());
        } else {
            $catalog->revise($other->revision(), 'atenção', 'cuidado');
        }
    }

    #[TestWith(['catalog', 'mh-aluno/specialist.toml'])]
    #[TestWith(['instructions', 'mh-aluno/specialist.md'])]
    #[TestWith(['revision', 'mh-aluno/input-schema.review.json'])]
    #[TestWith(['resume', 'mh-aluno/output-schema.json'])]
    #[TestWith(['revise', 'mh-aluno/references/guia.md'])]
    #[TestWith(['catalog', 'mh-aluno/gabarito.json'])]
    #[TestWith(['catalog', 'mh-aluno/references/extra.md'])]
    #[TestWith(['catalog', 'outro'])]
    public function test_qualquer_adulteracao_invalida_o_catalogo(string $action, string $file): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $revision = $catalog->revision();
        file_put_contents($catalog->catalog().'/'.$file, 'Conteúdo externo.');
        $this->expectException(UnexpectedValueException::class);
        match ($action) {
            'resume' => TrainingCatalog::resume($this->private, $catalog->id(), $revision),
            'revise' => $catalog->revise($revision, 'atenção', 'cuidado'),
            default => $catalog->{$action}(),
        };
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_vinculo_fisico_ate_com_conteudo_identico_impede_leitura(bool $atSource): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $package = $atSource ? $this->source : $catalog->catalog().'/mh-aluno';
        self::assertTrue(link($package.'/references/guia.md', $this->root.'/alias.md'));
        $this->expectException(UnexpectedValueException::class);
        if ($atSource) {
            TrainingCatalog::create($this->private, $this->source);
        } else {
            $catalog->catalog();
        }
    }

    #[TestWith(['../mh-aluno'])]
    #[TestWith([''])]
    #[TestWith(["00000000000000000000000000000000\n"])]
    public function test_retomada_nao_aceita_um_caminho_como_identificador(string $id): void
    {
        $this->expectException(InvalidArgumentException::class);
        TrainingCatalog::resume($this->private, $id, str_repeat('0', 64));
    }

    public function test_nao_cria_area_privada_dentro_do_pacote_de_origem(): void
    {
        $this->expectException(UnexpectedValueException::class);
        try {
            TrainingCatalog::create($this->source.'/tests/../privada', $this->source);
        } finally {
            self::assertDirectoryDoesNotExist($this->source.'/privada');
        }
    }

    public function test_referencia_nao_pode_escapar_do_pacote(): void
    {
        file_put_contents($this->source.'/specialist.md', '[Teste](references/../notas.md)');
        $this->expectException(UnexpectedValueException::class);
        TrainingCatalog::create($this->private, $this->source);
    }

    public function test_edicao_nao_importa_uma_referencia_privada(): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $this->expectException(UnexpectedValueException::class);
        $catalog->revise($catalog->revision(), 'guia.md', 'parecer.md');
    }

    #[TestWith([''])]
    #[TestWith(["pasta\0extra"])]
    #[TestWith(['php://memory'])]
    #[TestWith(['php://'])]
    #[TestWith(['C:relativa'])]
    #[TestWith(['//externa/pasta'])]
    public function test_rejeita_raiz_vazia_ou_externa(string $privateRoot): void
    {
        $this->expectException(UnexpectedValueException::class);
        TrainingCatalog::create($privateRoot, $this->source);
    }

    public function test_copia_ausente_nao_pode_ser_recriada_na_retomada(): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $revision = $catalog->revision();
        rename($catalog->catalog(), $this->root.'/fora');
        $this->expectException(UnexpectedValueException::class);
        TrainingCatalog::resume($this->private, $catalog->id(), $revision);
    }

    public function test_remocao_da_unica_referencia_invalida_a_copia(): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        unlink($catalog->catalog().'/mh-aluno/references/guia.md');
        $this->expectException(UnexpectedValueException::class);
        $catalog->instructions();
    }

    public function test_troca_de_nome_invalida_a_copia_mesmo_quando_os_bytes_sao_os_mesmos(): void
    {
        $catalog = TrainingCatalog::create($this->private, $this->source);
        $references = $catalog->catalog().'/mh-aluno/references';
        rename($references.'/guia.md', $references.'/outro.md');
        $this->expectException(UnexpectedValueException::class);
        $catalog->instructions();
    }

    public function test_contrato_incompleto_nao_reserva_catalogo(): void
    {
        unlink($this->source.'/input-schema.review.json');
        $this->expectException(CatalogError::class);
        try {
            TrainingCatalog::create($this->private, $this->source);
        } finally {
            self::assertDirectoryDoesNotExist($this->private);
        }
    }
}
