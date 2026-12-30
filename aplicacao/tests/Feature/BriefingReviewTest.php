<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Briefing\Service\BriefingProposal;
use App\Briefing\Service\CalculatorBriefing;
use App\Codex\Service\CodexDiagnostics;
use App\Discovery\Service\BriefingReviewService;
use App\Discovery\Service\DiscoveryService;
use BigHeads\Executor\BackendResult;
use BigHeads\Executor\Exception\OutputValidationError;
use BigHeads\Executor\ExecutionBackend;
use BigHeads\Executor\ExecutionEvent;
use BigHeads\Executor\ExecutorConfig;
use BigHeads\Executor\PreparedCall;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;

final class BriefingReviewTest extends AuthenticatedPilotTestCase
{
    private const FOCUS = 'contexts.desktop.humanText';

    private const BASE = '/contexts/desktop/humanText/decisions/';

    private const QUESTION = [
        'type' => 'question', 'question' => 'Incluir RTL?', 'multiple' => false, 'free_text' => true,
        'options' => [['id' => 'yes', 'label' => 'Sim'], ['id' => 'no', 'label' => 'Não']],
    ];

    private string $url;

    private string $revision;

    private string $session;

    protected function setUp(): void
    {
        parent::setUp();
        config(['madhive.calculator_workspace' => Storage::fake('review')->path('calculadora')]);
        $probe = $this->createStub(CodexDiagnostics::class);
        $probe->method('systemExecutable')->willReturn('codex');
        $this->app->instance(CodexDiagnostics::class, $probe);
        $this->url = '/api/discovery/conversations/'.Str::uuid();
        $this->revision = hash_file('sha256', config('madhive.briefing'));
        $this->session = (string) Str::uuid();
    }

    /** O executor real resolve o pacote e valida os dois contratos. Só a chamada ao modelo é substituída. */
    private function script(array ...$responses): void
    {
        $backend = $this->createMock(ExecutionBackend::class);
        $backend->expects(self::exactly(count($responses)))->method('run')->willReturnCallback(
            function (PreparedCall $call, ExecutorConfig $config, ?callable $onEvent = null) use (&$responses): BackendResult {
                self::assertSame(BriefingReviewService::SPECIALIST, $call->specialistId);
                self::assertSame('read-only', $config->sandbox);
                self::assertSame(['text', 'question'], $call->allowedBlockTypes);
                $inputs = $call->request->inputs();
                self::assertSame($this->revision, $inputs->revision);
                self::assertSame(self::FOCUS, $inputs->reference);
                self::assertCount(3, $inputs->cards);
                self::assertCount(1, $inputs->templates);
                if ($onEvent !== null) {
                    $onEvent(new ExecutionEvent('agent.message', $call->callId, ['phase' => 'commentary', 'text' => 'Conferindo idiomas.']));
                    $onEvent(new ExecutionEvent('tool.completed', $call->callId, ['type' => 'command_execution', 'command' => 'privado']));
                    $onEvent(new ExecutionEvent('reasoning.summary', $call->callId, ['text' => 'Falta definir RTL.']));
                }
                if ($call->sessionId !== null) {
                    self::assertSame($this->session, $call->sessionId);
                    self::assertStringContainsString('Sim, também RTL.', $call->prompt);
                }

                return new BackendResult(
                    rawResponse: json_encode(['result' => array_shift($responses), 'summary' => 'Síntese da entrevista.'], JSON_THROW_ON_ERROR),
                    sessionId: $this->session,
                );
            });
        $this->app->instance(ExecutionBackend::class, $backend);
    }

    private function send(?string $replyTo = null): array
    {
        $this->postJson($this->url.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'revision' => $this->revision,
            'text' => $replyTo ? 'Sim, também RTL.' : 'Quero traduções futuras no desktop.',
            'reference' => $replyTo ? null : self::FOCUS, 'replyTo' => $replyTo,
        ])->assertAccepted();
        $this->artisan('queue:work --once --sleep=0')->assertSuccessful();

        return $this->getJson($this->url)->assertOk()->assertDontSee('continuation')
            ->assertDontSee('templates')->assertDontSee($this->session)->json();
    }

    private static function ask(array $blocks): array
    {
        return ['status' => 'needs_creator', 'message_to_creator' => ['version' => 1, 'blocks' => $blocks]];
    }

    private function proposed(array $changes): array
    {
        return ['status' => 'completed', 'outcome' => 'revision_proposed', 'outputs' => [
            'revision' => $this->revision, 'changes' => $changes,
        ]];
    }

    private static function change(string $field, bool|string|array $value): array
    {
        return ['path' => self::BASE.$field, 'decision' => [
            'status' => 'confirmed', 'value' => $value, 'source' => 'Pedido do responsável.',
        ]];
    }

    public function test_atividade_publica_respeita_as_escolhas_da_conversa_sem_expor_comandos(): void
    {
        DB::table('codex_preferences')->insert([
            'specialist' => '*', 'show_comments' => true, 'show_execution' => true, 'reasoning_summary' => 'auto',
        ]);
        $this->script(self::ask([self::QUESTION]));
        $thread = $this->send();
        self::assertSame([
            ['kind' => 'comment', 'text' => 'Conferindo idiomas.'],
            ['kind' => 'execution', 'text' => 'Execução de comando'],
            ['kind' => 'summary', 'text' => 'Falta definir RTL.'],
        ], $thread['messages'][1]['activity']);
        self::assertStringNotContainsString('privado', DB::table('turns')->value('presentation'));
    }

    public function test_pergunta_e_retomada_produzem_apenas_uma_proposta_no_historico(): void
    {
        $blocks = [['type' => 'text', 'text' => 'Traduções previstas.'], self::QUESTION];
        $this->script(self::ask($blocks), $this->proposed([self::change('multilingual', true), self::change('rtl', true)]));
        $thread = $this->send();
        self::assertSame('needs_creator', $thread['state']);
        $question = $thread['messages'][1];
        self::assertSame('Flora', $question['authorName']);
        self::assertArrayNotHasKey('activity', $question);
        self::assertSame($blocks, $question['blocks']);
        self::assertSame("Traduções previstas.\n\nIncluir RTL?", $question['text']);
        self::assertStringNotContainsString($this->session, DB::table('turns')->value('continuation'));
        $this->postJson($this->url.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Outro canal.', 'revision' => $this->revision,
            'reference' => 'topics.purpose', 'replyTo' => $question['id'],
        ])->assertConflict();
        $thread = $this->send($question['id']);
        self::assertSame('completed', $thread['state']);
        self::assertSame($question, $thread['messages'][1]);
        $proposal = $thread['messages'][3]['proposal'];
        self::assertSame($this->revision, $proposal['revision']);
        self::assertSame([self::BASE.'multilingual', self::BASE.'rtl'], array_column($proposal['changes'], 'path'));
        self::assertFalse($proposal['changes'][0]['before']['value']);
        self::assertTrue($proposal['changes'][0]['after']['value']);
        self::assertCount(1, $proposal['preserved']);
        self::assertSame(['pt-BR'], $proposal['preserved'][0]['current']['value']);
        self::assertSame($this->revision, hash_file('sha256', config('madhive.briefing')));
        self::assertSame($this->revision, hash_file('sha256', config('madhive.calculator_workspace').'/briefing.json'));
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->getJson(str_replace('/discovery/', '/', $this->url))->assertNotFound();
    }

    public function test_pendencia_explicita_permanece_uma_pergunta_em_aberto(): void
    {
        $pending = ['status' => 'pending', 'question' => 'Precisamos de RTL?'];
        $this->script($this->proposed([['path' => self::BASE.'rtl', 'decision' => $pending]]));
        $thread = $this->send();
        self::assertSame('completed', $thread['state']);
        self::assertSame($pending, $thread['messages'][1]['proposal']['changes'][0]['after']);
    }

    public function test_pergunta_livre_e_conclusao_sem_mudanca(): void
    {
        $this->script(self::ask([['type' => 'text', 'text' => 'Preservar as escolhas?']]), ['status' => 'completed', 'outcome' => 'no_change']);
        $first = $this->send();
        self::assertSame('needs_creator', $first['state']);
        $thread = $this->send($first['messages'][1]['id']);
        self::assertSame('completed', $thread['state']);
        self::assertArrayNotHasKey('proposal', $thread['messages'][3]);
        self::assertSame('Síntese da entrevista.', $thread['messages'][3]['text']);
    }

    public function test_resposta_sem_sessao_nao_promete_retomada(): void
    {
        $backend = $this->createStub(ExecutionBackend::class);
        $backend->method('run')->willReturn(new BackendResult(rawResponse: json_encode([
            'result' => self::ask([self::QUESTION]), 'summary' => 'Esclarecer RTL.',
        ], JSON_THROW_ON_ERROR)));
        $this->app->instance(ExecutionBackend::class, $backend);
        self::assertSame('uncertain', $this->send()['state']);
        self::assertStringContainsString('SessionMismatchError', DB::table('failed_jobs')->value('exception'));
    }

    public static function wrongSession(): iterable
    {
        yield 'outra revisão' => [['inputs' => ['revision' => str_repeat('a', 64)]], 'uncertain'];
        yield 'opções divergentes' => [['developer_instructions' => ['Outro pedido']], 'uncertain'];
        yield 'prompt avulso' => [['inputs' => null, 'prompt' => 'Outra chamada'], 'invalid'];
    }

    #[DataProvider('wrongSession')]
    public function test_pausa_incompativel_e_recusada_antes_de_chamar_o_modelo(array $changed, string $expected): void
    {
        $this->script(self::ask([self::QUESTION]));
        $question = $this->send()['messages'][1];
        $pause = json_decode(Crypt::decryptString(DB::table('turns')->value('continuation')), true, flags: JSON_THROW_ON_ERROR);
        $pause['request'] = array_replace_recursive($pause['request'], $changed);
        DB::table('turns')->update(['continuation' => Crypt::encryptString(json_encode($pause, JSON_THROW_ON_ERROR))]);
        self::assertSame($expected, $this->send($question['id'])['state']);
    }

    public function test_especialista_pode_explicar_um_impedimento(): void
    {
        $this->script(['status' => 'failed', 'reason' => 'Falta o contexto solicitado.']);
        $thread = $this->send();
        self::assertSame('failed', $thread['state']);
        self::assertSame('Falta o contexto solicitado.', $thread['messages'][1]['text']);
        self::assertArrayNotHasKey('proposal', $thread['messages'][1]);
    }

    public static function staleCards(): iterable
    {
        yield 'destino ausente' => ['outro'];
        yield 'decisão divergente' => ['rtl'];
    }

    #[DataProvider('staleCards')]
    public function test_comparacao_exige_o_registro_original_do_cartao(string $field): void
    {
        $change = self::change($field, true);
        $card = ['path' => $change['path'], 'current' => $change['decision'], 'title' => 'Exemplo'];
        $this->expectException(OutputValidationError::class);
        (new BriefingProposal)->compare(new CalculatorBriefing, [$card], $this->proposed([$change])['outputs']);
    }

    public static function invalid(): iterable
    {
        yield 'revisão incorreta' => ['revision', str_repeat('0', 64)];
        yield 'fora do grupo' => ['changes', [['path' => '/contexts/console-linux/humanText/decisions/rtl'] + self::change('rtl', true)]];
        yield 'duplicada' => ['changes', [self::change('rtl', true), self::change('rtl', false)]];
        yield 'apenas outra fonte' => ['changes', [self::change('rtl', false)]];
        yield 'tipo incompatível' => ['changes', [self::change('rtl', 'sim')]];
        yield 'dois idiomas sem suporte' => ['changes', [self::change('languages', ['pt-BR', 'en'])]];
        yield 'duas perguntas' => ['blocks', [self::QUESTION, self::QUESTION]];
        $duplicate = self::QUESTION;
        $duplicate['options'][1]['id'] = 'yes';
        yield 'opção duplicada' => ['blocks', [$duplicate]];
        yield 'bloco sem suporte' => ['blocks', [['type' => 'html', 'html' => '<b>teste</b>']]];
    }

    #[DataProvider('invalid')]
    public function test_resposta_invalida_nao_vira_proposta_ou_pergunta(string $key, mixed $value): void
    {
        $result = $this->proposed([self::change('rtl', true)]);
        $result['outputs'][$key] = $value;
        $this->script($key === 'blocks' ? self::ask($value) : $result);
        $thread = $this->send();
        self::assertSame('invalid', $thread['state']);
        self::assertSame('system', $thread['messages'][1]['author']);
        self::assertArrayNotHasKey('authorName', $thread['messages'][1]);
        self::assertStringNotContainsString('Síntese da entrevista.', $thread['messages'][1]['text']);
        self::assertArrayNotHasKey('proposal', $thread['messages'][1]);
        self::assertArrayNotHasKey('blocks', $thread['messages'][1]);
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_resposta_a_uma_pausa_tlf_mantem_o_especialista_de_origem(): void
    {
        $data = ['text' => 'Entrevista anterior', 'revision' => $this->revision, 'clientMessageId' => (string) Str::uuid()];
        $this->postJson($this->url.'/messages', $data)->assertAccepted();
        $question = (string) Str::uuid();
        DB::table('turns')->update(['specialist' => DiscoveryService::SPECIALIST, 'state' => 'needs_creator', 'response_id' => $question]);
        $this->postJson($this->url.'/messages', ['clientMessageId' => (string) Str::uuid(), 'replyTo' => $question] + $data)->assertAccepted();
        $this->assertDatabaseHas('turns', ['reply_to' => $question, 'specialist' => DiscoveryService::SPECIALIST]);
    }
}
