<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use InvalidArgumentException;
use LogicException;
use Throwable;
use UnexpectedValueException;

require_once __DIR__.'/TutorCalls.php';
require_once __DIR__.'/../RunStore.php';

/** Compara o Tutor com referências externas. Um resultado válido nunca é substituído por nova tentativa. */
final readonly class TutorCalibration
{
    public function __construct(private RunStore $store, private TutorCalls $calls) {}

    public static function tests(): array
    {
        $dir = base_path('../specialists/testing/'.TutorCalls::ID.'/tests/behavior');
        $cases = [];
        foreach (['suite', 'objective'] as $file) {
            $path = $dir.'/'.$file.'.json';
            if (! is_file($path)) {
                continue;
            }
            $spec = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
            if ($spec['specialist'] !== TutorCalls::ID || array_intersect_key($cases, $spec['cases'])) {
                throw new LogicException('Conflito entre as provas de calibração do Abel.');
            }
            $cases += $spec['cases'];
        }
        if (! $cases) {
            throw new LogicException('Faltam provas de calibração.');
        }

        return $cases;
    }

    public function start(array $preferences): string
    {
        $cases = self::tests();

        return $this->store->create([
            'step' => 0, 'next' => array_key_first($cases), 'tests' => $cases,
            'tutor' => $this->calls->snapshot(TutorCalls::ID),
            'preferences' => $preferences, 'results' => [], 'errors' => [],
        ]);
    }

    public function advance(string $id): array
    {
        $before = $this->store->read($id);
        $state = $this->store->update($id, $before['step'], function (array $state) {
            $name = $state['next'];
            $case = $state['tests'][$name];
            try {
                $run = $this->calls->call($state['tutor'], $state['preferences'], $case['work'], $case['input']);
            } catch (Throwable $error) {
                $state['errors'][] = ['case' => $name, 'type' => $error::class, 'message' => $error->getMessage()];
                $state['step']++;

                return $state;
            }
            $reason = null;
            try {
                self::verify($case, $run['response']);
            } catch (UnexpectedValueException|\JsonException $error) {
                $reason = $error->getMessage();
            }
            $state['results'][$name] = [...$run, 'failure' => $reason];
            $state['step']++;
            $state['next'] = array_key_first(array_diff_key($state['tests'], $state['results'])) ?? 'ended';

            return $state;
        });
        if (count($before['errors']) !== count($state['errors'])) {
            throw new LogicException('Falha técnica, passo preservado. '.end($state['errors'])['message']);
        }

        return self::report($state);
    }

    public static function verify(array $case, array $response): void
    {
        $output = TutorCalls::check($case['work'], $case['input'], $response);
        $expected = $case['expected'];
        switch ($case['work']) {
            case 'assess-run':
                if ($output['verdict'] !== $expected['verdict'] || $output['cause'] !== $expected['cause']) {
                    throw new UnexpectedValueException('Veredito ou atribuição divergente.');
                }
                foreach ($expected['anchors'] as $anchor) {
                    if (mb_stripos($output['quote'], $anchor) === false) {
                        throw new UnexpectedValueException('A citação não cobre a evidência exigida.');
                    }
                }
                break;
            case 'design-tests':
                foreach ($output['tests'] as $test) {
                    $input = json_decode($test['input'], true, flags: JSON_THROW_ON_ERROR);
                    if (array_keys($input) !== [$expected['inputKey']] || ! is_string(current($input)) || trim(current($input)) === '') {
                        throw new UnexpectedValueException('Estímulo incompatível com o contrato do aluno.');
                    }
                }
                break;
            case 'revise-instructions':
                if ($output['before'] !== $expected['before']) {
                    throw new UnexpectedValueException('O trecho escolhido ultrapassa a falha observada.');
                }
                foreach ($expected['forbidden'] as $word) {
                    if (mb_stripos($output['after'], $word) !== false) {
                        throw new UnexpectedValueException('Uma resposta da prova entrou na edição.');
                    }
                }
        }
    }

    public function show(string $id, ?string $case = null): array
    {
        $state = $this->store->read($id);
        if ($case !== null) {
            return $state['results'][$case] ?? throw new InvalidArgumentException('Prova inexistente ou pendente.');
        }

        return self::report($state);
    }

    private static function report(array $state): array
    {
        $failures = array_filter(array_map(static fn ($run) => $run['failure'], $state['results']));
        $done = count($state['results']);

        return [
            'revision' => $state['tutor']['revision'], 'next' => $state['next'],
            'checks' => count($state['tests']), 'passed' => $done - count($failures),
            'failures' => $failures, 'technicalErrors' => count($state['errors']),
            'status' => $state['next'] !== 'ended' ? 'pending' : ($failures ? 'failed' : 'awaiting_review'),
        ];
    }
}
