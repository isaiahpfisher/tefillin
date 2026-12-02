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
        Schema::table('documents', function (Blueprint $table) {
            $table->string('built_in_text')->nullable()->after('user_id');

            $table->unique(['user_id', 'built_in_text']);
        });

        // Like a verse, an item of a built-in text is stored as where it's
        // from, never as a copy of its words (§4.5).
        Schema::table('units', function (Blueprint $table) {
            $table->string('built_in_text')->nullable()->after('section_id');
            $table->unsignedSmallInteger('item_number')->nullable()->after('built_in_text');

            $table->unique(['user_id', 'built_in_text', 'item_number']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'built_in_text', 'item_number']);
            $table->dropColumn(['built_in_text', 'item_number']);
        });

        Schema::table('documents', function (Blueprint $table) {
            $table->dropUnique(['user_id', 'built_in_text']);
            $table->dropColumn('built_in_text');
        });
    }
};
