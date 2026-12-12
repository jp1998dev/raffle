<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('raffle_approver')->default(false);
            $table->boolean('raffle_operator')->default(false);
        });
        DB::table('users')->where('is_admin', true)->update(['raffle_approver' => true]);

        Schema::create('official_raffle_state', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('locked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('locked_at')->nullable();
            $table->json('snapshot')->nullable();
            $table->json('quotas')->nullable();
        });
        DB::table('official_raffle_state')->insert(['id' => 1]);

        Schema::create('official_audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('actor_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('action', 40);
            $table->json('details');
            $table->timestamp('created_at');
        });

        Schema::create('prize_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('tier', 20);
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 12, 2);
            $table->boolean('confirmed')->default(false);
            $table->timestamps();
        });

        Schema::create('official_draw_batches', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('prize_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('operator_id')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('requested');
            $table->timestamp('created_at');
        });
        Schema::create('official_raffle_winners', function (Blueprint $table) {
            $table->id();
            $table->foreignId('participant_id')->constrained()->restrictOnDelete();
            $table->foreignId('prize_item_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('batch_id')->constrained('official_draw_batches')->restrictOnDelete();
            $table->string('round', 10);
            $table->string('group_name', 20);
            $table->json('eligible_ids');
            $table->json('quotas_before')->nullable();
            $table->timestamp('created_at');
            $table->unique(['participant_id', 'round']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('official_raffle_winners');
        Schema::dropIfExists('official_draw_batches');
        Schema::dropIfExists('prize_items');
        Schema::dropIfExists('official_audit_events');
        Schema::dropIfExists('official_raffle_state');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['raffle_approver', 'raffle_operator']);
        });
    }
};
