<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('special_draws', function (Blueprint $table) {
            $table->id();
            $table->string('title', 100);
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->json('ranked_names');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('special_draws');
    }
};
