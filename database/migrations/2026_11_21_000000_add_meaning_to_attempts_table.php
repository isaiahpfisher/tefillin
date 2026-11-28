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
        // Meaning mode's verdict, clause by clause (§5.3). Null in other modes.
        Schema::table('attempts', function (Blueprint $table) {
            $table->json('meaning')->nullable()->after('word_diffs');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('attempts', function (Blueprint $table) {
            $table->dropColumn('meaning');
        });
    }
};
