<?php

declare(strict_types=1);

namespace App\Codex\Service;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Consulta a franquia do perfil ativo e vincula cada confirmação a um único cupom desse perfil. */
final readonly class CodexUsage
{
    public function __construct(private CodexAuthClient $client, private CodexUsageProjection $projection) {}

    public function read(string $path, string $installation, string $owner): array
    {
        $snapshot = $this->client->usage($path);
        $account = $snapshot['account'] ?? [];
        if (! array_key_exists('account', $account)) {
            return ['status' => 'unavailable'];
        }
        if ($account['account'] === null && ($account['requiresOpenaiAuth'] ?? true)) {
            return ['status' => 'signed_out'];
        }
        if (($account['account']['type'] ?? null) !== 'chatgpt') {
            return ['status' => 'unsupported'];
        }
        if (! isset($snapshot['limits'])) {
            return ['status' => 'unavailable'];
        }

        $now = now()->timestamp;
        $data = $this->projection->project($snapshot['limits'], $now);
        foreach ($data['reset_credits'] ?? [] as $index => $credit) {
            $selection = null;
            if ($credit['eligible']) {
                $candidate = $this->candidate($snapshot, $now);
                if ($candidate !== null) {
                    $selection = (string) Str::uuid();
                    Cache::put($this->key($owner, $selection), [$installation, $candidate['fingerprint']], 600);
                }
            }
            unset($data['reset_credits'][$index]['eligible']);
            $data['reset_credits'][$index]['selection'] = $selection;
        }

        return ['status' => 'available', ...$data];
    }

    /** O controlador serializa esta operação com trocas de conta e de instalação. Nunca repete um resgate. */
    public function redeem(string $path, string $installation, string $owner, string $selection): array
    {
        $confirmed = Cache::pull($this->key($owner, $selection));
        abort_unless($confirmed && $confirmed[0] === $installation, 409, 'A confirmação expirou. Consulte a franquia novamente.');
        $snapshot = $this->client->usage($path);
        $candidate = $this->candidate($snapshot, now()->timestamp);
        abort_unless($candidate && $candidate['fingerprint'] === $confirmed[1], 409,
            'A conta, a franquia ou o cupom mudou. Confira os limites antes de continuar.');

        return match ($this->client->redeem($path, $candidate['id'])) {
            'reset' => ['message' => 'Renovação extra da franquia aplicada.'],
            'alreadyRedeemed' => ['message' => 'O cupom já havia sido resgatado.'],
            'nothingToReset' => abort(409, 'Nenhuma janela da franquia precisa de renovação.'),
            'noCredit' => abort(409, 'O Codex não encontrou cupons disponíveis.'),
            default => abort(502, 'O Codex não confirmou o resgate. Confira a franquia antes de tentar novamente.'),
        };
    }

    private function key(string $owner, string $selection): string
    {
        return 'codex.usage.'.$owner.'.'.$selection;
    }

    /** A confirmação não pode ser reaproveitada para a próxima renovação nem para outra conta. */
    private function candidate(array $snapshot, int $now): ?array
    {
        $account = $snapshot['account']['account'] ?? null;
        $limits = $snapshot['limits'] ?? [];
        if (($account['type'] ?? null) !== 'chatgpt') {
            return null;
        }
        $accountId = $limits['accountId'] ?? null;
        $email = $account['email'] ?? null;
        if ((! is_string($accountId) || trim($accountId) === '') && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $id = $this->projection->redeemableId($limits, $now);
        if ($id === null) {
            return null;
        }

        return ['id' => $id, 'fingerprint' => hash('sha256', serialize([$accountId, $email, $id]))];
    }
}
