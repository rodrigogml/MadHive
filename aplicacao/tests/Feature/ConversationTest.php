<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Conversation\Jobs\ExecuteDiscovery;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;

final class ConversationTest extends AuthenticatedPilotTestCase
{
    private const ID = '2c28f7ee-66b0-4b12-8141-6aa73b2d2f65';

    private const HISTORY = '/api/conversations/'.self::ID;

    private const SEND = self::HISTORY.'/messages';

    private const PUBLIC_HISTORY = [
        'id', 'title', 'state',
        'messages' => ['*' => ['id', 'author', 'text', 'reference', 'replyTo', 'createdAt']],
    ];

    public function test_workspace_informa_a_revisao_e_a_consulta_nao_cria_conversas(): void
    {
        $workspace = $this->getJson('/api/workspace')->assertOk()
            ->assertJsonStructure(['briefing' => ['project', 'topics', 'contexts']])
            ->assertJsonPath('transport', 'simulated')
            ->assertJsonPath('conversations', []);

        self::assertSame(hash_file('sha256', config('madhive.briefing')), $workspace->json('revision'));
        $this->getJson(self::HISTORY)->assertNotFound();
        $this->assertDatabaseCount('conversations', 0);
    }

    #[TestWith(['simulated'])]
    #[TestWith(['codex'])]
    public function test_piloto_aceita_envio_externo_com_o_transporte_configurado(string $transport): void
    {
        config(['madhive.transport' => $transport]);
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.23']);
        $server = 'http://192.0.2.10:8787';
        $workspace = $this->getJson($server.'/api/workspace')->assertOk()->assertJsonPath('transport', $transport);
        $this->postJson($server.self::SEND, [
            'clientMessageId' => (string) Str::uuid(),
            'text' => 'Revisar o espaçamento.',
            'revision' => $workspace->json('revision'),
        ], ['Origin' => $server])->assertAccepted();
        $this->getJson($server.self::HISTORY)->assertOk()->assertJsonPath('state', 'queued');
        $this->assertDatabaseHas('turns', ['conversation_id' => self::ID, 'transport' => $transport]);
        $this->assertDatabaseCount('jobs', 1);
    }

    public static function invalidFields(): iterable
    {
        yield 'chave nula' => ['clientMessageId', null];
        yield 'chave inválida' => ['clientMessageId', '123'];
        yield 'texto nulo' => ['text', null];
        yield 'texto em branco' => ['text', " \t\n "];
        yield 'texto numérico' => ['text', 42];
        yield 'texto acima do limite' => ['text', str_repeat('á', 4001)];
        yield 'revisão nula' => ['revision', null];
        yield 'revisão inválida' => ['revision', 'abc'];
        yield 'referência inexistente' => ['reference', 'topics.inexistente'];
        yield 'campo interno de um cartão' => ['reference', 'topics.purpose.value'];
        yield 'pergunta inválida' => ['replyTo', 'abc'];
    }

    #[DataProvider('invalidFields')]
    public function test_envio_invalido_nao_cria_conversa_nem_entrega(string $field, mixed $value): void
    {
        $message = $this->message();
        $message[$field] = $value;
        $this->postJson(self::SEND, $message)->assertUnprocessable()->assertJsonValidationErrorFor($field);

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_recusa_formulario_mesmo_com_campos_validos(): void
    {
        $this->post(self::SEND, $this->message())->assertUnsupportedMediaType();
        $this->assertDatabaseCount('conversations', 0);
    }

    public function test_revisao_antiga_e_resposta_sem_pergunta_geram_conflito(): void
    {
        $message = $this->message();
        $this->postJson(self::SEND, [...$message, 'revision' => str_repeat('0', 64)])->assertConflict();
        $this->postJson(self::SEND, [...$message, 'replyTo' => (string) Str::uuid()])->assertConflict();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_reenvio_recupera_o_recibo_e_outro_envio_aguarda_o_turno_em_fila(): void
    {
        $message = $this->message(str_repeat('á', 4000)) + ['reference' => 'topics.purpose', 'replyTo' => null];
        $receipt = $this->postJson(self::SEND, $message)->assertAccepted()->json('receiptId');
        self::assertTrue(Str::isUuid($receipt));

        $this->postJson(self::SEND, $message)->assertAccepted()->assertExactJson(['receiptId' => $receipt]);
        $this->postJson(self::SEND, [...$message, 'text' => 'Outro pedido'])->assertConflict();
        $this->postJson(self::SEND, $this->message())->assertConflict();

        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPaths([
                'id' => self::ID,
                'state' => 'queued',
                'messages.0.author' => 'creator',
                'messages.0.text' => $message['text'],
                'messages.0.reference' => 'topics.purpose',
            ]);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('turns', 1);
        $this->assertDatabaseCount('jobs', 1);
    }

    public function test_falha_apos_inserir_o_job_desfaz_toda_a_operacao(): void
    {
        Event::listen(JobQueued::class, static fn () => abort(503));
        $this->postJson(self::SEND, $this->message())->assertServiceUnavailable();

        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_discovery_retoma_uma_vez_pela_pergunta_publicada_e_preserva_o_briefing(): void
    {
        config(['madhive.calculator_workspace' => Storage::fake('discovery')->path('calculadora')]);
        $request = $this->message() + ['reference' => 'contexts.desktop.humanText'];
        $this->postJson(self::SEND, $request)->assertAccepted();
        $this->artisan('queue:work --once --sleep=0')->assertSuccessful();
        $this->assertDatabaseCount('jobs', 0);

        $pause = DB::table('turns')->value('continuation');
        self::assertStringContainsString('simulated:', Crypt::decryptString($pause));
        $paused = $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(2, 'messages')
            ->assertExactJsonStructure(self::PUBLIC_HISTORY)->assertDontSee([$pause, 'simulated:'])
            ->assertJsonPaths([
                'state' => 'needs_creator',
                'messages.0.reference' => $request['reference'],
                'messages.1.author' => 'discovery',
                'messages.1.replyTo' => $request['clientMessageId'],
            ]);
        $question = $paused->json('messages.1.id');
        self::assertTrue(Str::isUuid($question));
        self::assertStringContainsString('espaçamento', $paused->json('messages.1.text'));

        $answer = $this->message('Compacto.') + ['reference' => null];
        $this->postJson(self::SEND, $answer)->assertConflict();
        $this->postJson(self::SEND, [...$answer, 'replyTo' => $paused->json('messages.0.id')])->assertConflict();
        $answer['replyTo'] = $question;
        $receipt = $this->postJson(self::SEND, $answer)->assertAccepted()->json('receiptId');
        self::assertTrue(Str::isUuid($receipt));
        $this->postJson(self::SEND, $this->message('Confortável.') + ['replyTo' => $question])->assertConflict();
        $this->assertDatabaseCount('jobs', 1);
        $this->artisan('queue:work --once --sleep=0')->assertSuccessful();

        $this->postJson(self::SEND, $answer)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->postJson(self::SEND, [...$answer, 'text' => 'Confortável.'])->assertConflict();
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(4, 'messages')
            ->assertExactJsonStructure(self::PUBLIC_HISTORY)->assertDontSee([$pause, 'simulated:'])
            ->assertJsonPaths([
                'state' => 'continue',
                'messages.1.id' => $question,
                'messages.2.author' => 'creator',
                'messages.2.text' => 'Compacto.',
                'messages.2.replyTo' => $question,
                'messages.3.author' => 'system',
                'messages.3.replyTo' => $answer['clientMessageId'],
            ]);
        $this->getJson('/api/workspace')->assertOk()->assertJsonPath('revision', $request['revision'])
            ->assertJsonPath('conversations', [['id' => self::ID, 'title' => $request['text']]])
            ->assertDontSee([$pause, 'simulated:']);
        $this->assertDatabaseCount('turns', 2);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_interrupcao_conserva_o_recibo_e_bloqueia_nova_chamada_automatica(): void
    {
        $request = $this->message();
        $receipt = $this->postJson(self::SEND, $request)->assertAccepted()->json('receiptId');
        DB::table('turns')->where('receipt_id', $receipt)->update(['state' => 'running']);
        $job = new ExecuteDiscovery($receipt);
        $job->failed(new \RuntimeException('Diagnóstico privado do transporte.'));
        $this->artisan('queue:work --once --sleep=0')->assertSuccessful();

        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('state', 'uncertain')
            ->assertJsonCount(2, 'messages')->assertJsonPath('messages.1.author', 'system')
            ->assertSee($receipt)->assertDontSee('Diagnóstico');
        $this->postJson(self::SEND, $request)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->postJson(self::SEND, $this->message())->assertConflict();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('turns', 1);
    }

    private function message(string $text = 'Vamos revisar a calculadora.'): array
    {
        return [
            'clientMessageId' => (string) Str::uuid(),
            'text' => $text,
            'revision' => $this->getJson('/api/workspace')->assertOk()->json('revision'),
        ];
    }
}
