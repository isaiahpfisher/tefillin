<?php

namespace Database\Seeders;

use App\Bible\BibleImporter;
use App\Models\Translation;
use Illuminate\Database\Seeder;

class TranslationSeeder extends Seeder
{
    /**
     * Register ESV (fetched on demand) and import the public-domain texts.
     */
    public function run(BibleImporter $importer): void
    {
        Translation::esv();

        $importer->import('KJV', 'King James Version', database_path('data/kjv.json.gz'));
    }
}
