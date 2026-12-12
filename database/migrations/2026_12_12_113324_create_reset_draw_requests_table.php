<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reset_draw_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
        });
        Schema::table('official_raffle_state', function (Blueprint $table) {
            $table->unsignedInteger('generation')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('official_raffle_state', function (Blueprint $table) {
            $table->dropColumn('generation');
        });
        Schema::dropIfExists('reset_draw_requests');
    }
};
