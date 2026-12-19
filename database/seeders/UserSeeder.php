<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Creates the default console users used for testing and first-time deployment.
 */
class UserSeeder extends Seeder
{
    public function run(): void
    {
        // Super admin — full access to every RBAC feature and admin console.
        User::firstOrCreate(
            ['email' => 'admin@transparency.local'],
            [
                'name' => 'Super Administrator',
                'password' => Hash::make('admin123456'),
                'role' => UserRole::SuperAdmin,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );

        // State admin — scoped to state-level results and collation forms.
        // Placed in Bauchi so the demo login can upload EC8D and submit.
        $stateAdmin = User::firstOrCreate(
            ['email' => 'state@transparency.local'],
            [
                'name' => 'State Administrator',
                'password' => Hash::make('state123456'),
                'role' => UserRole::StateAdmin,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $this->placeInBauchi($stateAdmin, 'state');

        // LGA admin — scoped to LGA-level results and collation forms.
        $lgaAdmin = User::firstOrCreate(
            ['email' => 'lga@transparency.local'],
            [
                'name' => 'LGA Administrator',
                'password' => Hash::make('lga123456'),
                'role' => UserRole::LgaAdmin,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $this->placeInBauchi($lgaAdmin, 'lga');

        // Ward agent (super agent) — ward submissions + EC8B.
        $wardAgent = User::firstOrCreate(
            ['email' => 'ward@transparency.local'],
            [
                'name' => 'Ward Agent',
                'password' => Hash::make('ward123456'),
                'role' => UserRole::SuperAgent,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $this->placeInBauchi($wardAgent, 'ward');

        // Field agent — creates polling-unit submissions and uploads evidence.
        // Placed at a real Bauchi polling unit so EC8A/submission locks engage.
        $agent = User::firstOrCreate(
            ['email' => 'agent@transparency.local'],
            [
                'name' => 'Field Agent',
                'password' => Hash::make('agent123456'),
                'role' => UserRole::Agent,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
        $this->placeInBauchi($agent, 'polling_unit');

        // Viewer — read-only access to results and dashboard.
        User::firstOrCreate(
            ['email' => 'viewer@transparency.local'],
            [
                'name' => 'Read-only Viewer',
                'password' => Hash::make('viewer123456'),
                'role' => UserRole::Viewer,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );
    }

    /**
     * Place a tier account in the seeded Bauchi chain (state -> LGA ->
     * ward -> polling unit) at its own level. Idempotent: only fills
     * placement when the geography is seeded, and never resets a password.
     */
    private function placeInBauchi(User $user, string $level): void
    {
        $state = \App\Models\State::query()->where('code', 'BA')->first();
        if ($state === null) {
            return;
        }

        $lga = \App\Models\Lga::query()->where('state_id', $state->id)->orderBy('id')->first();
        $ward = $lga !== null
            ? \App\Models\Ward::query()->where('lga_id', $lga->id)->orderBy('id')->first()
            : null;
        $unit = $ward !== null
            ? \App\Models\PollingUnit::query()->where('ward_id', $ward->id)->orderBy('id')->first()
            : null;

        $placement = [
            'state_id' => $state->id,
        ];

        if ($level !== 'state' && $lga !== null) {
            $placement['lga_id'] = $lga->id;
        }

        if (in_array($level, ['ward', 'polling_unit'], true) && $ward !== null) {
            $placement['ward_id'] = $ward->id;
        }

        if ($level === 'polling_unit' && $unit !== null) {
            $placement['polling_unit_id'] = $unit->id;
        }

        $user->forceFill($placement)->save();
    }
}
