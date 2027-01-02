<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('database_profiles', function (Blueprint $table) {
            $table->text('favorites')->nullable();
        });
        Schema::create('database_diagrams', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('profile_id')->constrained('database_profiles')->cascadeOnDelete();
            $table->string('schema_name', 64);
            $table->string('name', 80);
            $table->longText('observation');
            $table->longText('layout');
            $table->timestamp('created_at');
            $table->index(['profile_id', 'schema_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_diagrams');
        Schema::table('database_profiles', fn (Blueprint $table) => $table->dropColumn('favorites'));
    }
};
