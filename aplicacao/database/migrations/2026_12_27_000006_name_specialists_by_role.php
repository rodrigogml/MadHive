<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const PACKAGES = [
        'mh-hexa' => 'mh-hexa-knowledge-curator',
        'mh-melvin' => 'mh-melvin-client-simulator',
    ];

    public function up(): void
    {
        $this->renamePackages(self::PACKAGES);
    }

    public function down(): void
    {
        $this->renamePackages(array_flip(self::PACKAGES));
    }

    private function renamePackages(array $packages): void
    {
        DB::transaction(function () use ($packages): void {
            // O BigHeads vincula uma pausa ao ID e diretório do pacote que a criou.
            $active = DB::table('turns as t')->whereIn('t.specialist', array_keys($packages))
                ->where(function ($query): void {
                    $query->whereIn('t.state', ['queued', 'running', 'continue'])
                        ->orWhere(function ($pause): void {
                            $pause->where('t.state', 'needs_creator')
                                ->whereNotExists(fn ($reply) => $reply->selectRaw('1')->from('turns as r')
                                    ->whereColumn('r.reply_to', 't.response_id'));
                        });
                })->exists();
            if ($active) {
                throw new RuntimeException('Conclua as chamadas e perguntas pendentes dos especialistas afetados com o pacote original antes de trocar o ID.');
            }

            foreach ($packages as $old => $new) {
                DB::table('turns')->where('specialist', $old)->update(['specialist' => $new]);
                DB::table('turns')->where('response_author', $old)->update(['response_author' => $new]);
                DB::table('codex_preferences')->where('specialist', $old)->update(['specialist' => $new]);
            }
        });
    }
};
