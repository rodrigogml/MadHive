<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('projects', function (Blueprint $table) {
            $table->string('id', 36)->primary();
            $table->string('name', 160);
            $table->text('path');
            $table->char('path_key', 64)->unique();
            $table->string('logo')->nullable();
            $table->mediumText('logo_data')->nullable();
            $table->timestamps();
        });

        // Preserva o único projeto do catálogo anterior, inclusive os links já salvos.
        $path = realpath(dirname(base_path())) ?: dirname(base_path());
        DB::table('projects')->insert([
            'id' => 'madhive',
            'name' => 'MadHive',
            'path' => $path,
            'path_key' => hash('sha256', PHP_OS_FAMILY === 'Windows' ? mb_strtolower($path) : $path),
            'logo' => '/pwa/icon-192.png',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('projects');
    }
};
