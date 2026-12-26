<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('project');
            $table->string('title', 100);
            $table->timestamps(6);
        });

        // Um turno mantém o pedido e o resultado juntos. Só o histórico público é projetado para a API.
        Schema::create('turns', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('conversation_id')->constrained()->cascadeOnDelete();
            $table->uuid('client_message_id');
            $table->uuid('receipt_id')->unique();
            $table->uuid('response_id')->nullable()->unique();
            $table->uuid('reply_to')->nullable()->unique();
            $table->unique(['conversation_id', 'client_message_id']);
            $table->char('revision', 64);
            $table->string('reference')->nullable();
            $table->text('message');
            $table->string('specialist');
            $table->string('transport');
            $table->string('state', 24);
            $table->longText('response')->nullable();
            $table->longText('continuation')->nullable();
            $table->timestamps(6);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('turns');
        Schema::dropIfExists('conversations');
    }
};
