<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Conversation\Jobs\ExecuteChatTurn;
use App\Conversation\Service\ChatService;
use App\Knowledge\Service\CardReview;
use App\Knowledge\Service\HexaService;
use BigHeads\Executor\Exception\ConfigurationError;
use BigHeads\Executor\Exception\OutputValidationError;
use Illuminate\Queue\Events\JobQueued;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class ChatTest extends AuthenticatedPilotTestCase
{
    private const INDEX = '/api/chat/conversations';

    private const ID = '15a003ae-78aa-4a39-aeba-c42963299d38';

    private const HISTORY = self::INDEX.'/'.self::ID;

    private const SEND = self::HISTORY.'/messages';

    private function message(string $text = 'Como separar perguntas de um cartão?'): array
    {
        return ['clientMessageId' => (string) Str::uuid(), 'text' => $text, 'replyTo' => null];
    }

    private function reference(): array
    {
        $modules = $this->getJson('/api/knowledge')->assertOk()->json('modules');
        $card = collect($modules)->pluck('cards')->flatten(1)->firstWhere('id', 'operation.channels');

        return ['id' => $card['id'], 'revision' => $card['reviewRevision']];
    }

    public function test_anexos_do_projeto_sao_congelados_no_envio_e_historico_so_mostra_os_nomes(): void
    {
        $disk = Storage::fake('chat-attachments');
        $disk->put('projeto/docs/texto.md', 'Texto original.');
        $disk->put('projeto/docs/mapa.json', '{"valor":1}');
        $disk->put('projeto/docs/binario', "a\0b");
        $id = $this->postJson('/api/projects', ['name' => 'Projeto', 'path' => $disk->path('projeto'), 'logo' => null])
            ->assertCreated()->json('id');
        $files = ['attachments' => [
            ['project' => $id, 'path' => 'docs', 'name' => 'texto.md'],
            ['project' => $id, 'path' => 'docs', 'name' => 'mapa.json'],
        ]];
        $this->postJson(self::SEND, $this->message() + ['attachments' => [
            ['project' => $id, 'path' => 'docs', 'name' => 'binario'],
        ]])->assertUnprocessable();
        $this->assertDatabaseCount('jobs', 0);
        $message = $this->message() + $files;
        $receipt = $this->postJson(self::SEND, $message)->assertAccepted()->json('receiptId');
        $disk->put('projeto/docs/texto.md', 'Texto alterado.');
        $this->postJson(self::SEND, $message)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->getJson(self::HISTORY)->assertOk()
            ->assertJsonPath('messages.0.attachments', [['name' => 'texto.md'], ['name' => 'mapa.json']])
            ->assertDontSee('Texto original.');
        $this->work(function ($text, $preferences, $continuation, $history, $review, $attachments) {
            self::assertSame([
                ['name' => 'texto.md', 'content' => 'Texto original.'],
                ['name' => 'mapa.json', 'content' => '{"valor":1}'],
            ], $attachments);

            return ['status' => 'completed', 'text' => 'Consulta concluída.'];
        });
    }

    /** Usa a fila do Laravel e substitui só a interação com o especialista. */
    private function work(callable $answer): void
    {
        $hexa = $this->createMock(HexaService::class);
        $hexa->expects(self::once())->method('turn')->willReturnCallback($answer);
        $this->app->instance(HexaService::class, $hexa);
        $this->artisan('queue:work database --once --sleep=0')->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_o_chat_exige_sessao_e_aceita_consulta_corporativa_remota_sem_projeto(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.81']);
        $this->getJson(self::INDEX)->assertOk()->assertExactJson(['conversations' => []]);
        $this->getJson(self::HISTORY)->assertNotFound();
        $this->postJson(self::SEND, $this->message(), ['Origin' => 'https://alheio.example'])->assertForbidden();
        $this->post(self::SEND, $this->message())->assertStatus(415);
        $this->assertDatabaseCount('conversations', 0);
        auth()->logout();
        $this->getJson(self::INDEX)->assertUnauthorized();
        $this->getJson(self::HISTORY)->assertUnauthorized();
        $this->postJson(self::SEND, $this->message())->assertUnauthorized();
    }

    #[TestWith(['text', null])]
    #[TestWith(['text', '   '])]
    #[TestWith(['text', "Invá\0lido"])]
    #[TestWith(['text', ['texto']])]
    #[TestWith(['clientMessageId', 'inválido'])]
    #[TestWith(['replyTo', 'inválido'])]
    #[TestWith(['project', 'madhive'])]
    #[TestWith(['specialist', 'mh-favo-operations-director'])]
    #[TestWith(['continuation', 'segredo'])]
    #[TestWith(['reference', 'card'])]
    public function test_rejeita_mensagens_invalidas_e_contexto_forjado(string $key, mixed $value): void
    {
        $this->postJson(self::SEND, [...$this->message(), $key => $value])->assertUnprocessable();
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_envio_atomico_com_recibo_estavel_e_limite_de_caracteres(): void
    {
        $this->postJson(self::SEND, $this->message(str_repeat('ç', 8001)))->assertUnprocessable();
        $message = $this->message(str_repeat('ç', 8000));
        $receipt = $this->postJson(self::SEND, $message)->assertAccepted()->json('receiptId');
        self::assertTrue(Str::isUuid($receipt));
        $this->postJson(self::SEND, $message)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->postJson(self::SEND, [...$message, 'text' => 'Outra pergunta'])->assertConflict();
        $this->postJson(self::SEND, $this->message())->assertConflict();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('turns', 1);
        $this->assertDatabaseHas('conversations', ['user_id' => auth()->id(), 'project' => null, 'transport' => 'codex']);
        $this->assertDatabaseHas('turns', ['state' => 'queued', 'specialist' => 'mh-hexa-knowledge-curator', 'revision' => null]);
        self::assertStringNotContainsString($message['text'], DB::table('jobs')->value('payload'));
        $this->getJson(self::INDEX)->assertOk()->assertJsonCount(1, 'conversations')
            ->assertJsonPath('conversations.0.id', self::ID)->assertJsonPath('conversations.0.state', 'queued');
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.text', $message['text'])->assertJsonPath('messages.0.author', 'creator');
    }

    #[TestWith(['id', null])]
    #[TestWith(['id', 'operation.authority'])]
    #[TestWith(['revision', null])]
    #[TestWith(['revision', '0.1'])]
    #[TestWith(['title', 'Título forjado'])]
    #[TestWith(['resources', []])]
    #[TestWith(['path', '../definitions/cards/operation.json'])]
    public function test_referencia_aceita_apenas_id_corporativo_e_revisao(string $key, mixed $value): void
    {
        $reference = [...$this->reference(), $key => $value];
        $this->postJson(self::SEND, [...$this->message(), 'reference' => $reference])->assertUnprocessable();
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_revisao_desatualizada_rejeita_envio_sem_reservar_o_recibo(): void
    {
        $reference = $this->reference();
        $message = $this->message();
        $this->postJson(self::SEND, [...$message, 'reference' => [...$reference, 'revision' => str_repeat('0', 64)]])
            ->assertConflict()->assertJsonPath('code', 'reference_changed');
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
        $this->postJson(self::SEND, [...$message, 'reference' => $reference])->assertAccepted();
    }

    public function test_recibo_identifica_tambem_o_cartao_e_a_revisao_e_preserva_o_recorte_privado(): void
    {
        $reference = $this->reference();
        $message = $this->message();
        $input = [...$message, 'reference' => $reference];
        $receipt = $this->postJson(self::SEND, $input)->assertAccepted()->json('receiptId');
        $this->postJson(self::SEND, $input)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->postJson(self::SEND, $message)->assertConflict();
        $this->postJson(self::SEND, [...$message, 'reference' => [...$reference, 'id' => 'language.rtl']])->assertConflict();
        $this->postJson(self::SEND, [...$message, 'reference' => [...$reference, 'revision' => str_repeat('0', 64)]])->assertConflict();
        $this->assertDatabaseCount('jobs', 1);
        $this->assertDatabaseCount('turns', 1);
        $this->assertDatabaseHas('turns', [
            'receipt_id' => $receipt, 'reference' => $reference['id'], 'reference_title' => 'Canais', 'revision' => $reference['revision'],
        ]);
        $encrypted = DB::table('turns')->value('review_snapshot');
        self::assertSame(app(CardReview::class)->resolve($reference['id'], $reference['revision']),
            json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR));
        $payload = DB::table('jobs')->value('payload');
        self::assertStringNotContainsString($encrypted, $payload);
        self::assertStringNotContainsString($reference['id'], $payload);
        $this->getJson(self::HISTORY)->assertOk()->assertJsonCount(1, 'messages')
            ->assertJsonPath('messages.0.reference', ['id' => $reference['id'], 'title' => 'Canais', 'revision' => $reference['revision']])
            ->assertDontSee([$encrypted, 'review_snapshot', 'resources']);
    }

    #[TestWith(['review_snapshot', null])]
    #[TestWith(['review_snapshot', 'incompleto'])]
    #[TestWith(['reference', 'language.rtl'])]
    #[TestWith(['revision', 'outra-revisao'])]
    public function test_recorte_ausente_corrompido_ou_de_outra_revisao_impede_a_chamada(string $field, ?string $value): void
    {
        $this->postJson(self::SEND, [...$this->message(), 'reference' => $this->reference()])->assertAccepted();
        DB::table('turns')->where('conversation_id', self::ID)->update([$field => $value]);
        $hexa = $this->createMock(HexaService::class);
        $hexa->expects(self::never())->method('turn');
        $this->app->instance(HexaService::class, $hexa);
        $this->artisan('queue:work database --once --sleep=0')->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);
        $this->getJson(self::HISTORY)->assertJsonPath('state', 'invalid')
            ->assertJsonPath('messages.1.author', 'system')->assertDontSee(['review_snapshot', 'resources']);
    }

    public function test_pausas_usam_o_mesmo_recorte_ate_a_proposta_e_a_proxima_consulta_e_livre(): void
    {
        $reference = $this->reference();
        $snapshot = app(CardReview::class)->resolve($reference['id'], $reference['revision']);
        $this->postJson(self::SEND, [...$this->message('Revise a pergunta.'), 'reference' => $reference])->assertAccepted();
        $this->work(function ($text, $preferences, $pause, $history, $review) use ($snapshot) {
            self::assertSame('Revise a pergunta.', $text);
            self::assertNull($pause);
            self::assertSame($snapshot, $review);

            return ['status' => 'needs_creator', 'text' => 'Quais canais?', 'continuation' => 'pausa-criador'];
        });
        $question = $this->getJson(self::HISTORY)->assertJsonPath('state', 'needs_creator')->json('messages.1.id');
        $reply = [...$this->message('Desktop e terminal.'), 'replyTo' => $question];
        $this->postJson(self::SEND, [...$reply, 'reference' => $reference])->assertConflict();
        $receipt = $this->postJson(self::SEND, $reply)->assertAccepted()->json('receiptId');
        $this->assertDatabaseHas('turns', [
            'receipt_id' => $receipt, 'revision' => $reference['revision'], 'reference' => null,
            'reference_title' => null, 'review_snapshot' => null,
        ]);
        $this->work(function ($text, $preferences, $pause, $history, $review) use ($snapshot) {
            self::assertSame('Desktop e terminal.', $text);
            self::assertSame('pausa-criador', $pause);
            self::assertSame($snapshot, $review);

            return ['status' => 'continue', 'text' => 'Parcial', 'continuation' => 'pausa-tecnica'];
        });
        $this->getJson(self::HISTORY)->assertJsonPath('state', 'queued')->assertJsonCount(3, 'messages')
            ->assertJsonMissingPath('messages.2.reference');
        $proposal = ['revision' => $reference['revision'], 'changes' => [[
            'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => $reference['id'],
            'proposal' => 'Incluir exemplos de canais.', 'rationale' => 'Esclarecer o termo canais.',
            'impact' => 'Preserva o formato das respostas.', 'evidence' => [$reference['id']],
        ]]];
        $this->work(function ($text, $preferences, $pause, $history, $review) use ($snapshot, $proposal) {
            self::assertSame('', $text);
            self::assertSame('pausa-tecnica', $pause);
            self::assertSame($snapshot, $review);

            return ['status' => 'completed', 'text' => 'Sugiro exemplos.', 'presentation' => ['proposal' => $proposal]];
        });
        $this->getJson(self::HISTORY)->assertJsonPath('state', 'completed')->assertJsonCount(4, 'messages')
            ->assertJsonPath('messages.3.proposal', $proposal)->assertJsonPath('messages.3.text', 'Sugiro exemplos.')
            ->assertDontSee(['review_snapshot', 'resources', 'pausa-criador', 'pausa-tecnica', 'Parcial']);

        $this->postJson(self::SEND, $this->message('Outra dúvida.'))->assertAccepted();
        $this->work(function ($text, $preferences, $pause, $history, $review) {
            self::assertNull($pause);
            self::assertNull($review);
            self::assertSame(['author' => 'mh-hexa-knowledge-curator', 'text' => 'Sugiro exemplos.'], $history[3]);

            return ['status' => 'completed', 'text' => 'Nova resposta.'];
        });
        $this->getJson(self::HISTORY)->assertJsonPath('state', 'completed')->assertJsonCount(6, 'messages')
            ->assertJsonMissingPath('messages.4.reference')->assertJsonMissingPath('messages.5.proposal');
        self::assertSame(1, DB::table('turns')->whereNotNull('review_snapshot')->count());
    }

    public function test_falha_na_fila_desfaz_o_primeiro_envio_e_o_cadastro(): void
    {
        Event::listen(JobQueued::class, static fn () => throw new RuntimeException('Fila inacessível'));
        $this->postJson(self::SEND, $this->message())->assertServerError();
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('turns', 0);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_contextos_transporte_e_usuario_nao_compartilham_conversas_mesmo_com_o_mesmo_id(): void
    {
        $this->postJson(self::SEND, $this->message())->assertAccepted();
        $this->getJson('/api/discovery/workspace')->assertJsonPath('conversations', []);
        $this->getJson('/api/discovery/conversations/'.self::ID)->assertNotFound();
        $this->postJson('/api/discovery/conversations/'.self::ID.'/messages',
            [...$this->message(), 'revision' => hash_file('sha256', config('madhive.briefing'))])->assertNotFound();

        $owner = auth()->id();
        $chat = app(ChatService::class);
        self::assertSame([], $chat->conversations($owner, 'madhive'));
        DB::table('conversations')->where('id', self::ID)->update(['project' => 'madhive']);
        self::assertSame(self::ID, $chat->history($owner, self::ID, 'madhive')['id']);
        $this->getJson(self::HISTORY)->assertNotFound();
        $this->postJson(self::SEND, $this->message())->assertNotFound();
        DB::table('conversations')->where('id', self::ID)->update(['project' => null]);

        $this->actingAs(User::create(['name' => 'Outro', 'email' => 'outro@example.test', 'password' => Str::random()]));
        $this->getJson(self::INDEX)->assertJsonPath('conversations', []);
        $this->getJson(self::HISTORY)->assertNotFound();
        $this->postJson(self::SEND, $this->message())->assertNotFound();
        $this->assertDatabaseCount('turns', 1);
    }

    public function test_retomada_recupera_autoria_blocos_e_configuracao_e_recusa_segunda_resposta(): void
    {
        $message = $this->message();
        $this->postJson(self::SEND, $message)->assertAccepted();
        $blocks = [
            ['type' => 'text', 'text' => 'O alcance muda o critério.'],
            ['type' => 'question', 'question' => 'Onde?', 'multiple' => false, 'free_text' => true,
                'options' => [['id' => 'company', 'label' => 'Na empresa'], ['id' => 'project', 'label' => 'No projeto']]],
        ];
        $this->work(function ($text, $preferences, $pause, $history) use ($message, $blocks) {
            self::assertSame($message['text'], $text);
            self::assertNull($pause);
            self::assertNull($preferences['model']);
            self::assertSame([], $history);

            return ['status' => 'needs_creator', 'text' => 'Onde?', 'continuation' => 'sessão-privada',
                'presentation' => ['blocks' => $blocks, 'private' => 'restrito']];
        });
        $encrypted = DB::table('turns')->value('continuation');
        self::assertSame('sessão-privada', Crypt::decryptString($encrypted));
        $question = $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('state', 'needs_creator')
            ->assertJsonPath('messages.1.blocks', $blocks)->assertJsonPath('messages.1.author', 'mh-hexa-knowledge-curator')
            ->assertJsonPath('messages.1.replyTo', $message['clientMessageId'])
            ->assertDontSee([$encrypted, 'sessão-privada', 'executor_config', 'restrito', 'continuation'])
            ->json('messages.1.id');

        DB::table('codex_preferences')->insert(['specialist' => '*', 'model' => 'outro-modelo']);
        $reply = $this->message('Na empresa.');
        $this->postJson(self::SEND, $reply)->assertConflict();
        $this->postJson(self::SEND, [...$reply, 'replyTo' => (string) Str::uuid()])->assertConflict();
        $reply['replyTo'] = $question;
        $this->postJson(self::SEND, $reply)->assertAccepted();
        $this->postJson(self::SEND, [...$reply, 'clientMessageId' => (string) Str::uuid()])->assertConflict();
        $this->work(function ($text, $preferences, $pause, $history) {
            self::assertSame('Na empresa.', $text);
            self::assertSame('sessão-privada', $pause);
            self::assertNull($preferences['model']);
            self::assertSame([], $history);

            return ['status' => 'completed', 'text' => 'Separe perguntas independentes.'];
        });
        $this->getJson(self::HISTORY)->assertJsonCount(4, 'messages')->assertJsonPath('state', 'completed')
            ->assertJsonPath('messages.2.replyTo', $question)->assertJsonPath('messages.3.author', 'mh-hexa-knowledge-curator');
        $this->postJson(self::SEND, [...$reply, 'clientMessageId' => (string) Str::uuid()])->assertConflict();
        $this->postJson(self::SEND, $this->message('Um exemplo?'))->assertAccepted();
        $this->work(function ($text, $preferences, $pause, $history) {
            self::assertSame('Um exemplo?', $text);
            self::assertNull($pause);
            self::assertNull($preferences['model']);
            self::assertCount(4, $history);
            self::assertSame(['author' => 'mh-hexa-knowledge-curator', 'text' => 'Separe perguntas independentes.'], $history[3]);

            return ['status' => 'completed', 'text' => 'Idiomas e direção da escrita.'];
        });
        $this->getJson(self::HISTORY)->assertJsonCount(6, 'messages')->assertJsonPath('state', 'completed');
    }

    public function test_continuacao_tecnica_tem_limite_e_um_unico_resultado_no_historico(): void
    {
        $receipt = $this->postJson(self::SEND, $this->message())->assertAccepted()->json('receiptId');
        for ($i = 0; $i < 3; $i++) {
            $this->work(function ($text, $preferences, $pause) use ($i) {
                self::assertSame($i === 0 ? null : 'pausa-'.$i, $pause);
                self::assertSame($i === 0, $text !== '');

                return ['status' => 'continue', 'text' => 'Parcial', 'continuation' => 'pausa-'.($i + 1)];
            });
            if ($i < 2) {
                $this->getJson(self::HISTORY)->assertJsonPath('state', 'queued')->assertJsonCount(1, 'messages');
                $this->assertDatabaseCount('jobs', 1);
                (new ExecuteChatTurn($receipt, $i))->failed(null);
            }
        }
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('turns', 1);
        $this->getJson(self::HISTORY)->assertJsonCount(2, 'messages')->assertJsonPath('state', 'failed')
            ->assertJsonPath('messages.1.author', 'system')->assertDontSee('Parcial');
    }

    #[TestWith([OutputValidationError::class, 'invalid'])]
    #[TestWith([ConfigurationError::class, 'failed'])]
    #[TestWith([RuntimeException::class, 'uncertain'])]
    public function test_erro_nao_vaza_dados_privados_nem_repete_o_transporte(string $exception, string $state): void
    {
        $input = $this->message();
        $receipt = $this->postJson(self::SEND, $input)->assertAccepted()->json('receiptId');
        $this->work(static fn () => throw new $exception('Dado sensível'));
        $this->getJson(self::HISTORY)->assertJsonCount(2, 'messages')->assertJsonPath('state', $state)
            ->assertJsonPath('messages.1.author', 'system')->assertDontSee('Dado sensível');
        $this->postJson(self::SEND, $input)->assertAccepted()->assertJsonPath('receiptId', $receipt);
        $this->assertDatabaseCount('jobs', 0);
        if ($state === 'uncertain') {
            $this->postJson(self::SEND, $this->message())->assertConflict();
        }
    }
}
