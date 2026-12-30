<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_proposal_decisions', function (Blueprint $table) {
            $table->foreignId('turn_id')->primary()->constrained('turns')->restrictOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->char('comparison_id', 64);
            $table->char('revision', 64);
            $table->string('state', 16);
            $table->dateTime('decided_at', 6);
            $table->json('proposal');
        });
    }

    public function down(): void
    {
        if (DB::table('chat_proposal_decisions')->exists()) {
            throw new RuntimeException('Preserve as decisões já registradas sobre propostas da Hexa.');
        }
        Schema::dropIfExists('chat_proposal_decisions');
    }
};
