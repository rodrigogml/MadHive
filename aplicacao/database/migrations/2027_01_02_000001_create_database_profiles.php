<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('database_profiles', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('revision')->default(1);
            $table->string('name', 120);
            $table->string('environment', 32);
            $table->string('engine', 32);
            $table->string('host', 255);
            $table->unsignedSmallInteger('port');
            $table->string('user', 128);
            $table->string('database', 64)->nullable();
            $table->boolean('tls');
            $table->timestamps();
        });
        Schema::create('database_profile_credentials', function (Blueprint $table) {
            $table->foreignUuid('profile_id')->primary()->constrained('database_profiles')->cascadeOnDelete();
            $table->text('secret');
        });
        Schema::create('database_profile_project', function (Blueprint $table) {
            $table->foreignUuid('profile_id')->constrained('database_profiles')->cascadeOnDelete();
            $table->string('project_id', 36);
            $table->foreign('project_id')->references('id')->on('projects')->cascadeOnDelete();
            $table->primary(['profile_id', 'project_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('database_profile_project');
        Schema::dropIfExists('database_profile_credentials');
        Schema::dropIfExists('database_profiles');
    }
};
