<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Claude's memory aid for a verse or card, kept so learning it again doesn't
 * ask again. The hash is of the text it was written for, so an edited card
 * gets a new one. Aids for ESV API text are never stored (§4.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('memory_aids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained()->cascadeOnDelete();
            $table->char('text_hash', 64);
            $table->json('aid');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('memory_aids');
    }
};
