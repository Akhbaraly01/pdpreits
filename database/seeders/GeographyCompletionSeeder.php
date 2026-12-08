<?php

namespace Database\Seeders;

use App\Support\NeisGeographyImporter;
use Illuminate\Database\Seeder;
use RuntimeException;

class GeographyCompletionSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('../data/neis-capture/normalized');

        if (! is_dir($path)) {
            throw new RuntimeException(
                "NEIS geography dataset directory not found: {$path}. "
                'Run the capture scripts first or ensure data/neis-capture/normalized is present.'
            );
        }

        $importer = new NeisGeographyImporter($path);
        $importer->import(fresh: false, dryRun: false);
    }
}
