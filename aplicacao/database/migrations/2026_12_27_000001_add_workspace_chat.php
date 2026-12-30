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
            // O piloto não tem proprietário. No Chat, projeto nulo identifica o contexto corporativo.
            $table->foreignId('user_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('project')->nullable()->change();
            $table->index(['user_id', 'project', 'updated_at']);
        });
        Schema::table('turns', function (Blueprint $table) {
            $table->char('revision', 64)->nullable()->change();
            $table->string('response_author')->nullable();
            $table->unsignedTinyInteger('continuation_step')->default(0);
        });
    }

    public function down(): void
    {
        if (DB::table('conversations')->whereNotNull('user_id')->exists()) {
            throw new RuntimeException('Preserve a autoria e o contexto das conversas do Chat.');
        }
        Schema::table('turns', function (Blueprint $table) {
            $table->char('revision', 64)->nullable(false)->change();
            $table->dropColumn(['response_author', 'continuation_step']);
        });
        Schema::table('conversations', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'project', 'updated_at']);
            $table->dropConstrainedForeignId('user_id');
            $table->string('project')->nullable(false)->change();
        });
    }
};
