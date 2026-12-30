<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const ORIGINAL = 'mh-sdd-discovery-briefing';

    private const FLORA = 'mh-flora-sdd-discovery-briefing';

    public function up(): void
    {
        $this->renamePackage(self::ORIGINAL, self::FLORA);
    }

    public function down(): void
    {
        $this->renamePackage(self::FLORA, self::ORIGINAL);
    }

    private function renamePackage(string $from, string $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            // A continuação do BigHeads depende do ID e do diretório que abriram a entrevista.
            $active = DB::table('turns as t')->where('t.specialist', $from)
                ->where(function ($query): void {
                    $query->whereIn('t.state', ['queued', 'running', 'continue'])
                        ->orWhere(function ($pause): void {
                            $pause->where('t.state', 'needs_creator')
                                ->whereNotExists(fn ($reply) => $reply->selectRaw('1')->from('turns as r')
                                    ->whereColumn('r.reply_to', 't.response_id'));
                        });
                })->exists();
            if ($active) {
                throw new RuntimeException('Conclua as chamadas e perguntas pendentes do Discovery com o pacote original antes de trocar o ID.');
            }

            DB::table('turns')->where('specialist', $from)->update(['specialist' => $to]);
            DB::table('turns')->where('response_author', $from)->update(['response_author' => $to]);
            DB::table('codex_preferences')->where('specialist', $from)->update(['specialist' => $to]);
        });
    }
};
