<?php

namespace App\Console\Commands;

use App\Bible\BibleImporter;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use RuntimeException;

#[Signature('bible:import {code : Translation code, e.g. KJV} {file : Path to a .json or .json.gz file} {--name= : Full translation name}')]
#[Description('Import a public-domain translation into the verses table')]
class ImportBible extends Command
{
    public function handle(BibleImporter $importer): int
    {
        $code = (string) $this->argument('code');
        $name = $this->option('name');

        try {
            $count = $importer->import($code, is_string($name) ? $name : $code, (string) $this->argument('file'));
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Imported {$count} verses into ".strtoupper($code).'.');

        return self::SUCCESS;
    }
}
