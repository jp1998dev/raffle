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
        Schema::table('participants', function (Blueprint $table) {
            $table->string('source_employee_id', 20)->nullable()->unique();
            $table->string('reported_service')->nullable();
            $table->boolean('is_senior_core')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            $table->dropUnique(['source_employee_id']);
            $table->dropColumn(['source_employee_id', 'reported_service', 'is_senior_core']);
        });
    }
};
