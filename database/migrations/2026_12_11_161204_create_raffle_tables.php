<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::create('participants', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->nullable();
            $table->string('employee_type'); // e.g., Full-Time, Contractual, Regular, Executive
            $table->string('department')->nullable();
            $table->boolean('is_registered')->default(false);
            $table->timestamp('registered_at')->nullable();
            $table->boolean('has_won')->default(false);
            $table->timestamps();
        });

        Schema::create('raffle_draws', function (Blueprint $table) {
            $table->id();
            $table->string('title')->nullable();
            $table->string('employee_type_category')->default('All');
            $table->integer('winners_requested')->default(1);
            $table->string('status')->default('completed');
            $table->timestamps();
        });

        Schema::create('raffle_winners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raffle_draw_id')->constrained()->onDelete('cascade');
            $table->foreignId('participant_id')->constrained()->onDelete('cascade');
            $table->integer('draw_order')->default(1);
            $table->timestamps();
        });
    }

    public function down(): void {
        Schema::dropIfExists('raffle_winners');
        Schema::dropIfExists('raffle_draws');
        Schema::dropIfExists('participants');
    }
};