<?php

declare(strict_types=1);

namespace App\Knowledge\Service;

use App\Knowledge\ValueObject\NavigationStage;

/** Verifica os vínculos explícitos da navegação sem interpretar as condições de um projeto. */
final class NavigationDependencies
{
    /** @return list<array{severity:string, code:string, message:string}> */
    public function check(array $paths, array $cards): array
    {
        $available = array_fill_keys(array_column($cards, 'id'), true);
        $issues = $edges = $options = $stages = [];
        foreach ($paths as $id => $positions) {
            $options[$id] = [];
            foreach ($positions as $path) {
                $leaf = array_pop($path)['card'];
                $dependencies = $leaf['dependsOn'] ?? [];
                $place = implode(' › ', [...array_column($path, 'id'), $id]);
                $stage = NavigationStage::forPosition($path, $leaf);
                if ($stage === null) {
                    $issues[] = ['severity' => 'error', 'code' => 'stage.missing',
                        'message' => "$place · Defina a fase do cartão, do grupo ou da dimensão."];
                }
                $excluded = array_any([...$path, $leaf], static fn (array $node) => ($node['conditions']['applicableWhen'] ?? true) === false);
                if (! $excluded) {
                    $options[$id][] = $dependencies;
                    if ($stage !== null) {
                        $stages[$stage->value][] = compact('id', 'place', 'dependencies');
                    }
                }
                foreach ($dependencies as $target) {
                    if ($id === $target) {
                        $issues[] = ['severity' => 'error', 'code' => 'dependency.self',
                            'message' => "$place · O cartão depende de si mesmo."];
                    } elseif (! isset($paths[$target], $available[$target])) {
                        $issues[] = ['severity' => 'error', 'code' => 'dependency.missing',
                            'message' => "$place · A dependência $target não tem um cartão válido na navegação."];
                    } elseif (! $excluded) {
                        $edges[$id][$target] = true;
                    }
                }
            }
        }

        // Uma posição livre pode resolver o cartão para todos os outros caminhos.
        $reachable = $this->reachable($options);
        $blocked = array_diff_key($edges, $reachable);
        foreach ($this->cycles($blocked) as $chain) {
            $issues[] = ['severity' => 'error', 'code' => 'dependency.cycle',
                'message' => 'Ciclo de dependências sem caminho alternativo · '.implode(' → ', $chain)];
        }
        if ($reachable) {
            foreach ($this->cycles($edges) as $chain) {
                if (array_any($chain, static fn (string $id) => isset($reachable[$id]))) {
                    $issues[] = ['severity' => 'warning', 'code' => 'dependency.alternative',
                        'message' => 'Ciclo com caminho alternativo · '.implode(' → ', $chain).'. Confira a aplicabilidade de cada posição.'];
                }
            }
        }

        return [...$issues, ...$this->stageIssues($stages, $options)];
    }

    /** Só uma posição liberada até a fase atual pode satisfazer o pré-requisito de outra. */
    private function stageIssues(array $stages, array $options): array
    {
        $ready = $pending = $issues = [];
        foreach ($options as $id => $positions) {
            if (! $positions) {
                $ready[$id] = true;
            }
        }
        foreach (NavigationStage::cases() as $stage) {
            $positions = $stages[$stage->value] ?? [];
            $current = [];
            foreach ($positions as $position) {
                $current[$position['id']][] = $position['dependencies'];
            }
            $ready = $this->reachable($current, $ready);
            foreach ($positions as $position) {
                foreach ($position['dependencies'] as $target) {
                    if (! isset($ready[$target])) {
                        $pending[$target][] = $position['place'].' ('.$stage->value.')';
                    }
                }
            }
            // Um impedimento permanente já recebe diagnóstico de ciclo ou de definição inválida.
            foreach (array_intersect_key($pending, $ready) as $target => $locations) {
                foreach ($locations as $location) {
                    $issues[] = ['severity' => 'error', 'code' => 'dependency.future',
                        'message' => "$location · A dependência $target só pode ser resolvida na fase posterior {$stage->value}."];
                }
                unset($pending[$target]);
            }
        }

        return $issues;
    }

    /** Em cada posição todos os pré-requisitos são cumulativos. Entre posições basta uma alternativa. */
    private function reachable(array $options, array $ready = []): array
    {
        $waiting = $remaining = [];
        foreach ($options as $id => $positions) {
            // Se todas as posições forem explicitamente inaplicáveis, o pré-requisito é dispensado.
            if (! $positions) {
                $ready[$id] = true;
            }
            foreach ($positions as $index => $targets) {
                if (! $targets) {
                    $ready[$id] = true;

                    continue;
                }
                $remaining[$id][$index] = count($targets);
                foreach ($targets as $target) {
                    $waiting[$target][] = [$id, $index];
                }
            }
        }
        $queue = array_keys($ready);
        for ($i = 0; $i < count($queue); $i++) {
            foreach ($waiting[$queue[$i]] ?? [] as [$id, $index]) {
                if (! isset($ready[$id]) && --$remaining[$id][$index] === 0) {
                    $ready[$id] = true;
                    $queue[] = $id;
                }
            }
        }

        return $ready;
    }

    /** Relata cadeias fechadas, sem incluir cartões que apenas dependem do ciclo. */
    private function cycles(array $edges): array
    {
        $seen = $stack = $cycles = [];
        foreach ($edges as $id => $_) {
            if (! isset($seen[$id])) {
                $this->visit($id, $edges, $seen, $stack, $cycles);
            }
        }

        return $cycles;
    }

    private function visit(string $id, array $edges, array &$seen, array &$stack, array &$cycles): void
    {
        $seen[$id] = true;
        $stack[$id] = count($stack);
        foreach ($edges[$id] as $target => $_) {
            if (isset($stack[$target])) {
                $cycles[] = [...array_slice(array_keys($stack), $stack[$target]), $target];
            } elseif (isset($edges[$target]) && ! isset($seen[$target])) {
                $this->visit($target, $edges, $seen, $stack, $cycles);
            }
        }
        unset($stack[$id]);
    }
}
