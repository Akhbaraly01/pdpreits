<?php

namespace Tests\Feature;

use App\Enums\ElectionStatus;
use App\Models\Election;
use App\Models\State;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StatePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_state_page_only_lists_its_own_and_national_elections(): void
    {
        $ekiti = State::factory()->create(['name' => 'Ekiti', 'code' => 'EK']);
        $ondo = State::factory()->create(['name' => 'Ondo', 'code' => 'ON']);

        Election::factory()->create([
            'name' => 'Ekiti State race',
            'slug' => 'ekiti-state-race',
            'state_id' => $ekiti->id,
            'status' => ElectionStatus::Upcoming,
            'is_demo' => true,
        ]);

        Election::factory()->create([
            'name' => 'Ondo State race',
            'slug' => 'ondo-state-race',
            'state_id' => $ondo->id,
            'status' => ElectionStatus::Upcoming,
            'is_demo' => true,
        ]);

        Election::factory()->create([
            'name' => 'National race',
            'slug' => 'national-race',
            'state_id' => null,
            'status' => ElectionStatus::Upcoming,
            'is_demo' => true,
        ]);

        $this->get(route('states.show', $ekiti->code))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('states/show')
                ->where('state.code', 'EK')
                ->where('elections', fn ($elections) => collect($elections)
                    ->pluck('name')
                    ->sort()
                    ->values()
                    ->all() === ['Ekiti State race', 'National race']));
    }
}
