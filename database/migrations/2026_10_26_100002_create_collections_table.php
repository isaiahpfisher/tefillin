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
        // Global defaults for items outside any collection (§4.6, §10).
        Schema::table('users', function (Blueprint $table) {
            $table->string('strictness')->default('standard')->after('timezone');
            $table->unsignedTinyInteger('threshold')->default(95)->after('strictness');
        });

        Schema::create('collections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('strictness')->default('standard');
            $table->unsignedTinyInteger('threshold')->default(95);
            $table->timestamps();
        });

        // Units, passages, and documents, mixed in one ordered list.
        Schema::create('collection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('collection_id')->constrained()->cascadeOnDelete();
            $table->morphs('item');
            $table->unsignedInteger('position')->default(0);

            $table->unique(['collection_id', 'item_type', 'item_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('collection_items');
        Schema::dropIfExists('collections');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['strictness', 'threshold']);
        });
    }
};
