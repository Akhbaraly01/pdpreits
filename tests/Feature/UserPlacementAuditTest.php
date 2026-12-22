<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AuditLog;
use App\Models\Lga;
use App\Models\PollingUnit;
use App\Models\State;
use App\Models\User;
use App\Models\Ward;
use App\Support\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserPlacementAuditTest extends TestCase
{
    use RefreshDatabase;

    private function buildChain(string $suffix): array
    {
        $state = State::factory()->create(['name' => "State {$suffix}", 'code' => "S{$suffix}"]);
        $lga = Lga::factory()->create(['state_id' => $state->id, 'name' => "LGA {$suffix}"]);
        $ward = Ward::factory()->create(['lga_id' => $lga->id, 'name' => "Ward {$suffix}"]);
        $unit = PollingUnit::factory()->create(['ward_id' => $ward->id, 'name' => "PU {$suffix}"]);

        return ['state' => $state, 'lga' => $lga, 'ward' => $ward, 'unit' => $unit];
    }

    private function superAdmin(): User
    {
        return User::factory()->create([
            'role' => UserRole::SuperAdmin->value,
            'status' => 'active',
        ]);
    }

    private function agentIn(array $chain): User
    {
        return User::factory()->create([
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'state_id' => $chain['state']->id,
            'lga_id' => $chain['lga']->id,
            'ward_id' => $chain['ward']->id,
            'polling_unit_id' => $chain['unit']->id,
        ]);
    }

    public function test_creating_an_agent_without_a_polling_unit_assignment_is_rejected(): void
    {
        $actor = $this->superAdmin();

        $this->actingAs($actor)->post('/admin/users', [
            'name' => 'Unplaced Agent',
            'email' => 'unplaced@example.test',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'party_id' => null,
            'phone' => null,
        ])->assertSessionHasErrors('polling_unit_id');

        $this->assertDatabaseMissing('users', ['email' => 'unplaced@example.test']);
    }

    public function test_creating_an_agent_with_a_mismatched_placement_chain_is_rejected(): void
    {
        $a = $this->buildChain('A');
        $b = $this->buildChain('B');
        $actor = $this->superAdmin();

        $this->actingAs($actor)->post('/admin/users', [
            'name' => 'Mismatched Agent',
            'email' => 'mismatch@example.test',
            'password' => 'password-123',
            'password_confirmation' => 'password-123',
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'party_id' => null,
            'phone' => null,
            'state_id' => $a['state']->id,
            'lga_id' => $a['lga']->id,
            'ward_id' => $b['ward']->id,
            'polling_unit_id' => $b['unit']->id,
        ])->assertSessionHasErrors('ward_id');

        $this->assertDatabaseMissing('users', ['email' => 'mismatch@example.test']);
    }

    public function test_admin_can_reassign_an_agents_placement_and_it_is_audited(): void
    {
        $a = $this->buildChain('A');
        $b = $this->buildChain('B');
        $actor = $this->superAdmin();
        $target = $this->agentIn($a);

        $this->actingAs($actor)->put("/admin/users/{$target->id}", [
            'name' => $target->name,
            'email' => $target->email,
            'role' => UserRole::Agent->value,
            'status' => 'active',
            'party_id' => null,
            'phone' => null,
            'state_id' => $b['state']->id,
            'lga_id' => $b['lga']->id,
            'ward_id' => $b['ward']->id,
            'polling_unit_id' => $b['unit']->id,
        ])->assertRedirect();

        $target->refresh();
        $this->assertSame($b['state']->id, $target->state_id);
        $this->assertSame($b['lga']->id, $target->lga_id);
        $this->assertSame($b['ward']->id, $target->ward_id);
        $this->assertSame($b['unit']->id, $target->polling_unit_id);

        $log = AuditLog::query()->where('action', 'admin.user_updated')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($a['unit']->id, $log->old_values['polling_unit_id'] ?? null);
        $this->assertSame($b['unit']->id, $log->new_values['polling_unit_id'] ?? null);
    }

    public function test_sending_a_message_writes_an_audit_row_without_the_body(): void
    {
        $chain = $this->buildChain('A');
        $head = User::factory()->create([
            'role' => UserRole::StateAdmin->value,
            'status' => 'active',
            'state_id' => $chain['state']->id,
        ]);
        $agent = $this->agentIn($chain);

        $this->actingAs($agent)->post('/admin/messages', [
            'recipient_id' => $head->id,
            'body' => 'Unique secret body text 98765',
        ])->assertRedirect();

        $log = AuditLog::query()->where('action', 'admin.message_sent')->latest('id')->first();
        $this->assertNotNull($log);
        $this->assertSame($head->id, $log->new_values['recipient_id'] ?? null);
        $this->assertStringNotContainsString(
            'Unique secret body text 98765',
            json_encode($log->new_values),
        );
    }

    public function test_audit_logs_cannot_be_updated_or_deleted(): void
    {
        $actor = $this->superAdmin();

        AuditLogger::record('test.action', null, [], ['value' => 42], $actor->id);
        $log = AuditLog::query()->where('action', 'test.action')->latest('id')->first();
        $this->assertNotNull($log);

        try {
            $log->update(['action' => 'tampered']);
            $this->fail('Audit log update should have been rejected.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        try {
            $log->delete();
            $this->fail('Audit log delete should have been rejected.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('immutable', $e->getMessage());
        }

        $this->assertSame('test.action', $log->fresh()->action);
    }
}
