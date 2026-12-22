<?php

namespace Database\Seeders;

use App\Support\ApmGeographyImporter;
use Illuminate\Database\Seeder;
use RuntimeException;

class GeographyCompletionSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('../data/apm-capture/normalized');

        if (! is_dir($path)) {
            throw new RuntimeException(
                "APM REITS geography dataset directory not found: {$path}. "
                'Run the capture scripts first or ensure data/apm-capture/normalized is present.'
            );
        }

        $importer = new ApmGeographyImporter($path);
        $importer->import(fresh: false, dryRun: false);
    }
}
