<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Codex\Service\CodexUsageProjection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

final class CodexUsageProjectionTest extends TestCase
{
    private const FULL = ['usedPercent' => 100, 'windowDurationMins' => 300, 'resetsAt' => 120];

    private const WEEK = ['usedPercent' => 112.5, 'windowDurationMins' => 10080, 'resetsAt' => 120];

    private const COUPON = [
        'id' => 'privado-1', 'status' => 'available', 'title' => 'Renovação',
        'resetType' => 'codexRateLimits', 'grantedAt' => 85, 'expiresAt' => 110,
    ];

    public function test_apenas_campos_publicos_com_dados_de_mais_de_um_limite(): void
    {
        $limits = [
            'ordinaryUsageAllowed' => false, 'accountId' => 'privado',
            'rateLimits' => ['primary' => self::FULL],
            'rateLimitsByLimitId' => [
                'codex' => ['planType' => 'pro', 'primary' => ['usedPercent' => 0] + self::FULL,
                    'secondary' => self::WEEK, 'internal' => 'privado'],
                'sk-privado' => [
                    'limitName' => '<p>privado</p>', 'planType' => 'privado', 'spendControlReached' => true,
                    'primary' => ['usedPercent' => true, 'windowDurationMins' => 0, 'resetsAt' => PHP_INT_MAX],
                    'secondary' => ['usedPercent' => 1000.1, 'windowDurationMins' => 4.5, 'resetsAt' => 120.5],
                ],
            ],
        ];
        $result = (new CodexUsageProjection)->project($limits, 100);
        $blank = ['used_percent' => null, 'duration_minutes' => null, 'resets_at' => null];
        $credits = ['has_credits' => null, 'unlimited_credits' => null, 'credit_balance' => null];
        self::assertSame([
            ['name' => 'Codex', 'plan' => 'Pro', 'windows' => [
                ['kind' => 'primary', 'used_percent' => 0, 'duration_minutes' => 300, 'resets_at' => 120],
                ['kind' => 'secondary', 'used_percent' => 112.5, 'duration_minutes' => 10080, 'resets_at' => 120],
            ], ...$credits, 'block_reason' => 'weekly_limit'],
            ['name' => 'Limite 2', 'plan' => null, 'windows' => [
                ['kind' => 'primary'] + $blank, ['kind' => 'secondary'] + $blank,
            ], ...$credits, 'block_reason' => 'spend_control'],
        ], $result['buckets']);
        self::assertSame('unknown', $result['ordinary_usage_block_reason']);
        self::assertStringNotContainsString('privado', json_encode($result, JSON_THROW_ON_ERROR));
    }

    public function test_limite_antigo_e_considerado_na_ausencia_de_grupos_validos(): void
    {
        $result = (new CodexUsageProjection)->project([
            'rateLimitsByLimitId' => ['codex' => null, 'aux' => ['campo' => 'valor']],
            'rateLimits' => ['limitId' => 'codex', 'primary' => self::FULL, 'planType' => 'self_serve_business_usage_based'],
            'ordinaryUsageAllowed' => 0,
        ], 100);
        self::assertSame('Codex', $result['buckets'][0]['name']);
        self::assertSame('Business por uso', $result['buckets'][0]['plan']);
        self::assertNull($result['ordinary_usage_allowed']);
        self::assertNull($result['ordinary_usage_block_reason']);
    }

    #[TestWith([true, false, '0.0000000000000001', '0.0000000000000001'])]
    #[TestWith([false, false, '0.00', '0.00'])]
    #[TestWith([true, true, '145.98', null])]
    #[TestWith([true, false, 'secret', null])]
    #[TestWith([false, false, '3.001', null])]
    #[TestWith([null, null, 99, null])]
    public function test_saldo_adicional_e_independente_da_contagem_de_cupons(?bool $has, ?bool $unlimited, mixed $balance, ?string $expected): void
    {
        $result = (new CodexUsageProjection)->project([
            'rateLimits' => ['credits' => ['hasCredits' => $has, 'unlimited' => $unlimited, 'balance' => $balance]],
            'rateLimitResetCredits' => ['availableCount' => 4, 'credits' => []],
        ], 100);
        self::assertSame($has, $result['buckets'][0]['has_credits']);
        self::assertSame($unlimited, $result['buckets'][0]['unlimited_credits']);
        self::assertSame($expected, $result['buckets'][0]['credit_balance']);
        self::assertSame(4, $result['available_reset_credits']);
        self::assertNull($result['reset_credits']);
    }

    public static function restrictions(): iterable
    {
        yield 'semanal' => [false, ['secondary' => self::WEEK], 'weekly_limit', true];
        yield 'simultâneas' => [false, ['secondary' => self::WEEK, 'primary' => self::FULL], 'window_limit', true];
        yield 'sem medição' => [false, ['rateLimitReachedType' => 'rate_limit_reached'], 'window_limit', false];
        yield 'gastos' => [false, ['primary' => self::FULL, 'spendControlReached' => true], 'spend_control', false];
        yield 'uso permitido' => [true, ['primary' => self::FULL], null, false];
        yield 'horário de renovação passou' => [false, ['primary' => ['resetsAt' => 99] + self::FULL], 'unknown', true];
        yield 'sem data' => [false, ['primary' => ['usedPercent' => 100]], 'unknown', false];
        yield 'desconhecido' => [false, ['rateLimitReachedType' => 'privado'], 'unknown', false];
        yield 'créditos sem janela' => [false, ['rateLimitReachedType' => 'workspace_owner_credits_depleted'], 'workspace_owner_credits_depleted', false];
        foreach (['owner', 'member'] as $member) {
            foreach (['usage_limit_reached', 'credits_depleted'] as $block) {
                $reason = "workspace_{$member}_{$block}";
                yield $reason => [false, ['secondary' => self::WEEK, 'rateLimitReachedType' => $reason], $reason, $block === 'credits_depleted'];
            }
        }
    }

    #[DataProvider('restrictions')]
    public function test_apenas_janela_esgotada_sem_impedimento_permite_resgate(bool $allowed, array $bucket, ?string $reason, bool $eligible): void
    {
        $projector = new CodexUsageProjection;
        $limits = [
            'ordinaryUsageAllowed' => $allowed, 'rateLimits' => $bucket,
            'rateLimitResetCredits' => ['availableCount' => 1, 'credits' => [self::COUPON]],
        ];
        $view = $projector->project($limits, 100);
        self::assertSame($reason, $view['ordinary_usage_block_reason']);
        self::assertSame($eligible, $view['reset_window_exhausted']);
        self::assertSame($eligible, $view['reset_block_reason'] === null);
        self::assertSame($eligible, $view['reset_credits'][0]['eligible']);
        self::assertSame($eligible ? 'privado-1' : null, $projector->redeemableId($limits, 100));
    }

    public function test_contagem_ausente_nao_equivale_a_zero_e_lista_ausente_nao_equivale_a_vazia(): void
    {
        $projector = new CodexUsageProjection;
        $empty = $projector->project([], 100);
        self::assertSame([], $empty['buckets']);
        self::assertNull($empty['available_reset_credits']);
        self::assertNull($empty['reset_credits']);
        $invalid = $projector->project(['rateLimitResetCredits' => ['availableCount' => true, 'credits' => []]], 100);
        self::assertNull($invalid['available_reset_credits']);
        self::assertSame([], $invalid['reset_credits']);
    }

    public function test_ordena_por_vencimento_e_desempata_pela_posicao_sem_revelar_ids(): void
    {
        $projector = new CodexUsageProjection;
        $limits = [
            'rateLimits' => ['limitName' => 'privado-1', 'primary' => self::FULL],
            'rateLimitResetCredits' => ['availableCount' => 3, 'credits' => [
                ['expiresAt' => null, 'title' => 'privado-2'] + self::COUPON,
                ['id' => 'privado-2', 'title' => "  Renova   agora! \n"] + self::COUPON,
                ['id' => 'privado-3', 'title' => 'sk-secret'] + self::COUPON,
                ['id' => 'privado-4', 'expiresAt' => 100] + self::COUPON,
                ['id' => 'privado-5', 'status' => 'redeemed'] + self::COUPON,
                ['id' => 'privado-6', 'status' => 'redeeming'] + self::COUPON,
            ]],
        ];
        $view = $projector->project($limits, 100);
        self::assertSame(['Renova agora!', 'Cupom 3', 'Cupom 1'], array_column($view['reset_credits'], 'title'));
        self::assertSame([true, false, false], array_column($view['reset_credits'], 'eligible'));
        self::assertSame([110, 110, null], array_column($view['reset_credits'], 'expires_at'));
        self::assertTrue($view['reset_credits'][2]['expiry_known']);
        self::assertStringNotContainsString('privado', json_encode($view, JSON_THROW_ON_ERROR));
        self::assertSame('privado-2', $projector->redeemableId($limits, 100));
        self::assertNull($projector->redeemableId($limits, 110));
    }

    #[TestWith([2, []])]
    #[TestWith([1, [null]])]
    #[TestWith([1, [['id' => 'privado-1', 'status' => 'redeemed']]])]
    #[TestWith([1, [['status' => 'desconhecido']]])]
    #[TestWith([2, [['id' => 'privado-2', 'status' => 'available', 'resetType' => 'codexRateLimits', 'grantedAt' => 20]]])]
    public function test_lista_incompleta_ou_ambigua_impede_resgate(int $count, array $other): void
    {
        $projector = new CodexUsageProjection;
        $limits = [
            'rateLimits' => ['primary' => self::FULL],
            'rateLimitResetCredits' => ['availableCount' => $count, 'credits' => [self::COUPON, ...$other]],
        ];
        $view = $projector->project($limits, 100);
        self::assertFalse($view['reset_credits'][0]['eligible']);
        self::assertNull($projector->redeemableId($limits, 100));
        if (isset($view['reset_credits'][1])) {
            self::assertFalse($view['reset_credits'][1]['expiry_known']);
        }
    }

    public function test_considera_todos_os_bloqueios_mesmo_fora_dos_vinte_grupos_visiveis(): void
    {
        $groups = [];
        for ($index = 1; $index <= 20; $index++) {
            $groups["grupo-$index"] = ['primary' => self::FULL];
        }
        $groups['outro'] = ['spendControlReached' => true];
        $result = (new CodexUsageProjection)->project(['rateLimitsByLimitId' => $groups], 100);
        self::assertCount(20, $result['buckets']);
        self::assertFalse($result['reset_window_exhausted']);
    }

    #[TestWith([['expiresAt' => 253_402_300_800]])]
    #[TestWith([['id' => "cupom\nprivado"]])]
    #[TestWith([['id' => null]])]
    #[TestWith([['grantedAt' => -1]])]
    #[TestWith([['resetType' => 'outro']])]
    public function test_resgate_exige_cupom_valido(array $changes): void
    {
        $limits = [
            'rateLimits' => ['primary' => self::FULL],
            'rateLimitResetCredits' => ['availableCount' => 1, 'credits' => [$changes + self::COUPON]],
        ];
        $projector = new CodexUsageProjection;
        self::assertNull($projector->redeemableId($limits, 100));
        self::assertFalse($projector->project($limits, 100)['reset_credits'][0]['eligible']);
    }
}
