<?php

namespace Tests\Feature;

use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class GeoApiAggregatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_geography_endpoints_return_aggregate_counts_and_voter_totals(): void
    {
        $state = State::factory()->create(['code' => 'ZZ', 'name' => 'Zeta State']);
        $lgaA = Lga::factory()->create(['state_id' => $state->id, 'code' => 'LGA-900']);
        $lgaB = Lga::factory()->create(['state_id' => $state->id, 'code' => 'LGA-901']);

        $wardA = Ward::factory()->create(['lga_id' => $lgaA->id, 'code' => 'W-900', 'registered_voters' => 100]);
        $wardB = Ward::factory()->create(['lga_id' => $lgaA->id, 'code' => 'W-901', 'registered_voters' => 250]);
        $wardC = Ward::factory()->create(['lga_id' => $lgaB->id, 'code' => 'W-902', 'registered_voters' => 400]);

        PollingUnit::factory()->count(2)->create(['ward_id' => $wardA->id]);
        PollingUnit::factory()->count(3)->create(['ward_id' => $wardC->id]);

        $this->getJson('/api/states')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'ZZ',
                'name' => 'Zeta State',
                'lga_count' => 2,
                'ward_count' => 3,
                'polling_unit_count' => 5,
                'registered_voters' => 750,
            ]);

        $this->getJson('/api/lgas?state=ZZ')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'LGA-900',
                'ward_count' => 2,
                'polling_unit_count' => 2,
                'registered_voters' => 350,
            ])
            ->assertJsonFragment([
                'code' => 'LGA-901',
                'ward_count' => 1,
                'polling_unit_count' => 3,
                'registered_voters' => 400,
            ]);

        $this->getJson('/api/wards?lga=LGA-900')
            ->assertOk()
            ->assertJsonFragment([
                'code' => 'W-900',
                'polling_unit_count' => 2,
                'registered_voters' => 100,
            ])
            ->assertJsonFragment([
                'code' => 'W-901',
                'polling_unit_count' => 0,
                'registered_voters' => 250,
            ]);

        $this->assertSame(5, PollingUnit::query()->count());
        $this->assertSame(3, Ward::query()->count());
    }
}
