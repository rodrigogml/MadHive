<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use UnexpectedValueException;

/** Produz um JSON Schema para validar o valor de um cartão já validado pelo leitor corporativo. */
final class CardAnswerSchema
{
    /**
     * A matriz usa os tamanhos e códigos dos eixos da resposta. Recalcule o schema ao alterá-los.
     *
     * @throws UnexpectedValueException Se o cartão contiver uma enumeração ainda não resolvida.
     */
    public static function forValue(object|array $answer, mixed $value): object
    {
        if (is_array($answer)) {
            $answer = json_decode(json_encode($answer, JSON_THROW_ON_ERROR), flags: JSON_THROW_ON_ERROR);
        }
        if (($answer->type ?? null) !== 'matrix') {
            return self::native($answer);
        }

        $dimensions = [];
        $sizes = [];
        $axes = is_array($value->dimensions ?? null) ? $value->dimensions : [];
        foreach ($answer->dimensions as $index => $axis) {
            $item = clone $axis;
            unset($item->id, $item->title);
            $properties = [
                'id' => (object) ['const' => $axis->id],
                'title' => (object) ['const' => $axis->title],
                'values' => (object) ['type' => 'array', 'items' => self::native($item), 'minItems' => 1, 'uniqueItems' => true],
            ];
            $values = $axes[$index]->values ?? null;
            $titles = $axis->openEnum ?? $axis->enum ?? null;
            if (is_object($titles)) {
                $labels = [];
                foreach (is_array($values) ? $values : [] as $code) {
                    if (is_string($code) && isset($titles->$code)) {
                        $labels[$code] = $titles->$code;
                    }
                }
                $properties['labels'] = (object) ['const' => (object) $labels];
            }
            $dimensions[] = self::record($properties);
            $sizes[] = is_array($values) ? count($values) : 0;
        }

        // Somente a célula pode estar pendente. Mesmo nesse caso, a posição é obrigatória.
        $cells = (object) ['anyOf' => [self::native($answer->cell), (object) ['type' => 'null']]];
        foreach (array_reverse($sizes) as $size) {
            $cells = (object) ['type' => 'array', 'minItems' => $size, 'maxItems' => $size, 'items' => $cells];
        }

        $matrix = self::record([
            'type' => (object) ['const' => 'matrix'],
            'dimensions' => (object) [
                'type' => 'array', 'minItems' => count($dimensions), 'maxItems' => count($dimensions),
                'prefixItems' => $dimensions,
            ],
            'cells' => $cells,
        ]);
        if (isset($answer->title)) {
            $matrix->title = $answer->title;
        }

        return $matrix;
    }

    /** Converte as enumerações em alternativas JSON Schema sem modificar o cartão original. */
    private static function native(object $answer): object
    {
        $schema = clone $answer;
        if (isset($answer->enum)) {
            if (is_string($answer->enum)) {
                throw new UnexpectedValueException('Resolva a referência de enum antes de validar a resposta.');
            }
            if (is_object($answer->enum)) {
                $schema->enum = array_keys((array) $answer->enum);
            }

            return $schema;
        }
        if (isset($answer->openEnum)) {
            if (! is_object($answer->openEnum)) {
                throw new UnexpectedValueException('Resolva a referência de openEnum antes de validar a resposta.');
            }
            // Limites e padrões de texto se aplicam à descrição livre, não aos códigos corporativos.
            unset($schema->openEnum, $schema->description, $schema->title);
            $other = (object) ['allOf' => [$schema, (object) ['pattern' => '\S']]];
            $options = (object) ['oneOf' => [
                (object) ['enum' => array_keys((array) $answer->openEnum)],
                self::record(['other' => $other]),
            ]];
            foreach (['title', 'description'] as $annotation) {
                if (isset($answer->$annotation)) {
                    $options->$annotation = $answer->$annotation;
                }
            }

            return $options;
        }
        if (isset($answer->properties)) {
            $schema->properties = (object) array_map(self::native(...), (array) $answer->properties);
        }
        if (isset($answer->items)) {
            $schema->items = self::native($answer->items);
        }
        if (isset($answer->oneOf)) {
            $schema->oneOf = array_map(self::native(...), $answer->oneOf);
        }

        return $schema;
    }

    private static function record(array $properties): object
    {
        return (object) [
            'type' => 'object', 'required' => array_keys($properties),
            'additionalProperties' => false, 'properties' => (object) $properties,
        ];
    }
}
