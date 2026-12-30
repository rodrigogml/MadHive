<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Execution\Service\CreatorQuestion;
use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\InputValidationError;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\Exception\SessionNotFoundError;
use BigHeads\Executor\ExecutionBackend;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Fixtures\HexaBriefing;

final class SpecialistExecutorTest extends TestCase
{
    private const CATALOG = __DIR__.'/../../../specialists';

    public function test_resposta_avulsa_nao_inicia_outra_execucao(): void
    {
        $transport = $this->createMock(ExecutionBackend::class);
        $transport->expects(self::never())->method('run');
        $executor = new SpecialistExecutor(self::CATALOG, $transport);
        $this->expectException(InputValidationError::class);
        $executor->run(HexaBriefing::request(['request' => 'Dividir?']), 'Resposta');
    }

    public function test_reconstrucao_de_pausa_sem_sessao_depende_de_decisao_do_consumidor(): void
    {
        $transport = $this->createMock(ExecutionBackend::class);
        $transport->expects(self::once())->method('run')->willReturn(new BackendResult(
            '{"result":{"status":"continue"},"summary":"Análise em andamento."}',
        ));
        $executor = new SpecialistExecutor(self::CATALOG, $transport);
        $result = $executor->run(HexaBriefing::request(['request' => 'Dividir?']));
        self::assertSame([], $executor->activity());
        $this->expectException(SessionNotFoundError::class);
        $executor->run($result->continuation);
    }

    public static function unsupportedMessages(): iterable
    {
        yield 'ausente' => [null];
        yield 'texto sem blocos' => ['Um pedido'];
        yield 'lista vazia' => [(object) ['blocks' => []]];
        $question = ['type' => 'question', 'question' => 'Qual?', 'multiple' => false, 'free_text' => true,
            'options' => [['id' => 'a', 'label' => 'A'], ['id' => 'b', 'label' => 'B']]];
        yield 'pergunta intermediária' => [(object) ['blocks' => [$question, ['type' => 'text', 'text' => 'Outro assunto']]]];
        $question['options'][1]['id'] = 'a';
        yield 'opção ambígua' => [(object) ['blocks' => [$question]]];
    }

    #[DataProvider('unsupportedMessages')]
    public function test_canal_exige_blocos_com_uma_unica_pergunta_final_sem_ambiguidades(mixed $message): void
    {
        $this->expectException(OutputValidationError::class);
        new CreatorQuestion($message);
    }
}
