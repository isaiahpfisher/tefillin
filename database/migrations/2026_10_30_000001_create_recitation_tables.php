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
        // Server-side session state, so the browser never holds the target.
        Schema::create('recitation_sessions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('passage_id')->nullable()->constrained()->cascadeOnDelete();
            $table->json('unit_ids');
            $table->string('strictness');
            $table->unsignedTinyInteger('threshold');
            $table->json('hinted');
            $table->unsignedInteger('position')->default(0);
            $table->json('attempt_ids')->nullable();
            $table->json('outcome')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('transcription_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('practiced_on');
            $table->double('seconds')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'practiced_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transcription_usages');
        Schema::dropIfExists('recitation_sessions');
    }
};
