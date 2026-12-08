<?php

namespace App\Console\Commands;

use App\Support\NeisGeographyImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class ImportNeisGeography extends Command
{
    protected $signature = 'neis:import-geography
        {--path= : Directory containing state-map.json, lgas.json, wards.json and polling-units.ndjson}
        {--fresh : Replace existing geography and dependent result rows}
        {--dry-run : Validate and report without writing}';

    protected $description = 'Import the captured NEIS ward and polling-unit geography (774 LGAs, 8,809 wards, 176,846 polling units).';

    public function handle(): int
    {
        $path = $this->option('path') ?: base_path('../data/neis-capture/normalized');
        $path = realpath($path) ?: $path;

        $this->info("Dataset: {$path}");

        try {
            $importer = new NeisGeographyImporter($path);
            $result = $importer->import(
                fresh: (bool) $this->option('fresh'),
                dryRun: (bool) $this->option('dry-run'),
                progress: fn (string $message) => $this->line('  '.$message),
            );
        } catch (Throwable $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(['Dataset', 'Count'], [
            ['States', $result['states']],
            ['LGAs', $result['lgas']],
            ['Wards', $result['wards']],
            ['Polling units', $result['polling_units']],
            ['Polling unit boxes', $result['boxes']],
        ]);

        if ($this->option('dry-run')) {
            $this->warn('Dry run: no rows were written.');

            return self::SUCCESS;
        }

        $this->verify();

        return self::SUCCESS;
    }

    private function verify(): void
    {
        $orphanWards = DB::table('wards')
            ->leftJoin('lgas', 'lgas.id', '=', 'wards.lga_id')
            ->whereNull('lgas.id')
            ->count();

        $orphanPus = DB::table('polling_units')
            ->leftJoin('wards', 'wards.id', '=', 'polling_units.ward_id')
            ->whereNull('wards.id')
            ->count();

        $wardsWithoutPus = DB::table('wards as w')
            ->leftJoin('polling_units as pu', 'pu.ward_id', '=', 'w.id')
            ->selectRaw('COUNT(DISTINCT w.id) as total')
            ->groupBy('w.id')
            ->havingRaw('COUNT(pu.id) = 0')
            ->count();

        $counts = [
            'states' => DB::table('states')->count(),
            'lgas' => DB::table('lgas')->count(),
            'wards' => DB::table('wards')->count(),
            'polling_units' => DB::table('polling_units')->count(),
            'boxes' => DB::table('polling_unit_boxes')->count(),
        ];

        $pusWithoutBox = DB::table('polling_units as pu')
            ->leftJoin('polling_unit_boxes as b', 'b.polling_unit_id', '=', 'pu.id')
            ->whereNull('b.id')
            ->count();

        $this->newLine();
        $this->table(['Check', 'Value'], [
            ['States', $counts['states']],
            ['LGAs', $counts['lgas']],
            ['Wards', $counts['wards']],
            ['Polling units', $counts['polling_units']],
            ['Polling unit boxes', $counts['boxes']],
            ['Orphan wards (no LGA)', $orphanWards],
            ['Orphan polling units (no ward)', $orphanPus],
            ['Wards without polling units', $wardsWithoutPus],
            ['Polling units without a box', $pusWithoutBox],
        ]);

        if ($orphanWards > 0 || $orphanPus > 0 || $pusWithoutBox > 0) {
            $this->error('Referential integrity check failed.');
        }
    }
}
