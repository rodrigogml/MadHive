<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codex_preferences', function (Blueprint $table) {
            $table->string('service_tier', 80)->nullable();
            $table->boolean('show_comments')->default(false);
            $table->string('reasoning_summary', 16)->default('none');
            $table->boolean('show_execution')->default(false);
        });
        DB::table('codex_preferences')->where('specialist', 'mh-sdd-discovery-briefing')
            ->update(['specialist' => '*']);
    }

    public function down(): void
    {
        DB::table('codex_preferences')->where('specialist', '*')
            ->update(['specialist' => 'mh-sdd-discovery-briefing']);
        Schema::table('codex_preferences', function (Blueprint $table) {
            $table->dropColumn(['service_tier', 'show_comments', 'reasoning_summary', 'show_execution']);
        });
    }
};
