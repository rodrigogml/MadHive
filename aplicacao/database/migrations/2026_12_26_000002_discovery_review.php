<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->json('presentation')->nullable();
        });

        // As conversas em pausa conservam o especialista e as opções do primeiro turno.
        DB::table('codex_preferences')->where('specialist', 'tlf-sdd-1-discovery-briefing')
            ->update(['specialist' => 'mh-sdd-discovery-briefing']);
    }

    public function down(): void
    {
        if (DB::table('turns')->where('specialist', 'mh-sdd-discovery-briefing')->exists()) {
            throw new RuntimeException('Preserve o histórico de propostas e pausas do Discovery.');
        }
        DB::table('codex_preferences')->where('specialist', 'mh-sdd-discovery-briefing')
            ->update(['specialist' => 'tlf-sdd-1-discovery-briefing']);
        Schema::table('turns', fn (Blueprint $table) => $table->dropColumn('presentation'));
    }
};
