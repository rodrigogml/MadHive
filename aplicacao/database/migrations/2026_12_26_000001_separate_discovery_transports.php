<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            $table->string('transport', 16)->default('simulated');
            $table->index(['project', 'transport', 'updated_at']);
        });
        // Uma conversa antiga com qualquer turno real permanece inteira na área privada.
        DB::table('conversations')->whereIn('id',
            DB::table('turns')->select('conversation_id')->where('transport', 'codex')
        )->update(['transport' => 'codex']);

        Schema::table('turns', function (Blueprint $table) {
            $table->json('executor_config')->nullable();
        });
        Schema::create('codex_preferences', function (Blueprint $table) {
            $table->string('specialist')->primary();
            $table->string('managed_version')->nullable();
            $table->string('model')->nullable();
            $table->string('effort')->nullable();
            $table->unsignedSmallInteger('timeout')->default(120);
        });
    }

    public function down(): void
    {
        if (DB::table('conversations')->where('transport', 'codex')->exists()) {
            throw new RuntimeException('O histórico privado exige a separação por transporte.');
        }
        Schema::dropIfExists('codex_preferences');
        Schema::table('turns', fn (Blueprint $table) => $table->dropColumn('executor_config'));
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['project', 'transport', 'updated_at']);
            $table->dropColumn('transport');
        });
    }
};
