<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Word for word or meaning (§5.10). The default grades as before. A session
 * keeps the mode it started with, like its threshold.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['users', 'recitation_sessions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->string('grading_mode')->default('verbatim')->after('threshold');
            });
        }
    }

    public function down(): void
    {
        foreach (['users', 'recitation_sessions'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('grading_mode');
            });
        }
    }
};
