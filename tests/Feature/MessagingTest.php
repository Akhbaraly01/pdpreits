<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\Lga;
use App\Models\Message;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MessagingTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{state: State, lga: Lga, ward: Ward, unit: PollingUnit}
     */
    private function bauchi(): array
    {
        $state = State::factory()->create(['name' => 'Bauchi', 'code' => 'BA']);
        $lga = Lga::factory()->create(['name' => 'Bauchi LGA', 'code' => 'BA-LGA', 'state_id' => $state->id]);
        $ward = Ward::factory()->create(['name' => 'Bauchi Ward', 'code' => 'BA-WARD', 'lga_id' => $lga->id]);
        $unit = PollingUnit::factory()->create(['name' => 'Bauchi PU', 'code' => 'BA-PU', 'ward_id' => $ward->id]);

        return ['state' => $state, 'lga' => $lga, 'ward' => $ward, 'unit' => $unit];
    }

    private function officer(array $geo, string $role, bool $fullPlacement = true): User
    {
        return User::factory()->create([
            'role' => $role,
            'status' => 'active',
            'state_id' => $geo['state']->id,
            'lga_id' => $fullPlacement ? $geo['lga']->id : null,
            'ward_id' => $fullPlacement ? $geo['ward']->id : null,
            'polling_unit_id' => $fullPlacement ? $geo['unit']->id : null,
        ]);
    }

    public function test_agent_can_message_their_state_head_and_it_appears_in_the_thread(): void
    {
        $geo = $this->bauchi();
        $head = $this->officer($geo, UserRole::StateAdmin->value, false);
        $agent = $this->officer($geo, UserRole::Agent->value);

        $this->actingAs($agent)
            ->post('/admin/messages', ['recipient_id' => $head->id, 'body' => 'Ward 3 results are ready.'])
            ->assertRedirect();

        $this->assertDatabaseHas('messages', [
            'sender_id' => $agent->id,
            'recipient_id' => $head->id,
            'body' => 'Ward 3 results are ready.',
        ]);

        $this->actingAs($head)
            ->get('/admin/messages?with='.$agent->id)
            ->assertOk();
    }

    public function test_officer_cannot_message_across_states(): void
    {
        $bauchi = $this->bauchi();
        $kano = State::factory()->create(['name' => 'Kano', 'code' => 'KN']);

        $bauchiHead = $this->officer($bauchi, UserRole::StateAdmin->value, false);
        $kanoHead = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
            'state_id' => $kano->id,
        ]);

        $this->actingAs($kanoHead)
            ->post('/admin/messages', ['recipient_id' => $bauchiHead->id, 'body' => 'Cross-state message'])
            ->assertForbidden();

        $this->actingAs($kanoHead)
            ->get('/admin/messages?with='.$bauchiHead->id)
            ->assertForbidden();
    }

    public function test_opening_a_thread_marks_incoming_messages_read(): void
    {
        $geo = $this->bauchi();
        $head = $this->officer($geo, UserRole::StateAdmin->value, false);
        $agent = $this->officer($geo, UserRole::Agent->value);

        $message = Message::query()->create([
            'sender_id' => $head->id,
            'recipient_id' => $agent->id,
            'body' => 'Please confirm your tally.',
        ]);

        $this->assertNull($message->fresh()->read_at);

        $this->actingAs($agent)
            ->get('/admin/messages?with='.$head->id)
            ->assertOk();

        $this->assertNotNull($message->fresh()->read_at);
    }

    public function test_officer_cannot_message_themselves(): void
    {
        $geo = $this->bauchi();
        $agent = $this->officer($geo, UserRole::Agent->value);

        $this->actingAs($agent)
            ->post('/admin/messages', ['recipient_id' => $agent->id, 'body' => 'Note to self'])
            ->assertForbidden();
    }
}
