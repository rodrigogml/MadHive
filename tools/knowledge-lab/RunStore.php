<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Crypt;
use InvalidArgumentException;
use LogicException;
use RuntimeException;

/** Guarda a sessão cifrada fora do workspace e impede dois avanços sobre a mesma pausa. */
final readonly class RunStore
{
    public function __construct(private string $directory) {}

    public function create(array $state): string
    {
        (new Filesystem)->ensureDirectoryExists($this->directory, 0700);
        $id = bin2hex(random_bytes(8));
        $this->save($id, $state);

        return $id;
    }

    private function checkId(string $id): void
    {
        if (! preg_match('/^[a-f0-9]{16}$/D', $id) || ! is_file($this->directory.'/'.$id.'.enc')) {
            throw new InvalidArgumentException('Ensaio desconhecido.');
        }
    }

    public function read(string $id): array
    {
        $this->checkId($id);

        return $this->load($id);
    }

    private function load(string $id): array
    {
        $contents = file_get_contents($this->directory.'/'.$id.'.enc');
        $record = json_decode(Crypt::decryptString($contents), true, flags: JSON_THROW_ON_ERROR);
        if ($record['id'] !== $id) {
            throw new RuntimeException('A pausa pertence a outro ensaio.');
        }

        return $record['state'];
    }

    public function update(string $id, int $step, callable $operation): array
    {
        $this->checkId($id);

        return $this->locked($id, function () use ($id, $step, $operation) {
            $state = $this->read($id);
            if ($state['step'] !== $step || $state['next'] === 'ended') {
                throw new LogicException('Passo desatualizado ou ensaio encerrado. Confira o relatório.');
            }
            $state = $operation($state);
            $this->save($id, $state);

            return $state;
        });
    }

    /** O laboratório usa a ocorrência já cifrada junto com o plano como fila local. */
    public function observations(?string $run = null): array
    {
        $rows = [];
        $ids = $run === null ? array_map(static fn ($path) => basename($path, '.enc'),
            glob($this->directory.'/'.str_repeat('?', 16).'.enc') ?: []) : [$run];
        foreach ($ids as $id) {
            $state = $this->read($id);
            foreach ($state['coverageNotes'] ?? [] as $turn => $note) {
                $key = $this->opinionKey($id, $turn);
                $opinion = is_file($this->directory.'/'.$key.'.enc') ? $this->load($key) : null;
                $rows[] = [
                    'id' => $id, 'turn' => $turn, 'status' => $opinion ? 'reviewed' : 'pending',
                    'decision' => $note['decision'], 'reason' => $note['reason'], 'impact' => $note['impact'],
                    'candidates' => array_column($note['candidates'], 'id'), 'opinion' => $opinion,
                ];
            }
        }

        return $rows;
    }

    /** Uma avaliação não segura a trava da entrevista, nem mesmo durante uma chamada demorada à Hexa. */
    public function reviewNote(string $id, int $turn, callable $review): array
    {
        $run = $this->read($id);
        $note = $run['coverageNotes'][$turn] ?? null;
        if ($run['case'] !== 'iterativo' || ($note['origin'] ?? null) !== 'simulation'
            || ($note['turn'] ?? null) !== $turn) {
            throw new InvalidArgumentException('Observação desconhecida para esta fala do ensaio.');
        }
        $key = $this->opinionKey($id, $turn);

        return $this->locked($key, function () use ($key, $note, $review) {
            if (is_file($this->directory.'/'.$key.'.enc')) {
                return $this->load($key);
            }
            $result = $review($note);
            if ($result['status'] === 'completed') {
                $this->save($key, $result);
            }

            return $result;
        });
    }

    private function opinionKey(string $id, int $turn): string
    {
        return $id.'.coverage.'.$turn;
    }

    private function locked(string $id, callable $operation): array
    {
        $lock = fopen($this->directory.'/'.$id.'.lock', 'c');
        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                throw new LogicException('Já existe uma operação neste ensaio.');
            }

            return $operation();
        } finally {
            fclose($lock);
        }
    }

    private function save(string $id, array $state): void
    {
        $data = json_encode(['id' => $id, 'state' => $state], JSON_THROW_ON_ERROR);
        (new Filesystem)->replace($this->directory.'/'.$id.'.enc', Crypt::encryptString($data), 0600);
    }
}
