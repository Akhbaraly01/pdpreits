<?php

namespace Tests\Feature;

use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\PollingUnitBox;
use App\Models\State;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

class SyncRegisteredVotersTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_syncs_registered_voters_to_polling_unit_box_and_ward(): void
    {
        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['state_id' => $state->id, 'name' => 'Bauchi LGA', 'code' => 'LGA-BA-1']);
        $ward = Ward::factory()->create([
            'lga_id' => $lga->id,
            'name' => 'Test Ward',
            'code' => 'BA-01-01',
            'registered_voters' => 10,
        ]);
        $unit = PollingUnit::factory()->create([
            'ward_id' => $ward->id,
            'name' => 'Test Polling Unit',
            'code' => 'BA-01-01-001',
            'registered_voters' => 10,
        ]);
        PollingUnitBox::create([
            'polling_unit_id' => $unit->id,
            'box_number' => '01',
            'name' => 'Main ballot box',
            'registered_voters' => 10,
            'is_demo' => false,
        ]);

        $path = tempnam(sys_get_temp_dir(), 'voter-info-');
        $this->assertNotFalse($path);
        file_put_contents($path, "polling_unit_code,Registered_num\n05/01/01/001,25\n");

        try {
            $this->assertSame(0, Artisan::call('inec:sync-registered-voters', ['path' => $path]));
        } finally {
            @unlink($path);
        }

        $this->assertSame(25, (int) $unit->fresh()->registered_voters);
        $this->assertSame(25, (int) PollingUnitBox::query()->where('polling_unit_id', $unit->id)->where('box_number', '01')->value('registered_voters'));
        $this->assertSame(25, (int) $ward->fresh()->registered_voters);
    }
}
