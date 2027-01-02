<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Knowledge\Service\HexaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use RuntimeException;

final class SpecialistPackageMigrationTest extends WorkspaceTestCase
{
    private const MIGRATION = 'database/migrations/2026_12_27_000006_name_specialists_by_role.php';

    private const FLORA_MIGRATION = 'database/migrations/2026_12_27_000007_name_discovery_flora.php';

    private const DISCOVERY = 'mh-sdd-discovery-briefing';

    private const FLORA = 'mh-flora-sdd-discovery-briefing';

    private function turn(string $specialist, ?string $author, string $state, ?string $reply = null): string
    {
        $conversation = DB::table('conversations')->value('id');
        if (! $conversation) {
            $conversation = (string) Str::uuid();
            DB::table('conversations')->insert(['id' => $conversation, 'title' => 'Histórico', 'transport' => 'codex']);
        }
        $id = (string) Str::uuid();
        DB::table('turns')->insert([
            'conversation_id' => $conversation, 'client_message_id' => (string) Str::uuid(),
            'receipt_id' => (string) Str::uuid(), 'response_id' => $id, 'reply_to' => $reply,
            'specialist' => $specialist, 'response_author' => $author, 'state' => $state,
            'transport' => 'codex', 'message' => 'O pacote era mh-hexa.',
            'continuation' => $state === 'needs_creator' ? 'registro-cifrado' : null,
        ]);

        return $id;
    }

    public function test_renomeia_so_as_referencias_e_permite_reversao(): void
    {
        $question = $this->turn('mh-hexa', 'mh-hexa', 'needs_creator');
        $response = $this->turn('mh-hexa', 'mh-hexa', 'completed', $question);
        $error = $this->turn('mh-hexa', 'system', 'failed');
        $other = $this->turn('tlf-sdd-1-discovery-briefing', null, 'needs_creator');
        DB::table('codex_preferences')->insert([['specialist' => 'mh-melvin'], ['specialist' => '*']]);
        $migration = require base_path(self::MIGRATION);
        $before = DB::table('turns')->orderBy('id')->get();
        $migration->up();
        $this->assertDatabaseHas('turns', ['response_id' => $question, 'response_author' => HexaService::SPECIALIST,
            'continuation' => 'registro-cifrado', 'message' => 'O pacote era mh-hexa.']);
        $this->assertDatabaseHas('turns', ['response_id' => $response, 'specialist' => HexaService::SPECIALIST, 'reply_to' => $question]);
        $this->assertDatabaseHas('turns', ['response_id' => $error, 'specialist' => HexaService::SPECIALIST, 'response_author' => 'system']);
        $this->assertDatabaseHas('turns', ['response_id' => $other, 'specialist' => 'tlf-sdd-1-discovery-briefing']);
        $this->assertDatabaseHas('codex_preferences', ['specialist' => 'mh-melvin-client-simulator']);
        $this->assertDatabaseHas('codex_preferences', ['specialist' => '*']);
        $migration->down();
        self::assertEquals($before, DB::table('turns')->orderBy('id')->get());
        $this->assertDatabaseHas('codex_preferences', ['specialist' => 'mh-melvin']);
    }

    public function test_preserva_pergunta_que_ainda_depende_do_pacote_original(): void
    {
        $id = $this->turn('mh-hexa', 'mh-hexa', 'needs_creator');
        $migration = require base_path(self::MIGRATION);
        try {
            $migration->up();
            self::fail('Uma continuação do pacote antigo seria perdida.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('pacote original', $error->getMessage());
        }
        $this->assertDatabaseHas('turns', ['response_id' => $id, 'specialist' => 'mh-hexa', 'continuation' => 'registro-cifrado']);
    }

    public function test_flora_preserva_historico_do_briefing_e_preferencias_na_ida_e_na_volta(): void
    {
        $question = $this->turn(self::DISCOVERY, self::DISCOVERY, 'needs_creator');
        $response = $this->turn(self::DISCOVERY, null, 'completed', $question);
        $error = $this->turn(self::DISCOVERY, 'system', 'failed');
        $external = $this->turn('tlf-sdd-1-discovery-briefing', null, 'needs_creator');
        DB::table('codex_preferences')->insert([['specialist' => self::DISCOVERY], ['specialist' => '*']]);
        $before = DB::table('turns')->orderBy('id')->get();
        $migration = require base_path(self::FLORA_MIGRATION);
        $migration->up();

        $this->assertDatabaseHas('turns', ['response_id' => $question, 'specialist' => self::FLORA,
            'response_author' => self::FLORA, 'continuation' => 'registro-cifrado']);
        $this->assertDatabaseHas('turns', ['response_id' => $response, 'specialist' => self::FLORA,
            'reply_to' => $question, 'response_author' => null]);
        $this->assertDatabaseHas('turns', ['response_id' => $error, 'specialist' => self::FLORA, 'response_author' => 'system']);
        $this->assertDatabaseHas('turns', ['response_id' => $external, 'specialist' => 'tlf-sdd-1-discovery-briefing']);
        $this->assertDatabaseHas('codex_preferences', ['specialist' => self::FLORA]);
        $this->assertDatabaseHas('codex_preferences', ['specialist' => '*']);
        $migration->down();
        self::assertEquals($before, DB::table('turns')->orderBy('id')->get());
        $this->assertDatabaseHas('codex_preferences', ['specialist' => self::DISCOVERY]);
    }

    #[TestWith(['queued', 'up', self::DISCOVERY])]
    #[TestWith(['running', 'up', self::DISCOVERY])]
    #[TestWith(['continue', 'up', self::DISCOVERY])]
    #[TestWith(['needs_creator', 'up', self::DISCOVERY])]
    #[TestWith(['needs_creator', 'down', self::FLORA])]
    public function test_flora_preserva_pacote_com_chamada_ou_pergunta_em_aberto(string $state, string $method, string $package): void
    {
        $this->turn($package, null, 'completed');
        $this->turn($package, $package, $state);
        $before = DB::table('turns')->orderBy('id')->get();
        $migration = require base_path(self::FLORA_MIGRATION);
        try {
            $migration->{$method}();
            self::fail('A chamada ou continuação perderia o pacote original.');
        } catch (RuntimeException $error) {
            self::assertStringContainsString('pacote original', $error->getMessage());
        }
        self::assertEquals($before, DB::table('turns')->orderBy('id')->get());
    }
}
