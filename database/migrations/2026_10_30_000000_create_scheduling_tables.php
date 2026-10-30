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
        // One schedule per unit or passage. Dates are practice days (§9.3).
        Schema::create('review_states', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->morphs('reviewable');
            $table->double('stability');
            $table->double('difficulty');
            $table->unsignedInteger('interval_days');
            $table->date('last_reviewed_on');
            $table->date('due_on');
            $table->unsignedInteger('reviews')->default(0);
            $table->timestamps();

            $table->unique(['reviewable_type', 'reviewable_id']);
            $table->index(['user_id', 'due_on']);
        });

        // Every graded recitation (§8.1). A passage run is a parent attempt
        // with a child attempt per unit.
        Schema::create('attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('parent_attempt_id')->nullable()->constrained('attempts')->nullOnDelete();
            $table->morphs('attemptable');
            $table->foreignId('translation_id')->nullable()->constrained();
            $table->string('strictness');
            $table->unsignedTinyInteger('threshold');
            $table->double('accuracy');
            $table->string('grade');
            $table->unsignedInteger('errors');
            $table->unsignedInteger('target_words');
            $table->text('transcript')->nullable();
            $table->longText('target_text')->nullable();
            $table->json('word_diffs');
            $table->date('practiced_on');
            $table->timestamps();

            $table->index(['user_id', 'practiced_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('attempts');
        Schema::dropIfExists('review_states');
    }
};
