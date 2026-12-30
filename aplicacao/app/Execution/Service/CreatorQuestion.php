<?php

declare(strict_types=1);

namespace App\Execution\Service;

use BigHeads\Executor\Exception\OutputValidationError;
use stdClass;

/** Projeta os blocos validados pelo BigHeads para o chat e para leitores de texto simples. */
final readonly class CreatorQuestion
{
    public array $blocks;

    public string $text;

    public function __construct(mixed $message)
    {
        if (! $message instanceof stdClass || empty($message->blocks)) {
            throw new OutputValidationError('A mensagem para o criador exige blocos de resposta.');
        }
        $this->blocks = json_decode(json_encode($message->blocks, JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
        $lines = [];
        foreach ($this->blocks as $index => $block) {
            if ($block['type'] === 'text') {
                $lines[] = $block['text'];

                continue;
            }
            $ids = array_column($block['options'], 'id');
            if ($index !== array_key_last($this->blocks) || count(array_unique($ids)) !== count($ids)) {
                throw new OutputValidationError('Envie uma única pergunta ao final e identifique cada opção uma vez.');
            }
            $lines[] = $block['question'];
        }
        $this->text = implode("\n\n", $lines);
    }
}
