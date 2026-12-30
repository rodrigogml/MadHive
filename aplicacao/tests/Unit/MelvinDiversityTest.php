<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Execution\Service\SpecialistExecutor;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\PreparedCall;
use InvalidArgumentException;
use MadHive\KnowledgeLab\Diversity;
use MadHive\KnowledgeLab\Exploration;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

require_once __DIR__.'/../../../tools/knowledge-lab/Exploration.php';

final class MelvinDiversityTest extends TestCase
{
    #[TestWith([2])]
    #[TestWith([3])]
    #[TestWith([4])]
    #[TestWith([5])]
    public function test_each_axis_varies_within_the_round(int $count): void
    {
        $seeds = Diversity::seeds($count);
        self::assertTrue(array_is_list($seeds));
        self::assertCount($count, array_unique($seeds));
        $suggestions = array_map(Diversity::suggestions(...), $seeds);
        foreach ($seeds as $seed) {
            self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $seed);
        }
        foreach (['Atividade', 'Origem', 'Ambiente', 'Familiaridade técnica'] as $axis) {
            self::assertCount($count, array_unique(array_column($suggestions, $axis)));
        }
        $types = array_count_values(array_column($suggestions, 'Cliente'));
        self::assertCount(2, $types);
        self::assertLessThanOrEqual(1, max($types) - min($types));
    }

    #[TestWith([1])]
    #[TestWith([6])]
    public function test_rejects_counts_outside_the_round_limits(int $count): void
    {
        $this->expectException(InvalidArgumentException::class);
        Diversity::seeds($count);
    }

    public function test_each_digit_can_change_one_dimension_without_changing_the_other_four(): void
    {
        $seed = '0000000000000000';
        $base = Diversity::suggestions($seed);
        self::assertCount(5, $base);
        foreach (array_keys($base) as $digit => $axis) {
            $other = $seed;
            $other[$digit] = 'f';
            self::assertSame([$axis], array_keys(array_diff_assoc($base, Diversity::suggestions($other))));
        }
        self::assertSame($base, Diversity::suggestions('00000fffffffffff'));
        self::assertSame([], Diversity::suggestions('identificador-anterior'));
    }

    public function test_single_start_keeps_the_same_private_input_shape(): void
    {
        $state = (new Exploration)->start([], 3);
        self::assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $state['seed']);
        self::assertSame([], $state['memory']);
        self::assertSame([], $state['history']);
    }

    public function test_only_melvins_first_call_receives_the_suggestions_and_keeps_the_seed_on_resume(): void
    {
        $seed = Diversity::seeds(2)[0];
        $calls = [];
        $transport = $this->createMock(ExecutionBackend::class);
        $transport->expects(self::exactly(2))->method('run')->willReturnCallback(
            function (PreparedCall $call) use (&$calls): BackendResult {
                $calls[] = $call->request;

                return new BackendResult('{"result":{"status":"completed","outcome":"improvised","outputs":{"notes":["Nota privada"]}},"summary":"Fala do cliente."}');
            }
        );
        $executor = new SpecialistExecutor(__DIR__.'/../../../specialists', $transport);
        $lab = new Exploration;
        $state = $lab->advance($lab->start([], 3, $seed), $executor);
        $state['history'][] = ['role' => 'discovery', 'text' => 'Em que contexto?'];
        $state['next'] = 'client';
        $lab->advance($state, $executor);

        [$opening, $resume] = $calls;
        self::assertSame('mh-melvin-client-simulator', $opening->specialistId);
        self::assertSame(['seed' => $seed, 'memory' => [], 'history' => []], (array) $opening->inputs());
        foreach (Diversity::suggestions($seed) as $option) {
            self::assertStringContainsString($option, implode(' ', $opening->developerInstructions));
        }
        self::assertSame([], $resume->developerInstructions);
        self::assertSame($seed, $resume->inputs()->seed);
        self::assertSame(['Nota privada'], $resume->inputs()->memory);
    }
}
