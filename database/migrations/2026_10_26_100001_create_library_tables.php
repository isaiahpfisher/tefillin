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
        // Custom texts: document → section → unit (§4.5).
        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->timestamps();
        });

        Schema::create('sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('document_id')->constrained()->cascadeOnDelete();
            $table->string('title')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        // The atomic graded item: a scripture verse or one custom-text unit.
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Scripture units.
            $table->foreignId('translation_id')->nullable()->constrained();
            $table->unsignedTinyInteger('book')->nullable();
            $table->unsignedSmallInteger('chapter')->nullable();
            $table->unsignedSmallInteger('verse')->nullable();

            // Custom-text units.
            $table->foreignId('section_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->text('prompt')->nullable();
            $table->text('recitation_text')->nullable();

            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'translation_id', 'book', 'chapter', 'verse']);
            $table->index(['section_id', 'position']);
        });

        // An ordered group of units within one chapter or section, reviewed
        // as a whole on its own schedule.
        Schema::create('passages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();

            // Scripture passages.
            $table->foreignId('translation_id')->nullable()->constrained();
            $table->unsignedTinyInteger('book')->nullable();
            $table->unsignedSmallInteger('chapter')->nullable();
            $table->unsignedSmallInteger('start_verse')->nullable();
            $table->unsignedSmallInteger('end_verse')->nullable();

            // Custom-text passages.
            $table->foreignId('section_id')->nullable()->constrained()->cascadeOnDelete();

            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'translation_id', 'book', 'chapter', 'start_verse', 'end_verse']);
        });

        Schema::create('passage_unit', function (Blueprint $table) {
            $table->foreignId('passage_id')->constrained()->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');

            $table->primary(['passage_id', 'unit_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('passage_unit');
        Schema::dropIfExists('passages');
        Schema::dropIfExists('units');
        Schema::dropIfExists('sections');
        Schema::dropIfExists('documents');
    }
};
