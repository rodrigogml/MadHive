<?php

declare(strict_types=1);

namespace App\Codex\Service;

/** Projeta apenas os campos públicos de account/rateLimits/read. Valores ausentes permanecem desconhecidos. */
final class CodexUsageProjection
{
    private const PLANS = [
        'free' => 'Free', 'go' => 'Go', 'plus' => 'Plus', 'pro' => 'Pro',
        'prolite' => 'Pro Lite', 'promax' => 'Pro Max', 'team' => 'Team',
        'self_serve_business_prolite' => 'Business Pro Lite', 'self_serve_business_usage_based' => 'Business por uso',
        'business' => 'Business', 'ent26' => 'Enterprise', 'enterprise_cbp_automation' => 'Enterprise Automation',
        'enterprise_cbp_usage_based' => 'Enterprise por uso', 'enterprise' => 'Enterprise',
        'edu' => 'Edu', 'edu_plus' => 'Edu Plus', 'edu_pro' => 'Edu Pro', 'sci' => 'Sci', 'sci_plus' => 'Sci Plus',
    ];

    private const WORKSPACE_LIMITS = ['workspace_owner_usage_limit_reached', 'workspace_member_usage_limit_reached'];

    private const DEPLETED = ['workspace_owner_credits_depleted', 'workspace_member_credits_depleted'];

    private const MAX_TIMESTAMP = 253_402_300_799;

    public function project(array $limits, int $now): array
    {
        $allowed = $limits['ordinaryUsageAllowed'] ?? null;
        $allowed = is_bool($allowed) ? $allowed : null;
        $coupons = $this->coupons($limits, $now);
        $buckets = [];
        foreach ($this->buckets($limits) as $key => $bucket) {
            $windows = $this->windows($bucket);
            $plan = $bucket['planType'] ?? null;
            $buckets[] = [
                'name' => $this->label($bucket['limitName'] ?? null, $coupons['ids'])
                    ?? $this->label($bucket['limitId'] ?? null, $coupons['ids'])
                    ?? $this->label($key, $coupons['ids'])
                    ?? 'Limite '.(count($buckets) + 1),
                'plan' => is_string($plan) ? (self::PLANS[$plan] ?? null) : null,
                'windows' => $windows,
                ...$this->balance(is_array($bucket['credits'] ?? null) ? $bucket['credits'] : []),
                'block_reason' => $this->blockReason($bucket, $windows, $allowed, $now),
            ];
            if (count($buckets) === 20) {
                break;
            }
        }
        $reasons = array_unique(array_filter(array_column($buckets, 'block_reason')));

        return [
            'buckets' => $buckets,
            'available_reset_credits' => $coupons['count'],
            'ordinary_usage_allowed' => $allowed,
            'ordinary_usage_block_reason' => $allowed === false ? (count($reasons) === 1 ? reset($reasons) : 'unknown') : null,
            'reset_credits' => $coupons['details'],
            'reset_window_exhausted' => $coupons['blocked'] === null,
            'reset_block_reason' => $coupons['blocked'],
        ];
    }

    /** Somente para uso no servidor. Repita a seleção com os dados atuais antes de confirmar o resgate. */
    public function redeemableId(array $limits, int $now): ?string
    {
        return $this->coupons($limits, $now)['id'];
    }

    private function buckets(array $limits, bool $windowsOnly = false): array
    {
        $fields = ['primary', 'secondary', 'rateLimitReachedType', 'spendControlReached'];
        if (! $windowsOnly) {
            array_push($fields, 'credits', 'planType');
        }
        $keys = array_flip($fields);
        $valid = static fn ($item) => is_array($item) && array_intersect_key($item, $keys) !== [];
        $groups = $limits['rateLimitsByLimitId'] ?? null;
        $modern = is_array($groups) && ! array_is_list($groups) ? array_filter($groups, $valid) : [];
        $legacy = $limits['rateLimits'] ?? null;

        return $modern ?: ($valid($legacy) ? [$legacy] : []);
    }

    private function label(mixed $value, array $ids, bool $coupon = false): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $text = $coupon ? preg_replace('/\s+/u', ' ', trim($value)) : trim($value);
        $pattern = $coupon ? '~\A[\p{L}\p{N} _().+/,;:!?%\-]{1,100}\z~u' : '~\A[\p{L}\p{N} _().+/\-]{1,72}\z~u';
        if ($text === null || ! preg_match($pattern, $text) || preg_match('/sk-|token|password|secret|api[ _-]?key|bearer|authorization|[a-z0-9]{33}/i', $text)) {
            return null;
        }
        foreach ($ids as $id) {
            if (str_contains($text, $id)) {
                return null;
            }
        }

        return ! $coupon && strtolower($text) === 'codex' ? 'Codex' : $text;
    }

    private function windows(array $bucket): array
    {
        $windows = [];
        foreach (['primary', 'secondary'] as $kind) {
            $window = $bucket[$kind] ?? null;
            if (! is_array($window)) {
                continue;
            }
            $percent = $window['usedPercent'] ?? null;
            $minutes = $window['windowDurationMins'] ?? null;
            $windows[] = [
                'kind' => $kind,
                'used_percent' => (is_int($percent) || is_float($percent)) && $percent >= 0 && $percent <= 1000 ? $percent : null,
                'duration_minutes' => is_int($minutes) && $minutes > 0 && $minutes <= 10 * 365 * 1440 ? $minutes : null,
                'resets_at' => $this->timestamp($window['resetsAt'] ?? null),
            ];
        }

        return $windows;
    }

    private function timestamp(mixed $value): ?int
    {
        return is_int($value) && $value >= 0 && $value <= self::MAX_TIMESTAMP ? $value : null;
    }

    private function balance(array $credits): array
    {
        $has = $credits['hasCredits'] ?? null;
        $unlimited = $credits['unlimited'] ?? null;
        $balance = $credits['balance'] ?? null;
        $valid = is_bool($has) && $unlimited === false && is_string($balance)
            && preg_match('/\A[0-9]{1,24}(?:\.[0-9]{1,16})?\z/', $balance) && ($has || trim($balance, '0.') === '');

        return [
            'has_credits' => is_bool($has) ? $has : null,
            'unlimited_credits' => is_bool($unlimited) ? $unlimited : null,
            'credit_balance' => $valid ? $balance : null,
        ];
    }

    private function blockReason(array $bucket, array $windows, ?bool $allowed, int $now): ?string
    {
        if (($bucket['spendControlReached'] ?? null) === true) {
            return 'spend_control';
        }
        $type = $bucket['rateLimitReachedType'] ?? null;
        if ($type !== null && $type !== 'rate_limit_reached') {
            return in_array($type, self::WORKSPACE_LIMITS, true) || in_array($type, self::DEPLETED, true) ? $type : null;
        }
        $full = array_filter($windows, static fn ($w) => $w['used_percent'] >= 100 && $w['resets_at'] > $now);
        if ($type === 'rate_limit_reached' || ($allowed === false && $full)) {
            return array_column($full, 'duration_minutes') === [7 * 1440] ? 'weekly_limit' : 'window_limit';
        }

        return null;
    }

    /** O Codex pode continuar informando consumo integral mesmo após a data prevista de renovação. */
    private function resetBlock(array $limits): ?string
    {
        if (($limits['ordinaryUsageAllowed'] ?? null) === true) {
            return 'O Codex ainda permite o uso incluído. Não há necessidade confirmada de renovar.';
        }
        $restriction = 'Há um bloqueio de gastos ou créditos que uma renovação de franquia pode não resolver.';
        $full = $depleted = false;
        foreach ($this->buckets($limits, windowsOnly: true) as $bucket) {
            $type = $bucket['rateLimitReachedType'] ?? null;
            if (($bucket['spendControlReached'] ?? null) === true || in_array($type, self::WORKSPACE_LIMITS, true)) {
                return $restriction;
            }
            $depleted = $depleted || in_array($type, self::DEPLETED, true);
            foreach ($this->windows($bucket) as $window) {
                if ($window['used_percent'] >= 100 && $window['resets_at'] !== null) {
                    $full = true;
                }
            }
        }

        return $full ? null : ($depleted ? $restriction : 'O Codex não confirmou uma janela esgotada para renovar.');
    }

    /** A lista parcial serve para consulta. O resgate exige contagem, dados e ordem de vencimento confirmados. */
    private function coupons(array $limits, int $now): array
    {
        $summary = is_array($limits['rateLimitResetCredits'] ?? null) ? $limits['rateLimitResetCredits'] : [];
        $count = $summary['availableCount'] ?? null;
        $count = is_int($count) && $count >= 0 && $count <= 1_000_000 ? $count : null;
        $rows = $summary['credits'] ?? null;
        $blocked = $this->resetBlock($limits);
        $ids = [];
        $id = null;
        $details = null;
        if (! is_array($rows) || ! array_is_list($rows) || ($rows === [] && $count > 0)) {
            return compact('count', 'blocked', 'ids', 'id', 'details');
        }

        $complete = true;
        $active = [];
        foreach ($rows as $index => $row) {
            if (! is_array($row)) {
                $complete = false;

                continue;
            }
            $key = $row['id'] ?? null;
            $identified = is_string($key) && preg_match('/\A(?:[^\p{C}\p{Z}]| ){1,512}\z/u', $key) === 1;
            if (is_string($key) && $key !== '') {
                if (isset($ids[$key])) {
                    $complete = false;
                }
                $ids[$key] = $key;
            }
            $status = $row['status'] ?? null;
            if ($status !== 'available') {
                $complete = $complete && in_array($status, ['redeeming', 'redeemed'], true);

                continue;
            }
            $expiry = $this->timestamp($row['expiresAt'] ?? null);
            if ($expiry !== null && $expiry <= $now) {
                continue;
            }
            $known = $expiry !== null || (array_key_exists('expiresAt', $row) && $row['expiresAt'] === null);
            $grant = $row['grantedAt'] ?? null;
            $complete = $complete && $identified && ($row['resetType'] ?? null) === 'codexRateLimits'
                && is_int($grant) && $grant >= 0 && $known;
            $active[] = [
                'index' => $index, 'expires_at' => $expiry, 'expiry_known' => $known,
                'order' => $expiry ?? ($known ? PHP_INT_MAX - 1 : PHP_INT_MAX),
            ];
        }
        usort($active, static fn ($a, $b) => $a['order'] <=> $b['order']);
        $details = [];
        foreach ($active as $offset => $entry) {
            $index = $entry['index'];
            $row = $rows[$index];
            $eligible = $offset === 0 && $blocked === null && $complete && count($active) === $count;
            if ($eligible) {
                $id = $row['id'];
            }
            $details[] = [
                'eligible' => $eligible,
                'title' => $this->label($row['title'] ?? null, $ids, coupon: true) ?? 'Cupom '.($index + 1),
                'status' => 'available',
                'expires_at' => $entry['expires_at'],
                'expiry_known' => $entry['expiry_known'],
            ];
        }

        return compact('count', 'blocked', 'ids', 'id', 'details');
    }
}
