<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use Random\Randomizer;

/** Cada um dos cinco primeiros dígitos da semente representa um eixo independente da abertura. */
final class Diversity
{
    private const AXES = [
        'Atividade' => [
            'criar ou expressar algo', 'investigar, calcular ou simular',
            'comunicar ou colaborar', 'jogar, aprender ou experimentar',
            'automatizar ou controlar um processo físico', 'preservar ou recuperar informações',
            'organizar ou operar recursos', 'observar ou interpretar mudanças',
        ],
        'Cliente' => ['pessoa física em nome próprio', 'representante de uma organização'],
        'Origem' => [
            'iniciativa inédita', 'prática manual', 'evolução de software existente',
            'convivência com um sistema atípico em operação', 'substituição de uma solução em uso',
            'retomada de iniciativa interrompida', 'mudança nas condições de uso', 'ideia em experimentação',
        ],
        'Ambiente' => [
            'em trânsito', 'em posto fixo', 'em locais alternados', 'em campo',
            'em espaço compartilhado', 'em ambiente especializado', 'em ambiente virtual', 'junto a equipamento dedicado',
        ],
        'Familiaridade técnica' => [
            'primeiros contatos com tecnologia', 'uso cotidiano básico', 'uso avançado de ferramentas de um nicho',
            'experiência prática com equipamentos', 'configuração de sistemas', 'desenvolvimento de software',
            'experiência em operação de infraestrutura', 'autodidata em ferramentas digitais',
        ],
    ];

    /** @return list<string> Sementes privadas, uma por entrevista da rodada. */
    public static function seeds(int $count): array
    {
        if ($count < 2 || $count > 5) {
            throw new InvalidArgumentException('Escolha entre 2 e 5 entrevistas para a rodada.');
        }

        $random = new Randomizer;
        $seeds = array_map(fn () => bin2hex(random_bytes(8)), range(1, $count));
        foreach (array_values(self::AXES) as $position => $options) {
            $groups = [];
            foreach (str_split('0123456789abcdef') as $digit) {
                $groups[self::option($digit, $options)][] = $digit;
            }
            // Sorteie cada eixo em separado e distribua as repetições necessárias por igual.
            $groups = $random->shuffleArray($groups);
            foreach ($random->shuffleArray(array_keys($seeds)) as $index => $row) {
                $digits = $groups[$index % count($groups)];
                $seeds[$row][$position] = $digits[$random->getInt(0, count($digits) - 1)];
            }
        }

        return $seeds;
    }

    /** @return array<string, string> As sugestões só se aplicam antes da primeira fala. */
    public static function suggestions(string $seed): array
    {
        if (! preg_match('/\A[0-9a-f]{16}\z/i', $seed)) {
            return [];
        }

        $suggestions = [];
        $position = 0;
        foreach (self::AXES as $axis => $options) {
            $suggestions[$axis] = self::option($seed[$position++], $options);
        }

        return $suggestions;
    }

    private static function option(string $digit, array $options): string
    {
        return $options[intdiv(hexdec($digit) * count($options), 16)];
    }
}
