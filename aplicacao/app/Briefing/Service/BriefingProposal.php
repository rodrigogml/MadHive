<?php

declare(strict_types=1);

namespace App\Briefing\Service;

use BigHeads\Executor\Exception\OutputValidationError;
use Opis\JsonSchema\Validator;

/** Produz a comparação de uma proposta validada, sem expor o repertório nem alterar a revisão de origem. */
final class BriefingProposal
{
    /**
     * @param  array  $cards  Cartões enviados pelo serviço quando a entrevista começou.
     * @param  array  $outputs  Saída já validada pelo executor do especialista.
     *
     * @throws OutputValidationError Se a proposta sair do recorte ou gerar um documento incompatível.
     */
    public function compare(CalculatorBriefing $briefing, array $cards, array $outputs): array
    {
        if ($outputs['revision'] !== $briefing->revision) {
            throw new OutputValidationError('A proposta pertence a outra revisão do Briefing.');
        }

        $changes = [];
        $remaining = array_column($cards, null, 'path');
        $candidate = $briefing->document;
        $seen = [];
        foreach ($outputs['changes'] as $item) {
            $path = $item['path'];
            $card = $remaining[$path] ?? null;
            if (! $card || isset($seen[$path])) {
                throw new OutputValidationError('A proposta repete uma decisão ou sai dos cartões enviados.');
            }

            // Apenas o vínculo de confiança pode apontar para uma decisão existente.
            $target = &$candidate;
            foreach (explode('/', substr($card['path'], 1)) as $segment) {
                $key = strtr($segment, ['~1' => '/', '~0' => '~']);
                if (! is_array($target) || ! array_key_exists($key, $target)) {
                    throw new OutputValidationError('A decisão não existe nesta revisão.');
                }
                $target = &$target[$key];
            }
            $seen[$path] = true;
            $before = $target;
            $after = $item['decision'];
            if ($before !== $card['current'] || $before['status'] === 'not_applicable') {
                throw new OutputValidationError('A decisão de origem diverge do cartão apresentado.');
            }
            if ($before['status'] === $after['status']
                && ($before['status'] === 'confirmed' ? $before['value'] === $after['value'] : $before === $after)) {
                unset($target);

                continue;
            }

            $changes[] = ['path' => $path, 'title' => $card['title'], 'before' => $before, 'after' => $after];
            $target = $after;
            unset($target, $remaining[$path]);
            if ($after['status'] === 'pending') {
                $candidate['coverage'] = 'partial';
            }
        }
        if ($changes === []) {
            throw new OutputValidationError('Nenhuma decisão mudou.');
        }
        $schema = json_decode(file_get_contents(base_path('../docs/discovery/descoberta.schema.json')), flags: JSON_THROW_ON_ERROR);
        $document = json_decode(json_encode($candidate, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        if (! (new Validator)->validate($document, $schema)->isValid()) {
            throw new OutputValidationError('A proposta não respeita o contrato do Briefing.');
        }

        return [
            'revision' => $briefing->revision,
            'changes' => $changes,
            'preserved' => array_values(array_map(static fn (array $card) => [
                'path' => $card['path'], 'title' => $card['title'], 'current' => $card['current'],
            ], $remaining)),
        ];
    }
}
