<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turns', function (Blueprint $table) {
            $table->text('reference_title')->nullable();
            $table->longText('review_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        if (DB::table('turns')->whereNotNull('review_snapshot')->exists()) {
            throw new RuntimeException('Preserve os recortes das revisões de cartões já enviadas.');
        }
        Schema::table('turns', function (Blueprint $table) {
            $table->dropColumn(['reference_title', 'review_snapshot']);
        });
    }
};
