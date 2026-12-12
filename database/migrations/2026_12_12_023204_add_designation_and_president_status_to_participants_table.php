<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            if (! Schema::hasColumn('participants', 'designation')) {
                $table->string('designation')->nullable()->after('name');
            }
            if (! Schema::hasColumn('participants', 'president_status')) {
                $table->string('president_status')->default('No')->after('employee_type');
            }
        });
    }

    public function down(): void
    {
        Schema::table('participants', function (Blueprint $table) {
            if (Schema::hasColumn('participants', 'designation')) {
                $table->dropColumn('designation');
            }
            if (Schema::hasColumn('participants', 'president_status')) {
                $table->dropColumn('president_status');
            }
        });
    }
};