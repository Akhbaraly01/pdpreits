<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            DataSourceSeeder::class,
            PartySeeder::class,
            GeographySeeder::class,
            GeographyCompletionSeeder::class,
            ElectionSeeder::class,
            Apm2027Seeder::class,
            DemoResultSeeder::class,
            BauchiGovernorshipScenarioSeeder::class,
            ContentSeeder::class,
            PermissionSeeder::class,
            UserSeeder::class,
            ApmCollationSeeder::class,
            PollSeeder::class,
        ]);
    }
}
