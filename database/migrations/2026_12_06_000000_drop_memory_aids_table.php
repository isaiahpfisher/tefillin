<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/**
 * Memory aids were removed. Databases that stored them drop the table; for
 * the rest there's nothing to do.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('memory_aids');
    }

    public function down(): void
    {
        // The feature is gone, so there's nothing to restore.
    }
};
