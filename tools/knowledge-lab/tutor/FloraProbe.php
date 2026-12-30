<?php

declare(strict_types=1);

namespace MadHive\KnowledgeLab;

use App\Briefing\Service\DiscoveryRepertoire;
use App\Discovery\Service\BriefingReviewService;
use InvalidArgumentException;
use UnexpectedValueException;

require_once __DIR__.'/TutorCalls.php';
require_once __DIR__.'/../RunStore.php';

/** Exercita um cartão na abertura da entrevista. A prova mede a referência e nunca promove uma versão. */
final readonly class FloraProbe
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR;

    public function __construct(private RunStore $store, private TutorCalls $calls) {}

    public function start(array $preferences, string $name = 'responsabilidades'): string
    {
        if (! in_array($name, ['responsabilidades', 'restricoes'], true)) {
            throw new InvalidArgumentException('Exercício de entrevista desconhecido.');
        }
        $exercise = json_decode(file_get_contents(__DIR__."/exercises/{$name}.json"), true, flags: JSON_THROW_ON_ERROR);
        $opening = (new DiscoveryRepertoire)->opening('', [$exercise['card']]);

        $student = $this->calls->snapshot(BriefingReviewService::SPECIALIST);
        if ($exercise['planningContract'] ?? false) {
            $text = $this->calls->restore($student)->instructions();
            $start = strpos($text, '**Atualização.**');
            $end = strpos($text, '**Próxima intervenção.**');
            if ($start === false || $end === false || $end <= $start) {
                throw new UnexpectedValueException('Não foi possível isolar o contrato de planejamento.');
            }
            $exercise['contract'] .= "\n".trim(substr($text, $start, $end - $start));
        }

        return $this->store->create([
            'step' => 0, 'next' => 'design', 'preferences' => $preferences,
            'tutor' => $this->calls->snapshot(TutorCalls::ID),
            'student' => $student,
            'card' => $opening['cards'][0], 'exercise' => $exercise, 'cases' => [], 'results' => [],
        ]);
    }

    public function advance(string $id): array
    {
        $before = $this->store->read($id);
        $state = $this->store->update($id, $before['step'], function (array $state) {
            $stage = $state['next'];
            $index = count($state['results']);
            $test = $state['cases'][$index] ?? null;
            if ($stage === 'design') {
                $input = array_intersect_key($state['exercise'], array_flip(['objective', 'contract']));
                $run = $this->calls->call($state['tutor'], $state['preferences'], 'design-tests', $input);
                $state['design'] = $run;
            } elseif ($stage === 'student') {
                $input = self::opening($state['card'], $test['input']);
                $run = $this->calls->call($state['student'], $state['preferences'], 'plan-briefing-round', $input);
                $state['plans'][$index] = $run;
            } else {
                $input = self::evaluation($state, $index);
                $run = $this->calls->call($state['tutor'], $state['preferences'], 'assess-run', $input);
                $state['assessments'][$index] = $run;
            }
            $state['step']++;
            try {
                if ($stage === 'design') {
                    $tests = TutorCalls::check('design-tests', $input, $run['response'])['tests'];
                    foreach ($tests as $case) {
                        self::opening($state['card'], $case['input']);
                    }
                    $state['cases'] = $tests;
                    $state['next'] = 'student';
                } elseif ($stage === 'student') {
                    $result = $run['response']['result'];
                    if ($result['status'] !== 'completed' || ($result['outcome'] ?? null) !== 'round_planned') {
                        throw new UnexpectedValueException('A Flora não entregou um plano avaliável.');
                    }
                    $state['next'] = 'assess';
                } else {
                    $state['results'][] = TutorCalls::check('assess-run', $input, $run['response']);
                    $state['next'] = count($state['results']) === count($state['cases']) ? 'ended'
                        : (isset($state['audit']) ? 'assess' : 'student');
                }
            } catch (UnexpectedValueException|\JsonException $error) {
                $state['blocked'] = $error->getMessage();
                $state['next'] = 'ended';
            }

            return $state;
        });

        return self::report($state);
    }

    /** Reutiliza enunciados e critérios, sem transmitir a resposta anterior à outra versão. */
    public function replay(string $source, array $student): string
    {
        $previous = $this->store->read($source);
        if (($student['specialist'] ?? null) !== BriefingReviewService::SPECIALIST || count($previous['cases']) !== 3) {
            throw new UnexpectedValueException('Reprodução exige três provas da Flora já desenhadas.');
        }
        $this->calls->restore($student);

        return $this->store->create([
            'step' => 0, 'next' => 'student', 'student' => $student, 'source' => $source, 'results' => [],
        ] + array_intersect_key($previous, array_flip(['tutor', 'preferences', 'card', 'exercise', 'cases', 'design'])));
    }

    /** Reconstitui uma entrega truncada pelo controlador sem chamar a aluna ou substituir avaliações. */
    public function audit(string $source): string
    {
        $previous = $this->store->read($source);
        if ($previous['next'] !== 'ended' || count($previous['plans'] ?? []) !== 3 || isset($previous['audit'])) {
            throw new UnexpectedValueException('A conferência exige uma aula com três planos originais.');
        }

        return $this->store->create([
            'step' => 0, 'next' => 'assess', 'audit' => $source, 'results' => [],
        ] + array_intersect_key($previous, array_flip(['tutor', 'student', 'preferences', 'card', 'exercise', 'cases', 'design', 'plans'])));
    }

    /** O contrato do aluno recebe somente a fala simulada e o cartão congelado. */
    public static function opening(array $card, string $public): array
    {
        $input = json_decode($public, true, flags: JSON_THROW_ON_ERROR);
        if (! is_array($input) || array_keys($input) !== ['message'] || ! is_string($input['message']) || trim($input['message']) === '') {
            throw new UnexpectedValueException('O estímulo deve conter apenas uma fala do cliente.');
        }

        return [
            'history' => [['role' => 'client', 'text' => $input['message']]],
            'cards' => [$card], 'progress' => [], 'focus' => null, 'offered' => [],
            'context' => json_encode(['signal' => 'plan', 'scenario' => null, 'round' => 1, 'questions' => []], self::JSON),
        ];
    }

    private static function evaluation(array $state, int $index): array
    {
        $test = $state['cases'][$index];
        $plan = $state['plans'][$index]['response']['result']['outputs'];
        $lines = [];
        foreach ($plan['updates'] as $update) {
            foreach (['path', 'status', 'finding', 'gap', 'impact', 'quote', 'promote'] as $field) {
                $lines[] = $field.' = '.($update[$field] ?? 'null');
            }
        }

        return [
            'criterion' => implode("\n", [$state['exercise']['criterion'], $test['criterion'], 'Reprovar se '.$test['rejectIf']]),
            'context' => json_encode(['card' => $state['card'], 'client' => json_decode($test['input'], true, flags: JSON_THROW_ON_ERROR)['message']]
                + (($state['exercise']['planningContract'] ?? false) ? ['contract' => $state['exercise']['contract']] : []), self::JSON),
            'delivery' => $lines ? implode("\n", $lines) : 'updates = []',
        ];
    }

    public function show(string $id, ?string $kind = null): array
    {
        $state = $this->store->read($id);
        if ($kind === null) {
            return self::report($state);
        }
        foreach ($state['cases'] as $index => $test) {
            if ($test['kind'] === $kind) {
                return ['test' => $test, 'plan' => $state['plans'][$index] ?? null, 'assessment' => $state['assessments'][$index] ?? null];
            }
        }

        throw new InvalidArgumentException('Caso desconhecido.');
    }

    private static function report(array $state): array
    {
        return [
            'next' => $state['next'], 'step' => $state['step'],
            'tutorRevision' => $state['tutor']['revision'], 'studentRevision' => $state['student']['revision'],
            'blocked' => $state['blocked'] ?? null, 'results' => $state['results'],
        ];
    }
}
