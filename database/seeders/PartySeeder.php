<?php

namespace Database\Seeders;

use App\Models\Party;
use Illuminate\Database\Seeder;

class PartySeeder extends Seeder
{
    public function run(): void
    {
        $parties = [
            ['name' => 'All Progressives Congress', 'acronym' => 'APC', 'color' => '#1f6f5c', 'founded_year' => 2013],
            ['name' => 'Peoples Democratic Party', 'acronym' => 'PDP', 'color' => '#c2413a', 'founded_year' => 1998],
            ['name' => 'Labour Party', 'acronym' => 'LP', 'color' => '#be123c', 'founded_year' => 2002],
            ['name' => 'New Nigeria Peoples Party', 'acronym' => 'NNPP', 'color' => '#0e7490', 'founded_year' => 2001],
            ['name' => 'African Democratic Congress', 'acronym' => 'ADC', 'color' => '#7c3aed', 'founded_year' => 2005],
            ['name' => 'Social Democratic Party', 'acronym' => 'SDP', 'color' => '#d97706', 'founded_year' => 1989],
            ['name' => 'Young Progressives Party', 'acronym' => 'YPP', 'color' => '#2563eb', 'founded_year' => 2017],
            ['name' => 'All Progressives Grand Alliance', 'acronym' => 'APGA', 'color' => '#15803d', 'founded_year' => 2002],
            ['name' => 'Accord', 'acronym' => 'A', 'color' => '#9333ea', 'founded_year' => 2006],
            ['name' => 'Peoples Redemption Party', 'acronym' => 'PRP', 'color' => '#dc2626', 'founded_year' => 1978],
            ['name' => 'Action Alliance', 'acronym' => 'AA', 'color' => '#475569', 'founded_year' => 2005],
            ['name' => 'African Action Congress', 'acronym' => 'AAC', 'color' => '#0f766e', 'founded_year' => 2018],
            ['name' => 'Action Democratic Party', 'acronym' => 'ADP', 'color' => '#64748b', 'founded_year' => 2017],
            ['name' => 'Allied Peoples Movement', 'acronym' => 'APM', 'color' => '#b45309', 'founded_year' => 2018],
            ['name' => 'Action Peoples Party', 'acronym' => 'APP', 'color' => '#FF1493'],
            ['name' => 'Boot Party', 'acronym' => 'BP', 'color' => '#0000FF'],
            ['name' => 'Democratic Leadership Alliance', 'acronym' => 'DLA', 'color' => '#4B0082'],
            ['name' => 'Nigeria Democratic Congress', 'acronym' => 'NDC', 'color' => '#FF6347'],
            ['name' => 'National Democratic Party', 'acronym' => 'NDP', 'color' => '#888888'],
            ['name' => 'National Rescue Movement', 'acronym' => 'NRM', 'color' => '#008000'],
            ['name' => 'Zenith Labour Party', 'acronym' => 'ZLP', 'color' => '#9400D3'],
        ];

        foreach ($parties as $party) {
            Party::query()->updateOrCreate(
                ['acronym' => $party['acronym']],
                $party + ['is_active' => true],
            );
        }
    }
}
