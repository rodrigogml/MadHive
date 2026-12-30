<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\HexaService;
use App\Knowledge\Service\KnowledgeCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;

final class ChatProposalTest extends AuthenticatedPilotTestCase
{
    private const CONVERSATION = '15a003ae-78aa-4a39-aeba-c42963299d38';

    private const HISTORY = '/api/chat/conversations/'.self::CONVERSATION;

    private const QUESTION = 'Quais canais de operação e ambientes serão utilizados?';

    private const MODULE = 'cards/operation.json';

    private FilesystemAdapter $definitions;

    /** Até as revisões enviadas à Hexa são calculadas sobre a cópia exclusiva deste teste. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->definitions = Storage::fake('proposal-definitions-'.getmypid());
        $root = $this->definitions->path('');
        self::assertNotSame(realpath(base_path('../definitions')), realpath($root));
        self::assertTrue(File::copyDirectory(base_path('../definitions'), $root));
        // Uma resolução acidental pelo catálogo de origem também deve falhar por divergência da revisão.
        $module = $this->definitions->json(self::MODULE);
        $module['title'] = 'Módulo isolado de teste';
        $this->definitions->put(self::MODULE, json_encode($module, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->app->instance(KnowledgeCatalog::class, new KnowledgeCatalog($root));
        self::assertSame(realpath($root), realpath(app(KnowledgeCatalog::class)->root()));
    }

    /** Executa a fila em SQLite. A única chamada substituída é o transporte para a Hexa. */
    private function turn(array $message, array $reply): string
    {
        $this->postJson(self::HISTORY.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Revise a pergunta.', ...$message,
        ])->assertAccepted();
        $hexa = $this->createMock(HexaService::class);
        $hexa->expects(self::once())->method('turn')->willReturn($reply);
        $this->app->instance(HexaService::class, $hexa);
        $this->artisan('queue:work database --once --sleep=0')->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);

        return DB::table('turns')->latest('id')->value('response_id');
    }

    private function proposal(
        int $pauses = 0, bool $legacy = false, string $id = 'operation.channels', string $question = self::QUESTION,
    ): string {
        $modules = $this->getJson('/api/knowledge')->assertOk()->json('modules');
        $card = collect($modules)->pluck('cards')->flatten(1)->firstWhere('id', $id);
        $message = ['reference' => ['id' => $id, 'revision' => $card['reviewRevision']]];
        for ($i = 0; $i < $pauses; $i++) {
            $replyTo = $this->turn($message, [
                'status' => 'needs_creator', 'text' => 'Qual é o público?', 'continuation' => 'pausa privada',
            ]);
            $message = ['replyTo' => $replyTo, 'text' => 'Usuários internos.'];
        }
        $change = [
            'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => $id,
            'proposal' => $legacy ? 'Incluir exemplos de canais.' : ['question' => $question],
            'rationale' => 'Explicitar a operação.', 'impact' => 'Mantém as respostas anteriores.', 'evidence' => [$id],
        ];
        $response = $this->turn($message, [
            'status' => 'completed', 'text' => 'Proposta de revisão.',
            'presentation' => [
                'proposal' => ['revision' => $card['reviewRevision'], 'changes' => [$change]],
                'private' => 'mensagem interna',
            ],
        ]);

        return self::HISTORY.'/proposals/'.$response;
    }

    public function test_cartao_individual_permite_recomendacao_sem_publicar_pergunta(): void
    {
        $this->getJson($this->proposal(legacy: true, id: 'vision.project-purpose'))
            ->assertOk()->assertJsonPath('card.intent', 'Compreender a essência do projeto, sua razão de existir, o problema que procura resolver e a quem se destina.')
            ->assertJsonMissingPath('card.question');
        $this->getJson($this->proposal(id: 'vision.project-purpose'))->assertConflict();
    }

    private function approve(string $url): array
    {
        $id = $this->getJson($url)->assertOk()->json('comparisonId');

        return $this->postJson($url, ['comparisonId' => $id, 'decision' => 'approved'])
            ->assertOk()->assertJsonPath('decision.state', 'approved')->assertJsonMissingPath('decision.publication')->json();
    }

    private function fingerprints(): array
    {
        $files = [];
        foreach ($this->definitions->allFiles() as $name) {
            $files[$name] = hash_file('sha256', $this->definitions->path($name));
        }

        return $files;
    }

    private function changeCatalog(bool $remove = false): void
    {
        $module = $this->definitions->json(self::MODULE);
        if ($remove) {
            array_shift($module['cards']);
        } else {
            $module['cards'][0]['question'] = 'Outra pergunta da empresa?';
        }
        $this->definitions->put(self::MODULE, json_encode($module, JSON_THROW_ON_ERROR));
    }

    public function test_compara_apos_duas_pausas_e_registra_a_redacao_sem_publicar_ou_rechamar_a_hexa(): void
    {
        $catalog = $this->getJson('/api/knowledge')->assertOk()->json();
        $url = $this->proposal(pauses: 2);
        $turn = DB::table('turns')->latest('id')->first();
        $proposal = json_decode($turn->presentation, true)['proposal'];
        $view = $this->getJson($url)->assertOk()
            ->assertDontSee(['resources', 'review_snapshot', 'executor_config', 'pausa privada', 'mensagem interna'])
            ->json();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $view['comparisonId']);
        $this->getJson($url)->assertExactJson([
            'comparisonId' => $view['comparisonId'], 'current' => true, 'decision' => null, 'proposal' => $proposal,
            'card' => [
                'id' => 'operation.channels', 'title' => 'Canais', 'revision' => $turn->revision,
                'question' => 'Quais canais e ambientes serão usados para operar o produto?',
            ],
            'consumers' => [['work' => 'discovery-briefing', 'title' => 'Discovery Briefing', 'path' => '/topics/channels']],
        ]);
        $this->getJson(self::HISTORY)->assertJsonMissingPath('messages.5.decision');
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'approved'];
        $approved = $this->postJson($url, $input)->assertOk()->assertJsonPath('decision.state', 'approved')->json();
        self::assertMatchesRegularExpression('/T\d{2}:\d{2}:\d{2}\.\d{6}Z$/', $approved['decision']['at']);
        $this->travel(10)->minutes();
        $this->postJson($url, $input)->assertOk()->assertExactJson($approved);
        $this->getJson($url)->assertOk()->assertExactJson($approved);
        $this->postJson($url, [...$input, 'decision' => 'declined'])->assertConflict();
        $this->getJson(self::HISTORY)->assertOk()->assertJsonMissingPath('messages.1.decision')
            ->assertJsonMissingPath('messages.3.decision')->assertJsonMissingPath('messages.4.decision')
            ->assertJsonPath('messages.5.decision', $approved['decision'])->assertJsonPath('messages.5.proposal', $proposal);
        $this->assertDatabaseCount('chat_proposal_decisions', 1);
        $this->assertDatabaseHas('chat_proposal_decisions', [
            'turn_id' => $turn->id, 'user_id' => auth()->id(), 'comparison_id' => $view['comparisonId'],
            'revision' => $turn->revision, 'state' => 'approved',
        ]);
        self::assertSame($proposal, json_decode(DB::table('chat_proposal_decisions')->value('proposal'), true));
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('turns', 3);
        $this->getJson('/api/knowledge')->assertExactJson($catalog);
        $this->changeCatalog();
        $this->postJson($url, $input)->assertOk()->assertExactJson([...$approved, 'current' => false]);
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_cartao_alterado_ou_removido_conserva_comparacao_e_recusa_mas_impede_aprovacao(bool $remove): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        $this->changeCatalog($remove);
        $this->getJson($url)->assertOk()->assertExactJson([...$view, 'current' => false]);
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'approved'];
        $this->postJson($url, $input)->assertConflict();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
        $this->postJson($url, [...$input, 'decision' => 'declined'])->assertOk()->assertJsonPath('decision.state', 'declined');
        $this->assertDatabaseHas('chat_proposal_decisions', ['state' => 'declined']);
    }

    public function test_recomendacao_textual_pode_ser_recusada_mas_nunca_aprovada(): void
    {
        $url = $this->proposal(legacy: true);
        $view = $this->getJson($url)->assertOk()->assertJsonPath('proposal.changes.0.proposal', 'Incluir exemplos de canais.')->json();
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'];
        $this->postJson($url, [...$input, 'decision' => 'approved'])->assertConflict();
        $refusal = $this->postJson($url, $input)->assertOk()->assertJsonPath('decision.state', 'declined')->json();
        $this->postJson($url, $input)->assertOk()->assertExactJson($refusal);
        $this->postJson($url, [...$input, 'decision' => 'approved'])->assertConflict();
        $this->getJson(self::HISTORY)->assertJsonPath('messages.1.decision', $refusal['decision']);
        $this->assertDatabaseCount('chat_proposal_decisions', 1);
    }

    public function test_comparacao_identifica_a_resposta_e_a_proposta_exatas(): void
    {
        $url = $this->proposal(id: 'ui.recovery');
        $view = $this->getJson($url)->assertOk()->assertJsonPath('consumers', [])->json();
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'approved'];
        $other = $this->proposal(id: 'ui.recovery');
        $this->postJson($other, $input)->assertConflict();
        $this->postJson($url, [...$input, 'comparisonId' => str_repeat('0', 64)])->assertConflict();
        $proposal = $view['proposal'];
        $proposal['changes'][0]['proposal']['question'] = 'O que fazer em caso de erro?';
        DB::table('turns')->where('response_id', basename($url))->update(['presentation' => json_encode(['proposal' => $proposal])]);
        $this->postJson($url, $input)->assertConflict();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    public function test_historico_nao_atribui_a_decisao_a_outro_texto_quando_a_resposta_e_alterada(): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'approved'];
        $this->postJson($url, $input)->assertOk();
        $proposal = $view['proposal'];
        $proposal['changes'][0]['proposal']['question'] = 'Quais dispositivos?';
        DB::table('turns')->update(['presentation' => json_encode(['proposal' => $proposal])]);
        $this->getJson($url)->assertConflict();
        $this->postJson($url, $input)->assertConflict();
        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('messages.1.decision.state', 'approved')
            ->assertJsonPath('messages.1.proposal', $view['proposal']);
    }

    public function test_entrada_fechada_sem_texto_de_substituicao_ou_decisao_por_query_string(): void
    {
        $url = $this->proposal();
        $id = $this->getJson($url)->assertOk()->json('comparisonId');
        $input = ['comparisonId' => $id, 'decision' => 'approved'];
        foreach ([
            [], ['decision' => 'approved'], ['comparisonId' => $id], [...$input, 'decision' => 'published'],
            [...$input, 'decision' => ['approved']], [...$input, 'comparisonId' => 'texto'], [...$input, 'user_id' => auth()->id()],
            [...$input, 'proposal' => ['question' => 'Alterada?']], [...$input, 'question' => 'Alterada?'],
        ] as $invalid) {
            $this->postJson($url, $invalid)->assertUnprocessable();
        }
        $this->postJson($url.'?decision=approved', ['comparisonId' => $id])->assertUnprocessable();
        $this->postJson($url, $input, ['Origin' => 'https://alheio.example'])->assertForbidden();
        $this->post($url, $input)->assertStatus(415);
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    public function test_acesso_restrito_a_sessao_e_a_conversa_do_dono(): void
    {
        $url = $this->proposal();
        $input = ['comparisonId' => $this->getJson($url)->assertOk()->json('comparisonId'), 'decision' => 'approved'];
        $this->getJson(str_replace(self::CONVERSATION, (string) Str::uuid(), $url))->assertNotFound();
        $this->getJson(self::HISTORY.'/proposals/invalida')->assertNotFound();
        $this->getJson(self::HISTORY.'/proposals/'.DB::table('turns')->value('client_message_id'))->assertNotFound();
        $this->actingAs(User::create(['name' => 'Outra', 'email' => 'outra@example.test', 'password' => Str::random()]));
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, $input)->assertNotFound();
        auth()->logout();
        $this->getJson($url)->assertUnauthorized();
        $this->postJson($url, $input)->assertUnauthorized();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    #[TestWith(['conversations', 'project', 'madhive'])]
    #[TestWith(['conversations', 'transport', 'simulated'])]
    #[TestWith(['turns', 'transport', 'simulated'])]
    #[TestWith(['turns', 'specialist', 'mh-favo-operations-director'])]
    #[TestWith(['turns', 'response_author', 'mh-favo-operations-director'])]
    #[TestWith(['turns', 'state', 'needs_creator'])]
    #[TestWith(['turns', 'presentation', null])]
    public function test_exige_turno_concluido_da_hexa_com_proposta_corporativa(string $table, string $key, ?string $value): void
    {
        $url = $this->proposal();
        DB::table($table)->update([$key => $value]);
        $this->getJson($url)->assertNotFound();
        $this->postJson($url, ['comparisonId' => str_repeat('a', 64), 'decision' => 'declined'])->assertNotFound();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    #[TestWith(['review_snapshot', null])]
    #[TestWith(['review_snapshot', 'privado'])]
    #[TestWith(['reference', 'language.rtl'])]
    #[TestWith(['revision', 'outra'])]
    #[TestWith(['state', 'completed'])]
    #[TestWith(['response_id', 'd55c8bde-7ec8-45ce-812b-d3fa14b00971'])]
    public function test_rejeita_pausa_invalida_ou_recorte_corrompido(string $key, ?string $value): void
    {
        $url = $this->proposal(pauses: 1);
        $input = ['comparisonId' => $this->getJson($url)->assertOk()->json('comparisonId'), 'decision' => 'approved'];
        DB::table('turns')->whereNull('reply_to')->update([$key => $value]);
        $this->getJson($url)->assertConflict()->assertDontSee(['privado', 'review_snapshot', 'resources']);
        $this->postJson($url, $input)->assertConflict();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    public function test_confere_a_revisao_do_conteudo_do_recorte(): void
    {
        $url = $this->proposal();
        $snapshot = json_decode(Crypt::decryptString(DB::table('turns')->value('review_snapshot')), true);
        $snapshot['resources'][0]['content'] = 'outro cartão';
        DB::table('turns')->update(['review_snapshot' => Crypt::encryptString(json_encode($snapshot))]);
        $this->getJson($url)->assertConflict()->assertDontSee('outro cartão');
    }

    public function test_publica_apenas_a_pergunta_aprovada_e_preserva_a_comparacao_original_apos_pausa(): void
    {
        // A pergunta original também aparece em outra posição. Uma substituição global corromperia o segundo cartão.
        $module = $this->definitions->json(self::MODULE);
        $module['cards'][1]['question'] = $module['cards'][0]['question'];
        $bytes = static fn (array $data) => str_replace("\n", "\r\n",
            json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT))."\r\n";
        $this->definitions->put(self::MODULE, $bytes($module));
        $expected = $this->fingerprints();
        $url = $this->proposal(pauses: 1);
        $approved = $this->approve($url);
        self::assertSame($expected, $this->fingerprints());
        $input = ['comparisonId' => $approved['comparisonId']];
        $this->travel(5)->minutes();
        $published = $this->postJson($url.'/publish', $input)->assertOk()->assertJsonPath('current', false)
            ->assertJsonPath('decision.state', 'approved')->assertJsonPath('decision.at', $approved['decision']['at'])
            ->assertDontSee(['review_snapshot', 'resources', 'executor_config', 'mensagem interna'])->json();

        $module['cards'][0]['question'] = self::QUESTION;
        self::assertSame($bytes($module), $this->definitions->get(self::MODULE));
        $expected[self::MODULE] = hash('sha256', $bytes($module));
        self::assertSame($expected, $this->fingerprints());
        $modules = $this->getJson('/api/knowledge')->assertOk()->json('modules');
        $updated = collect($modules)->pluck('cards')->flatten(1)->firstWhere('id', 'operation.channels');
        self::assertSame(self::QUESTION, $updated['question']);
        self::assertNotSame($approved['card']['revision'], $updated['reviewRevision']);
        $publication = $published['decision']['publication'];
        self::assertGreaterThan($approved['decision']['at'], $publication['at']);
        self::assertSame($updated['reviewRevision'], $publication['revision']);
        self::assertEquals([
            ...$approved, 'current' => false,
            'decision' => [...$approved['decision'], 'publication' => ['at' => $publication['at'], 'revision' => $updated['reviewRevision']]],
        ], $published);
        $this->getJson($url)->assertOk()->assertExactJson($published);
        $this->getJson(self::HISTORY)->assertOk()->assertJsonMissingPath('messages.1.decision')
            ->assertJsonPath('messages.3.decision', $published['decision'])
            ->assertJsonPath('messages.3.proposal', $approved['proposal']);
        $this->assertDatabaseHas('chat_proposal_publications', [
            'turn_id' => DB::table('turns')->where('response_id', basename($url))->value('id'),
            'user_id' => auth()->id(), 'comparison_id' => $approved['comparisonId'], 'revision' => $updated['reviewRevision'],
            'card_id' => 'operation.channels', 'module' => 'operation', 'module_version' => $module['version'],
        ]);

        $this->travel(5)->minutes();
        $this->postJson($url.'/publish', $input)->assertOk()->assertExactJson($published);
        $this->postJson($url.'/publish', ['comparisonId' => str_repeat('0', 64)])->assertConflict();
        self::assertSame($expected, $this->fingerprints());
        $this->assertDatabaseCount('chat_proposal_publications', 1);
        $this->assertDatabaseCount('chat_proposal_decisions', 1);
        $this->assertDatabaseCount('turns', 2);
        $this->assertDatabaseCount('jobs', 0);
    }

    public function test_publicacao_exige_aprovacao_explicita_da_mesma_resposta(): void
    {
        $before = $this->fingerprints();
        $url = $this->proposal();
        $input = ['comparisonId' => $this->getJson($url)->assertOk()->json('comparisonId')];
        $this->postJson($url.'/publish', $input)->assertConflict();
        $this->postJson($url, [...$input, 'decision' => 'declined'])->assertOk();
        $this->postJson($url.'/publish', $input)->assertConflict();
        $other = $this->proposal();
        $approved = $this->approve($other);
        $this->postJson($other.'/publish', $input)->assertConflict();
        $this->postJson($url.'/publish', ['comparisonId' => $approved['comparisonId']])->assertConflict();
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_publicacao_exige_o_dono_da_conversa_corporativa_e_a_resposta_da_hexa(): void
    {
        $before = $this->fingerprints();
        $url = $this->proposal();
        $input = ['comparisonId' => $this->approve($url)['comparisonId']];
        $endpoint = $url.'/publish';
        $this->postJson(str_replace(self::CONVERSATION, (string) Str::uuid(), $endpoint), $input)->assertNotFound();
        $this->postJson(self::HISTORY.'/proposals/'.DB::table('turns')->value('client_message_id').'/publish', $input)
            ->assertNotFound();
        DB::table('conversations')->update(['project' => 'madhive']);
        $this->postJson($endpoint, $input)->assertNotFound();
        DB::table('conversations')->update(['project' => null]);
        DB::table('turns')->update(['response_author' => 'mh-favo-operations-director']);
        $this->postJson($endpoint, $input)->assertNotFound();
        DB::table('turns')->update(['response_author' => 'mh-hexa-knowledge-curator']);
        $this->actingAs(User::create(['name' => 'Outra', 'email' => 'outra@example.test', 'password' => Str::random()]));
        $this->postJson($endpoint, $input)->assertNotFound();
        auth()->logout();
        $this->postJson($endpoint, $input)->assertUnauthorized();
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_publicacao_nao_aceita_substituicao_por_payload_ou_query_string(): void
    {
        $before = $this->fingerprints();
        $url = $this->proposal();
        $input = ['comparisonId' => $this->approve($url)['comparisonId']];
        $endpoint = $url.'/publish';
        foreach ([
            [], ['comparisonId' => null], ['comparisonId' => ['id']], ['comparisonId' => 'texto'],
            [...$input, 'question' => 'Outra?'], [...$input, 'proposal' => ['question' => 'Outra?']],
            [...$input, 'decision' => 'approved'], [...$input, 'revision' => str_repeat('a', 64)],
            [...$input, 'path' => 'cards/operation.json'], [...$input, 'user_id' => auth()->id()],
        ] as $invalid) {
            $this->postJson($endpoint, $invalid)->assertUnprocessable();
        }
        $this->postJson($endpoint.'?comparisonId='.$input['comparisonId'])->assertUnprocessable();
        $this->postJson($endpoint, $input, ['Origin' => 'https://alheio.example'])->assertForbidden();
        $this->post($endpoint, $input)->assertStatus(415);
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        self::assertSame($before, $this->fingerprints());
    }

    #[TestWith(['pergunta'])]
    #[TestWith(['remocao'])]
    #[TestWith(['vinculo'])]
    public function test_aprovacao_obsoleta_nao_sobrescreve_alteracoes_posteriores(string $change): void
    {
        $url = $this->proposal();
        $approved = $this->approve($url);
        if ($change === 'vinculo') {
            $path = 'repertoires/discovery-briefing.json';
            $work = $this->definitions->json($path);
            $work['bindings'][1]['targets']['operation.channels']['priority'] = 'normal';
            $this->definitions->put($path, json_encode($work, JSON_THROW_ON_ERROR));
        } else {
            $this->changeCatalog($change === 'remocao');
        }
        $before = $this->fingerprints();
        $this->postJson($url.'/publish', ['comparisonId' => $approved['comparisonId']])->assertConflict();
        $this->getJson($url)->assertOk()->assertExactJson([...$approved, 'current' => false]);
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_apenas_uma_das_propostas_aprovadas_sobre_a_mesma_revisao_pode_ser_publicada(): void
    {
        $first = $this->proposal();
        $firstView = $this->approve($first);
        $other = $this->proposal(question: 'Em quais canais o produto será utilizado?');
        $otherView = $this->approve($other);
        self::assertSame($firstView['card']['revision'], $otherView['card']['revision']);
        $this->postJson($first.'/publish', ['comparisonId' => $firstView['comparisonId']])->assertOk();
        $before = $this->fingerprints();
        $this->postJson($other.'/publish', ['comparisonId' => $otherView['comparisonId']])->assertConflict();
        $this->getJson($other)->assertOk()->assertExactJson([...$otherView, 'current' => false]);
        $this->assertDatabaseCount('chat_proposal_publications', 1);
        $this->assertDatabaseCount('chat_proposal_decisions', 2);
        self::assertSame(self::QUESTION, $this->definitions->json(self::MODULE)['cards'][0]['question']);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_publicacao_rejeita_conteudo_adulterado_depois_da_aprovacao(): void
    {
        $before = $this->fingerprints();
        $url = $this->proposal();
        $approved = $this->approve($url);
        $proposal = $approved['proposal'];
        $proposal['changes'][0]['proposal']['question'] = 'Qual é o novo alvo?';
        DB::table('chat_proposal_decisions')->update(['proposal' => json_encode($proposal, JSON_THROW_ON_ERROR)]);
        $this->postJson($url.'/publish', ['comparisonId' => $approved['comparisonId']])->assertConflict();
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_falha_ao_gravar_o_recibo_preserva_o_catalogo_e_permite_nova_tentativa(): void
    {
        $url = $this->proposal();
        $approved = $this->approve($url);
        $input = ['comparisonId' => $approved['comparisonId']];
        $before = $this->fingerprints();
        DB::statement("CREATE TRIGGER fail_publication BEFORE INSERT ON chat_proposal_publications
            BEGIN SELECT RAISE(ABORT, 'falha privada no banco'); END");
        $this->postJson($url.'/publish', $input)->assertStatus(503)
            ->assertDontSee(['falha privada no banco', 'review_snapshot', 'chat_proposal_publications']);
        self::assertSame($before, $this->fingerprints());
        $this->assertDatabaseCount('chat_proposal_publications', 0);
        $this->getJson($url)->assertOk()->assertExactJson($approved);
        DB::statement('DROP TRIGGER fail_publication');
        $this->postJson($url.'/publish', $input)->assertOk();
        $this->assertDatabaseCount('chat_proposal_publications', 1);
    }

    private function interruptConfirmation(): array
    {
        $url = $this->proposal();
        $input = ['comparisonId' => $this->approve($url)['comparisonId']];
        DB::statement("CREATE TRIGGER fail_confirmation BEFORE UPDATE OF published_at ON chat_proposal_publications
            BEGIN SELECT RAISE(ABORT, 'falha privada na confirmação'); END");
        $this->postJson($url.'/publish', $input)->assertStatus(503)
            ->assertDontSee(['falha privada na confirmação', 'chat_proposal_publications']);
        DB::statement('DROP TRIGGER fail_confirmation');

        $receipt = DB::table('chat_proposal_publications')->sole();
        self::assertNull($receipt->published_at);
        self::assertSame(self::QUESTION, $this->definitions->json(self::MODULE)['cards'][0]['question']);
        $this->getJson($url)->assertOk()->assertJsonPath('current', false)
            ->assertJsonPath('decision.pending', true)->assertJsonMissingPath('decision.publication');
        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('messages.1.decision.pending', true);

        return [$url, $input, $receipt];
    }

    #[TestWith([false])]
    #[TestWith([true])]
    public function test_retomada_recusa_pergunta_alterada_ou_removida_sem_confirmar_o_recibo(bool $remove): void
    {
        [$url, $input] = $this->interruptConfirmation();
        $this->changeCatalog($remove);
        $before = $this->fingerprints();
        $this->postJson($url.'/publish', $input)->assertConflict();
        self::assertNull(DB::table('chat_proposal_publications')->sole()->published_at);
        self::assertSame($before, $this->fingerprints());
    }

    public function test_reenvio_apos_falha_na_confirmacao_conclui_o_recibo_sem_reescrever_o_modulo(): void
    {
        [$url, $input, $receipt] = $this->interruptConfirmation();
        // Mudar só o espaço final mantém a revisão e permite detectar uma gravação redundante.
        $this->definitions->put(self::MODULE, $this->definitions->get(self::MODULE)."\r\n");
        $before = $this->fingerprints();
        $published = $this->postJson($url.'/publish', $input)->assertOk()
            ->assertJsonPath('decision.publication.revision', $receipt->revision)
            ->assertJsonMissingPath('decision.pending')->json();
        self::assertSame($before, $this->fingerprints());
        $this->getJson($url)->assertOk()->assertExactJson($published);
        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('messages.1.decision', $published['decision']);
        $this->assertDatabaseCount('chat_proposal_publications', 1);
    }

    public function test_propostas_adulteradas_nao_autorizam_decisao(): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        $change = $view['proposal']['changes'][0];
        $invalid = [
            [...$view['proposal'], 'revision' => str_repeat('0', 64)],
            [...$view['proposal'], 'changes' => [$change, $change]],
            [...$view['proposal'], 'changes' => []],
        ];
        foreach ([
            ['target' => 'language.rtl'], ['kind' => 'module'], ['scope' => 'extension'], ['action' => 'create'],
            ['evidence' => []], ['evidence' => ['fora']], ['evidence' => [null]], ['evidence' => 'operation.channels'],
            ['proposal' => ['question' => '   ']], ['proposal' => ['question' => "teste\0"]], ['proposal' => ['question' => 23]],
            ['proposal' => ['question' => ' '.$view['card']['question'].' ']],
            ['proposal' => ['question' => self::QUESTION, 'title' => 'Outro']], ['extra' => 'indevido'],
        ] as $fields) {
            $invalid[] = [...$view['proposal'], 'changes' => [[...$change, ...$fields]]];
        }
        foreach ($invalid as $proposal) {
            DB::table('turns')->update(['presentation' => json_encode(['proposal' => $proposal])]);
            $this->getJson($url)->assertConflict();
            $this->postJson($url, ['comparisonId' => $view['comparisonId'], 'decision' => 'approved'])->assertConflict();
        }
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }
}
