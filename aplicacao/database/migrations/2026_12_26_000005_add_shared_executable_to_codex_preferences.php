<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('codex_preferences', function (Blueprint $table) {
            $table->text('shared_executable')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('codex_preferences', function (Blueprint $table) {
            $table->dropColumn('shared_executable');
        });
    }
};
