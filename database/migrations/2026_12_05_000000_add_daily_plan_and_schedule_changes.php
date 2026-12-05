<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Today's plan and the schedule a recitation set (§3.2, §7.1, §10).
 *
 * - Users choose how many new verses or cards Today suggests learning each
 *   day, and how often reviews come back.
 * - Each attempt keeps whether it moved the schedule (only the first
 *   recitation of a day does) and the interval before and after, so results
 *   can say "Back in 19 days, was 8".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('new_per_day')->default(1)->after('stall_seconds');
            $table->string('review_pace')->default('standard')->after('new_per_day');
        });

        Schema::table('attempts', function (Blueprint $table) {
            $table->boolean('counted')->default(true)->after('practiced_on');
            $table->unsignedSmallInteger('interval_before')->nullable()->after('counted');
            $table->unsignedSmallInteger('interval_after')->nullable()->after('interval_before');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['new_per_day', 'review_pace']);
        });

        Schema::table('attempts', function (Blueprint $table) {
            $table->dropColumn(['counted', 'interval_before', 'interval_after']);
        });
    }
};
