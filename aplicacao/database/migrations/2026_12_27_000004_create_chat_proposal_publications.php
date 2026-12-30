<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_proposal_publications', function (Blueprint $table) {
            $table->foreignId('turn_id')->primary()->constrained('chat_proposal_decisions', 'turn_id')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('comparison_id', 64);
            $table->string('card_id')->index();
            $table->string('module');
            $table->string('module_version');
            $table->char('revision', 64);
            $table->dateTime('started_at', 6);
            $table->dateTime('published_at', 6)->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('chat_proposal_publications')->exists()) {
            throw new RuntimeException('Preserve o histórico de publicação dos cartões corporativos.');
        }
        Schema::dropIfExists('chat_proposal_publications');
    }
};
