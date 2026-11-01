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
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('default_translation_id')->nullable()->after('threshold')->constrained('translations')->nullOnDelete();
            $table->boolean('live_feedback')->default(true)->after('default_translation_id');
            $table->unsignedTinyInteger('auto_end_seconds')->default(2)->after('live_feedback');
            $table->unsignedTinyInteger('stall_seconds')->default(15)->after('auto_end_seconds');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('default_translation_id');
            $table->dropColumn(['live_feedback', 'auto_end_seconds', 'stall_seconds']);
        });
    }
};
