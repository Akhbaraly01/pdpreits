<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class Neis2027Seeder extends Seeder
{
    public function run(): void
    {
        $this->runCommand('inec:import-2027-candidates');
        $this->runCommand('elections:import-neis-2027');
    }

    private function runCommand(string $command): void
    {
        $exitCode = Artisan::call($command);
        $output = trim(Artisan::output());

        if ($output !== '' && $this->command !== null) {
            $this->command->line($output);
        }

        if ($exitCode !== 0) {
            throw new RuntimeException("Artisan command [{$command}] failed with exit code {$exitCode}.");
        }
    }
}
