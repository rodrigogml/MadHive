<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Codex\Service\CodexDiagnostics;
use App\Codex\Service\CodexSettings;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use InvalidArgumentException;
use LogicException;
use MadHive\KnowledgeLab\CardTrial;
use MadHive\KnowledgeLab\Interview;
use MadHive\KnowledgeLab\RoundSchedule;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;
use UnexpectedValueException;

require_once __DIR__.'/../../../tools/knowledge-lab/Interview.php';

/** Os contratos reais de Melvin e Flora são executados com respostas locais determinísticas. */
final class CardTrialTest extends TestCase
{
    private const CONFIG = ['managedVersion' => null, 'timeout' => 90, 'model' => 'modelo-privado'];

    private const PATH = '/topics/quality';

    /** @var list<PreparedCall> */
    private array $calls = [];

    private function lab(array ...$responses): Interview
    {
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex-simulado');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config) use (&$responses): BackendResult {
                self::assertSame('read-only', $config->sandbox);
                $this->calls[] = $call;

                return new BackendResult(json_encode(array_shift($responses), JSON_THROW_ON_ERROR), 'sessao-'.$call->workId);
            }
        );

        return new Interview($this->app->make(CodexSettings::class), $backend);
    }

    private static function client(string $text, array $facts = []): array
    {
        return ['summary' => $text, 'result' => [
            'status' => 'completed', 'outcome' => 'replied', 'outputs' => ['fact_ids' => $facts],
        ]];
    }

    private static function plan(?string $quote = null, bool $resolved = false, string $action = 'continue'): array
    {
        $updates = $quote === null ? [] : [[
            'path' => self::PATH, 'status' => $resolved ? 'resolved' : 'open', 'finding' => $quote,
            'quote' => $quote, 'promote' => false, 'gap' => $resolved ? null : 'Falta o critério de conclusão.',
            'impact' => $resolved ? null : 'A entrega depende de saber quando a tarefa termina.',
        ]];

        return ['summary' => 'Plano.', 'result' => [
            'status' => 'completed', 'outcome' => 'round_planned', 'outputs' => [
                'updates' => $updates, 'order' => [], 'clarification' => null, 'action' => $action,
                'selected' => [], 'scenario' => null, 'urgency' => null, 'coverageNote' => null,
            ],
        ]];
    }

    private static function ask(string $question): array
    {
        return ['summary' => 'Aguardando.', 'result' => [
            'status' => 'needs_creator',
            'message_to_creator' => ['version' => 1, 'blocks' => [['type' => 'text', 'text' => $question]]],
        ]];
    }

    private static function resolved(string $quote, string $finding): array
    {
        $plan = self::plan($quote, true);
        $plan['result']['outputs']['updates'][0]['finding'] = $finding;

        return $plan;
    }

    private static function reopen(string $gap): array
    {
        $plan = self::plan();
        $plan['result']['outputs']['updates'][] = [
            'path' => self::PATH, 'status' => 'open', 'finding' => null, 'quote' => null,
            'promote' => false, 'gap' => $gap, 'impact' => 'A oficina pode acabar chamando dois carros.',
        ];

        return $plan;
    }

    private static function proposal(string $revision, string $value): array
    {
        return ['summary' => $value, 'result' => [
            'status' => 'completed', 'outcome' => 'revision_proposed', 'outputs' => [
                'revision' => $revision, 'changes' => [['path' => self::PATH, 'decision' => [
                    'status' => 'confirmed', 'value' => $value, 'source' => $value,
                ]]],
            ],
        ]];
    }

    public function test_mesma_abertura_isola_qualidade_sem_distinguir_os_clientes_para_flora(): void
    {
        $receipt = CardTrial::start('protocolo', 'vigente', self::CONFIG);
        $printed = CardTrial::start('impressao', 'vigente', self::CONFIG);

        self::assertSame([self::PATH], array_keys($receipt['cards']));
        self::assertSame(['engineering.quality'], array_column($receipt['opening']['cards'], 'id'));
        self::assertSame([], $receipt['channelCards']);
        self::assertSame([], $receipt['opening']['templates']);
        self::assertSame($receipt['opening'], $printed['opening']);
        self::assertSame($receipt['revision'], $printed['revision']);
        self::assertNotSame($receipt['signature'], $printed['signature']);
    }

    public function test_entrevista_publica_conserva_a_decisao_sem_revelar_a_ficha_nem_os_ids_dos_fatos(): void
    {
        $state = CardTrial::start('protocolo', 'vigente', self::CONFIG);
        $opening = $state['opening']['request'];
        $question = 'Quando o atendimento pode ser encerrado?';
        $answer = 'Basta o número do protocolo de entrada na fila.';
        $lab = $this->lab(
            self::client($opening), self::plan($opening), self::ask($question), self::client($answer, ['marco']),
            self::plan($answer, true), self::plan(), self::proposal($state['revision'], $answer)
        );
        foreach (['plan', 'discovery', 'client', 'plan', 'check', 'discovery', 'ended'] as $i => $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
            self::assertSame($i + 1, $state['step']);
        }
        self::assertSame([[], ['marco']], $state['disclosures']);
        self::assertSame(['simulate-client', 'plan-briefing-round', 'discovery-briefing', 'simulate-client',
            'plan-briefing-round', 'plan-briefing-round', 'discovery-briefing'], array_column($this->calls, 'workId'));
        [$melvin, $plan, $ask, $reply, $replan, $check, $summary] = $this->calls;
        $private = $melvin->request->inputs();
        self::assertCount(2, $private->facts);
        self::assertSame($private->persona, $reply->request->inputs()->persona);
        self::assertSame([$opening, $question], array_column($reply->request->inputs()->history, 'text'));
        self::assertSame([$opening, $question, $answer], array_column($replan->request->inputs()->history, 'text'));
        self::assertSame($ask->executionId, $summary->executionId);
        self::assertSame([self::PATH], array_column($plan->request->inputs()->cards, 'path'));

        $report = $lab->report($state);
        self::assertSame([$opening, $question, $answer, $answer], array_column($report['history'], 'text'));
        self::assertSame('completed', $report['result']['reason']);
        self::assertTrue($report['result']['minimum']);
        self::assertSame($answer, $report['result']['changes'][self::PATH]['value']);
        self::assertSame($answer, $report['result']['proposal'][self::PATH]['value']);
        self::assertNull($state['continuation']);
        foreach (['disclosures', 'signature', 'preferences', 'continuation', 'opening'] as $key) {
            self::assertArrayNotHasKey($key, $report);
        }
        $public = json_encode($report, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        foreach ([$plan->prompt, $ask->prompt, $replan->prompt, $check->prompt, $summary->prompt, $public] as $visible) {
            self::assertStringNotContainsString($private->persona, $visible);
            self::assertStringNotContainsString($private->facts[1]->answer, $visible);
            self::assertStringNotContainsString('fact_ids', $visible);
            self::assertStringNotContainsString($state['signature'], $visible);
        }

        $this->expectException(LogicException::class);
        $lab->advance($state);
    }

    #[TestWith(['vigente'])]
    #[TestWith(['candidata'])]
    public function test_criterio_ja_presente_na_abertura_encerra_sem_perguntas_nem_extracao_de_canais(string $variant): void
    {
        $state = CardTrial::start('calculadora', $variant, self::CONFIG);
        $opening = $state['opening']['request'];
        $lab = $this->lab(
            self::client($opening), self::plan($opening, true), self::plan(), self::proposal($state['revision'], $opening)
        );
        foreach (['plan', 'check', 'discovery', 'ended'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertStringNotContainsString('consolidation', $this->calls[3]->prompt);
        self::assertSame([], $state['questions']);
        self::assertSame([], $state['result']['pending']);
        self::assertSame([], $state['result']['observed']);
        self::assertSame('completed', $state['result']['reason']);
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_ultima_resposta_pode_completar_a_decisao_ou_encerrar_no_limite_com_pendencia(bool $resolved): void
    {
        $state = CardTrial::start('irrigacao', 'vigente', self::CONFIG);
        $opening = $state['opening']['request'];
        $first = 'A corrente do motor cai a zero.';
        $second = 'Sem sinal, o comando não pode ficar guardado.';
        $third = $resolved
            ? 'Basta avisar quando a tela não puder confirmar a parada.'
            : 'Ainda preciso conferir se o controlador fornece essa leitura.';
        $lab = $this->lab(
            self::client($opening), self::plan($opening),
            self::ask('Como verificar a parada?'), self::client($first, ['marco']), self::plan($first),
            self::ask('E sem sinal?'), self::client($second, ['falha']), self::plan($second),
            self::ask('O que é aceitável se a leitura não estiver disponível?'), self::client($third, ['aceite']),
            self::plan($third, $resolved),
            ...($resolved ? [self::plan(), self::proposal($state['revision'], $third)] : [])
        );
        for ($i = 0; $i < 11; $i++) {
            $state = $lab->advance($state);
        }
        self::assertSame([1, 1, 2], array_column($state['questions'], 'round'));
        self::assertSame($third, $state['history'][6]['text']);
        if ($resolved) {
            self::assertSame('check', $state['next']);
            $state = $lab->advance($state);
            self::assertSame('summarize', $state['agenda']['mode']);
            $state = $lab->advance($state);
            self::assertSame('ended', $state['next']);
            self::assertSame('completed', $state['result']['reason']);
            self::assertCount(3, $state['questions']);
            self::assertSame($third, $state['result']['proposal'][self::PATH]['value']);

            return;
        }
        self::assertSame('ended', $state['next']);
        self::assertSame('limit', $state['result']['reason']);
        self::assertFalse($state['result']['minimum']);
        self::assertSame([self::PATH], $state['result']['pending']);
        self::assertSame([], $state['result']['changes']);
        self::assertArrayNotHasKey('proposal', $state['result']);
        self::assertNull($state['continuation']);
    }

    #[TestWith(['marco', 'liberacao'])]
    #[TestWith(['liberacao', 'marco'])]
    public function test_conferencia_focada_na_coleta_investiga_apenas_a_decisao_que_ainda_falta(string $second, string $third): void
    {
        $state = CardTrial::start('coleta', 'vigente', self::CONFIG);
        $opening = $state['opening']['request'];
        $waiting = 'Enquanto aguardo a resposta, ninguém pode chamar outro carro.';
        $questions = [
            'marco' => 'Como você sabe que a coleta foi aceita?',
            'liberacao' => 'Quando a oficina pode chamar outro carro?',
        ];
        $answers = [
            'marco' => 'A transportadora aceita a retirada e informa o código da reserva.',
            'liberacao' => 'Só com recusa ou verificação por telefone registrada de que não há reserva. O tempo não basta.',
        ];
        $partial = $waiting.' '.$answers[$second];
        $complete = $partial.' '.$answers[$third];
        $lab = $this->lab(
            self::client($opening), self::plan($opening),
            self::ask('E enquanto a transportadora não responde?'), self::client($waiting, ['espera']),
            self::plan($waiting, true), self::reopen($questions[$second]),
            self::ask($questions[$second]), self::client($answers[$second], [$second]),
            self::resolved($answers[$second], $partial), self::reopen($questions[$third]),
            self::ask($questions[$third]), self::client($answers[$third], [$third]),
            self::resolved($answers[$third], $complete), self::proposal($state['revision'], $complete)
        );
        foreach (['plan', 'discovery', 'client', 'plan', 'check', 'discovery', 'client', 'plan', 'check'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }

        $state = $lab->advance($state);
        $review = $this->calls[9]->request->inputs();
        self::assertSame('check', json_decode($review->context, true, flags: JSON_THROW_ON_ERROR)['signal']);
        self::assertSame(self::PATH, $review->focus);
        self::assertSame($partial, $review->progress[0]->finding);
        self::assertSame(3, $state['check']['turn']);
        self::assertSame(self::PATH, $state['check']['reopened']);
        self::assertSame(5, $state['check']['followUp']['turn']);
        self::assertSame(self::PATH, $state['check']['followUp']['reopened']);
        self::assertFalse($state['minimum']);
        self::assertSame($partial, $state['progress'][self::PATH]['finding']);
        self::assertSame($questions[$third], $state['progress'][self::PATH]['gap']);
        self::assertSame([1, 3, 5], array_column($state['sources'][self::PATH], 'turn'));
        self::assertSame(['mode' => 'ask', 'target' => self::PATH], $state['agenda']);
        self::assertSame(2, $state['round']);

        foreach (['client', 'plan', 'discovery', 'ended'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertSame([1, 1, 2], array_column($state['questions'], 'round'));
        self::assertTrue($state['result']['minimum']);
        self::assertSame([], $state['result']['pending']);
        self::assertSame($complete, $state['result']['changes'][self::PATH]['value']);
        self::assertSame(implode("\n", [$opening, $waiting, $answers[$second], $answers[$third]]), $state['result']['changes'][self::PATH]['source']);
        self::assertSame($complete, $state['result']['proposal'][self::PATH]['value']);
    }

    public function test_resposta_completa_na_conferencia_focada_permite_sintese_sem_pergunta_extra(): void
    {
        $state = CardTrial::start('coleta', 'revisada', self::CONFIG);
        $opening = $state['opening']['request'];
        $waiting = 'Bloquear outra chamada enquanto aguardo a transportadora.';
        $answer = 'O aceite mostra o código. Só libero outra chamada com recusa ou ausência de reserva conferida e registrada.';
        $complete = $waiting.' '.$answer;
        $lab = $this->lab(
            self::client($opening), self::plan($opening),
            self::ask('O que deve acontecer durante a espera?'), self::client($waiting, ['espera']),
            self::plan($waiting, true), self::reopen('O que permite liberar outro carro?'),
            self::ask('Quando pode haver outro pedido?'), self::client($answer, ['marco', 'liberacao']),
            self::resolved($answer, $complete), self::plan(), self::proposal($state['revision'], $complete)
        );
        foreach (['plan', 'discovery', 'client', 'plan', 'check', 'discovery', 'client', 'plan', 'check', 'discovery'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertSame(5, $state['check']['followUp']['turn']);
        self::assertNull($state['check']['followUp']['reopened']);
        self::assertSame('summarize', $state['agenda']['mode']);
        $state = $lab->advance($state);
        self::assertSame('ended', $state['next']);
        self::assertCount(2, $state['questions']);
        self::assertTrue($state['result']['minimum']);
        self::assertSame($complete, $state['result']['changes'][self::PATH]['value']);
    }

    public function test_lacuna_detectada_apos_terceira_resposta_fica_pendente_sem_quarta_pergunta(): void
    {
        $state = CardTrial::start('coleta', 'vigente', self::CONFIG);
        $opening = $state['opening']['request'];
        $sent = 'A tela deve indicar que o pedido saiu.';
        $blocked = 'Enquanto espero, ninguém pode chamar outro carro.';
        $accepted = 'A transportadora confirma o aceite com o código da reserva.';
        $gap = 'Quando liberar outro pedido de coleta?';
        $partial = $sent.' '.$blocked.' '.$accepted;
        $lab = $this->lab(
            self::client($opening), self::plan($opening),
            self::ask('O que a tela indica?'), self::client($sent, ['espera']), self::plan($sent),
            self::ask('O que fazer durante a espera?'), self::client($blocked, ['espera']),
            self::resolved($blocked, $sent.' '.$blocked), self::reopen('O que comprova a reserva?'),
            self::ask('Como reconhecer a reserva?'), self::client($accepted, ['marco']),
            self::resolved($accepted, $partial), self::reopen($gap)
        );
        foreach (['plan', 'discovery', 'client', 'plan', 'discovery', 'client', 'plan', 'check',
            'discovery', 'client', 'plan', 'check', 'ended'] as $next) {
            $state = $lab->advance($state);
            self::assertSame($next, $state['next']);
        }
        self::assertSame('limit', $state['result']['reason']);
        self::assertCount(3, $state['questions']);
        self::assertSame(7, $state['check']['followUp']['turn']);
        self::assertSame($partial, $state['progress'][self::PATH]['finding']);
        self::assertSame($gap, $state['progress'][self::PATH]['gap']);
        self::assertSame([1, 3, 5, 7], array_column($state['sources'][self::PATH], 'turn'));
        self::assertFalse($state['result']['minimum']);
        self::assertSame([self::PATH], $state['result']['pending']);
        self::assertSame([], $state['result']['changes']);
        self::assertArrayNotHasKey('proposal', $state['result']);
        $candidate = ['next' => 'ended', 'result' => ['reason' => 'completed']]
            + CardTrial::start('coleta', 'revisada', self::CONFIG);
        $report = CardTrial::compare($state, $candidate);
        self::assertSame($state['check'], $report['vigente']['check']);
        self::assertSame($state['progress'][self::PATH], $report['vigente']['progress']);
    }

    public function test_pausa_permite_retomar_a_pergunta_sem_replanejar(): void
    {
        $state = CardTrial::start('exportacao', 'vigente', self::CONFIG);
        $opening = $state['opening']['request'];
        $lab = $this->lab(self::client($opening), self::plan($opening, action: 'pause'), self::ask('Como conferir a entrega?'));
        $state = $lab->advance($state);
        $state = $lab->advance($state);
        self::assertSame('pause', $state['next']);
        self::assertSame('client', $state['pauseReason']);
        $state = RoundSchedule::resume($state);
        self::assertSame('discovery', $state['next']);
        $state = $lab->advance($state);
        self::assertSame('client', $state['next']);
        self::assertSame([self::PATH], array_column($state['questions'], 'path'));
        self::assertSame('Como conferir a entrega?', $state['history'][1]['text']);
    }

    public function test_trocar_ficha_de_mesma_abertura_invalida_a_retomada_antes_do_transporte(): void
    {
        $state = CardTrial::start('protocolo', 'vigente', self::CONFIG);
        $state['trial'] = 'impressao';
        $lab = $this->lab();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('ficha');
        $lab->advance($state);
    }

    public function test_compara_as_duas_revisoes_em_sessoes_independentes_sem_expor_a_ficha(): void
    {
        $current = CardTrial::start('impressao', 'vigente', self::CONFIG);
        $candidate = CardTrial::start('impressao', 'candidata', self::CONFIG);
        self::assertNotSame($current['revision'], $candidate['revision']);
        self::assertSame($current['opening']['request'], $candidate['opening']['request']);
        self::assertSame($current['signature'], $candidate['signature']);
        $base = $current['opening']['cards'][0];
        $copy = $candidate['opening']['cards'][0];
        self::assertSame($base, array_intersect_key($copy, $base));
        self::assertSame(['probes', 'recommendation'], array_keys(array_diff_key($copy, $base)));
        self::assertSame($base, CardTrial::start('impressao', 'vigente', self::CONFIG)['opening']['cards'][0]);

        $finished = ['next' => 'ended', 'result' => ['reason' => 'completed']];
        $current = $finished + $current;
        $candidate = $finished + $candidate;
        $candidate['history'][] = ['role' => 'client', 'text' => $candidate['opening']['request']];
        $candidate['questions'][] = ['turn' => 2, 'path' => self::PATH];
        $candidate['result'] = ['reason' => 'limit', 'pending' => [self::PATH]];
        $report = CardTrial::compare($current, $candidate);
        self::assertSame(0, $report['vigente']['questions']);
        self::assertSame(1, $report['candidata']['questions']);
        self::assertSame($candidate['result'], $report['candidata']['result']);
        self::assertSame($candidate['history'], $report['candidata']['history']);
        self::assertSame($copy['probes'], $report['candidata']['card']['probes']);
        self::assertSame($copy['recommendation'], $report['candidata']['card']['recommendation']);
        foreach (['signature', 'preferences', 'disclosures', 'continuation'] as $field) {
            self::assertArrayNotHasKey($field, $report['candidata']);
        }
    }

    public function test_revisada_mantem_a_pergunta_e_compara_a_orientacao_com_a_mesma_base(): void
    {
        $done = ['next' => 'ended', 'result' => ['reason' => 'completed']];
        $current = $done + CardTrial::start('matricula', 'vigente', self::CONFIG);
        $first = CardTrial::start('matricula', 'candidata', self::CONFIG);
        $revised = $done + CardTrial::start('matricula', 'revisada', self::CONFIG);
        $report = CardTrial::compare($current, $revised);
        self::assertSame($report['vigente']['card']['question'], $report['revisada']['card']['question']);
        self::assertNotSame($first['revision'], $report['revisada']['revision']);
        self::assertNotSame($first['cards'][self::PATH]['recommendation'], $report['revisada']['card']['recommendation']);

        $current['cards'][self::PATH]['intent'] = 'Uma definição anterior.';
        $this->expectException(InvalidArgumentException::class);
        CardTrial::compare($current, $revised);
    }

    public function test_confrontar_recusa_entrevistas_fora_do_ensaio_de_cartao(): void
    {
        $this->expectException(InvalidArgumentException::class);
        CardTrial::compare(['case' => 'iterativo'], ['case' => 'livre']);
    }

    #[TestWith(['trial', 'impressao'])]
    #[TestWith(['next', 'client'])]
    #[TestWith(['variant', 'vigente'])]
    #[TestWith(['signature', 'outra'])]
    #[TestWith(['result', null])]
    #[TestWith(['limit', 4])]
    #[TestWith(['preferences', []])]
    #[TestWith(['revision', 'original'])]
    public function test_recusa_comparacao_de_ensaios_incompativeis(string $field, mixed $value): void
    {
        $current = ['revision' => 'original', 'next' => 'ended', 'result' => ['reason' => 'completed']]
            + CardTrial::start('protocolo', 'vigente', self::CONFIG);
        $candidate = ['revision' => 'alterada', 'variant' => 'candidata'] + $current;
        $candidate[$field] = $value;
        $this->expectException(InvalidArgumentException::class);
        CardTrial::compare($current, $candidate);
    }

    #[TestWith(['', 'vigente'])]
    #[TestWith(['../protocolo', 'vigente'])]
    #[TestWith(['protocolo', ''])]
    #[TestWith(['protocolo', 'desconhecida'])]
    public function test_cenario_ou_variante_desconhecidos_sao_recusados(string $name, string $variant): void
    {
        $this->expectException(InvalidArgumentException::class);
        CardTrial::start($name, $variant, self::CONFIG);
    }

    #[TestWith([[]])]
    #[TestWith([['marco']])]
    #[TestWith([['desconhecido']])]
    public function test_simulador_deve_reproduzir_a_abertura_sem_divulgar_fatos(array $ids): void
    {
        $state = CardTrial::start('protocolo', 'vigente', self::CONFIG);
        $text = $ids === [] ? 'Abertura modificada.' : $state['opening']['request'];
        $lab = $this->lab(self::client($text, $ids));
        $this->expectException(UnexpectedValueException::class);
        $lab->advance($state);
    }
}
