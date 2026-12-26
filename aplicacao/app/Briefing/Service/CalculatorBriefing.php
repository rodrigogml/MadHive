<?php

declare(strict_types=1);

namespace App\Briefing\Service;

use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** A referência pública identifica um cartão da revisão lida, nunca um arquivo arbitrário. */
final class CalculatorBriefing
{
    public const PROJECT = 'calculadora';

    public readonly string $revision;

    public readonly array $document;

    public function __construct()
    {
        $json = file_get_contents(config('madhive.briefing'));
        $this->revision = hash('sha256', $json);
        $this->document = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function card(?string $reference): ?array
    {
        if ($reference === null) {
            return null;
        }
        if (! preg_match('/^(topics\.\w+|contexts\.[a-z0-9-]+\.\w+)$/D', $reference)
            || ! is_array($card = Arr::get($this->document, $reference))) {
            throw ValidationException::withMessages(['reference' => 'O cartão indicado não existe neste Briefing.']);
        }

        return $card;
    }

    public function prepareWorkspace(): void
    {
        $dir = config('madhive.calculator_workspace') ?: config('madhive.workspace');
        if (! is_dir($dir) && ! mkdir($dir, 0700, true) && ! is_dir($dir)) {
            throw new RuntimeException('Não foi possível criar a pasta do ensaio.');
        }
        $target = $dir.'/briefing.json';
        if (! is_file($target)) {
            $copy = fopen($target, 'xb');
            try {
                stream_copy_to_stream(fopen(config('madhive.briefing'), 'rb'), $copy);
            } finally {
                fclose($copy);
            }
        }

        if (hash_file('sha256', $target) !== $this->revision) {
            throw new RuntimeException('A cópia da calculadora diverge da revisão de origem.');
        }
    }
}
