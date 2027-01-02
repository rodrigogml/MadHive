<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Access\Entity\User;
use App\Knowledge\Service\HexaService;
use App\Knowledge\Service\NavigationCatalog;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;

final class ChatProposalTest extends AuthenticatedWorkspaceTestCase
{
    private const CONVERSATION = '15a003ae-78aa-4a39-aeba-c42963299d38';

    private const HISTORY = '/api/chat/conversations/'.self::CONVERSATION;

    private const CARD = 'cards/interaction.channels.json';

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
        $definition = $this->definitions->json(self::CARD);
        $definition['title'] = 'Canais do teste';
        $this->definitions->put(self::CARD, json_encode($definition, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        $this->app->instance(NavigationCatalog::class, new NavigationCatalog($root));
    }

    /** Executa a fila em SQLite. A única chamada substituída é o transporte para a Hexa. */
    private function turn(array $message, array $reply): string
    {
        $this->postJson(self::HISTORY.'/messages', [
            'clientMessageId' => (string) Str::uuid(), 'text' => 'Revise o cartão.', ...$message,
        ])->assertAccepted();
        $hexa = $this->createMock(HexaService::class);
        $hexa->expects(self::once())->method('turn')->willReturn($reply);
        $this->app->instance(HexaService::class, $hexa);
        $this->artisan('queue:work database --once --sleep=0')->assertSuccessful();
        $this->assertDatabaseCount('failed_jobs', 0);

        return DB::table('turns')->latest('id')->value('response_id');
    }

    private function proposal(int $pauses = 0, string $id = 'interaction.channels'): string
    {
        $cards = $this->getJson('/api/knowledge/navigation')->assertOk()->json('cards');
        $card = collect($cards)->firstWhere('id', $id);
        $message = ['reference' => ['id' => $id, 'revision' => $card['reviewRevision']]];
        for ($i = 0; $i < $pauses; $i++) {
            $replyTo = $this->turn($message, [
                'status' => 'needs_creator', 'text' => 'Qual é o público?', 'continuation' => 'pausa privada',
            ]);
            $message = ['replyTo' => $replyTo, 'text' => 'Usuários internos.'];
        }
        $change = [
            'action' => 'revise', 'scope' => 'corporate', 'kind' => 'card', 'target' => $id,
            'proposal' => 'Incluir exemplos de canais.',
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

    public function test_compara_o_objetivo_do_cartao_a_recomendacao(): void
    {
        $this->getJson($this->proposal(id: 'vision.project-purpose'))->assertOk()
            ->assertJsonPath('card.intent', 'Compreender a essência do projeto, sua razão de existir, o problema que procura resolver e a quem se destina.')
            ->assertJsonPath('proposal.changes.0.proposal', 'Incluir exemplos de canais.');
    }

    private function fingerprints(): array
    {
        $files = [];
        foreach ($this->definitions->allFiles() as $name) {
            $files[$name] = hash_file('sha256', $this->definitions->path($name));
        }

        return $files;
    }

    public function test_compara_apos_duas_pausas_sem_alterar_cartoes_nem_rechamar_a_hexa(): void
    {
        $before = $this->fingerprints();
        $url = $this->proposal(pauses: 2);
        $view = $this->getJson($url)->assertOk()->assertJsonPath('current', true)
            ->assertJsonPath('card.title', 'Canais do teste')->assertJsonPath('decision', null)
            ->assertDontSee(['review_snapshot', 'resources', 'executor_config', 'pausa privada', 'mensagem interna'])->json();
        self::assertMatchesRegularExpression('/^[0-9a-f]{64}$/D', $view['comparisonId']);
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'];
        $refusal = $this->postJson($url, $input)->assertOk()->assertJsonPath('decision.state', 'declined')->json();
        $this->postJson($url, $input)->assertOk()->assertExactJson($refusal);
        $this->getJson(self::HISTORY)->assertJsonPath('messages.5.decision', $refusal['decision']);
        $this->assertDatabaseCount('chat_proposal_decisions', 1);
        $this->assertDatabaseCount('turns', 3);
        self::assertSame($before, $this->fingerprints());
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function test_mudar_ou_remover_cartao_preserva_o_recorte_da_consulta_e_permite_recusa(bool $remove): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        if ($remove) {
            $this->definitions->delete(self::CARD);
        } else {
            $definition = $this->definitions->json(self::CARD);
            $definition['intent'] = 'Esclarecer os canais de comunicação.';
            $this->definitions->put(self::CARD, json_encode($definition, JSON_THROW_ON_ERROR));
        }
        $this->getJson($url)->assertOk()->assertJsonPath('current', false)->assertJsonPath('card', $view['card']);
        $this->postJson($url, ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'])
            ->assertOk()->assertJsonPath('decision.state', 'declined');
    }

    public function test_comparacao_identifica_a_resposta_e_a_proposta_exatas(): void
    {
        $url = $this->proposal(id: 'interaction.channels');
        $view = $this->getJson($url)->assertOk()->json();
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'];
        $other = $this->proposal(id: 'interaction.channels');
        $this->postJson($other, $input)->assertConflict();
        $this->postJson($url, [...$input, 'comparisonId' => str_repeat('0', 64)])->assertConflict();
        $proposal = $view['proposal'];
        $proposal['changes'][0]['proposal'] = 'O que fazer em caso de erro?';
        DB::table('turns')->where('response_id', basename($url))->update(['presentation' => json_encode(['proposal' => $proposal])]);
        $this->postJson($url, $input)->assertConflict();
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    public function test_historico_nao_atribui_a_decisao_a_outro_texto_quando_a_resposta_e_alterada(): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        $input = ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'];
        $this->postJson($url, $input)->assertOk();
        $proposal = $view['proposal'];
        $proposal['changes'][0]['proposal'] = 'Quais dispositivos?';
        DB::table('turns')->update(['presentation' => json_encode(['proposal' => $proposal])]);
        $this->getJson($url)->assertConflict();
        $this->postJson($url, $input)->assertConflict();
        $this->getJson(self::HISTORY)->assertOk()->assertJsonPath('messages.1.decision.state', 'declined')
            ->assertJsonPath('messages.1.proposal', $view['proposal']);
    }

    public function test_entrada_fechada_sem_texto_de_substituicao_ou_decisao_por_query_string(): void
    {
        $url = $this->proposal();
        $id = $this->getJson($url)->assertOk()->json('comparisonId');
        $input = ['comparisonId' => $id, 'decision' => 'declined'];
        foreach ([
            [], ['decision' => 'declined'], ['comparisonId' => $id], [...$input, 'decision' => 'published'],
            [...$input, 'decision' => ['declined']], [...$input, 'comparisonId' => 'texto'], [...$input, 'user_id' => auth()->id()],
            [...$input, 'proposal' => 'Outro texto'], [...$input, 'decision' => 'approved'],
        ] as $invalid) {
            $this->postJson($url, $invalid)->assertUnprocessable();
        }
        $this->postJson($url.'?decision=declined', ['comparisonId' => $id])->assertUnprocessable();
        $this->postJson($url, $input, ['Origin' => 'https://alheio.example'])->assertForbidden();
        $this->post($url, $input)->assertStatus(415);
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }

    public function test_acesso_restrito_a_sessao_e_a_conversa_do_dono(): void
    {
        $url = $this->proposal();
        $input = ['comparisonId' => $this->getJson($url)->assertOk()->json('comparisonId'), 'decision' => 'declined'];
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
    #[TestWith(['conversations', 'transport', 'outro'])]
    #[TestWith(['turns', 'transport', 'outro'])]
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
    #[TestWith(['reference', 'interaction.internationalization'])]
    #[TestWith(['revision', 'outra'])]
    #[TestWith(['state', 'completed'])]
    #[TestWith(['response_id', 'd55c8bde-7ec8-45ce-812b-d3fa14b00971'])]
    public function test_rejeita_pausa_invalida_ou_recorte_corrompido(string $key, ?string $value): void
    {
        $url = $this->proposal(pauses: 1);
        $input = ['comparisonId' => $this->getJson($url)->assertOk()->json('comparisonId'), 'decision' => 'declined'];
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

    public function test_propostas_adulteradas_nao_autorizam_decisao(): void
    {
        $url = $this->proposal();
        $view = $this->getJson($url)->assertOk()->json();
        $change = $view['proposal']['changes'][0];
        $invalid = [
            [...$view['proposal'], 'revision' => str_repeat('0', 64)],
            [...$view['proposal'], 'changes' => ['chave' => $change]],
            [...$view['proposal'], 'changes' => []],
        ];
        foreach ([
            ['target' => 'interaction.internationalization'], ['kind' => 'group'], ['scope' => 'project'], ['action' => 'create'],
            ['evidence' => []], ['evidence' => ['fora']], ['evidence' => [null]], ['evidence' => 'interaction.channels'],
            ['proposal' => '   '], ['proposal' => "teste\0"], ['proposal' => 23],
            ['proposal' => ['intent' => 'Outro']], ['extra' => 'indevido'],
        ] as $fields) {
            $invalid[] = [...$view['proposal'], 'changes' => [[...$change, ...$fields]]];
        }
        foreach ($invalid as $proposal) {
            DB::table('turns')->update(['presentation' => json_encode(['proposal' => $proposal])]);
            $this->getJson($url)->assertConflict();
            $this->postJson($url, ['comparisonId' => $view['comparisonId'], 'decision' => 'declined'])->assertConflict();
        }
        $this->assertDatabaseCount('chat_proposal_decisions', 0);
    }
}
