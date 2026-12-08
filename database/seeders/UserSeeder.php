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
        User::firstOrCreate(
            ['email' => 'state@transparency.local'],
            [
                'name' => 'State Administrator',
                'password' => Hash::make('state123456'),
                'role' => UserRole::StateAdmin,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );

        // LGA admin — scoped to LGA-level results and collation forms.
        User::firstOrCreate(
            ['email' => 'lga@transparency.local'],
            [
                'name' => 'LGA Administrator',
                'password' => Hash::make('lga123456'),
                'role' => UserRole::LgaAdmin,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );

        // Field agent — creates polling-unit submissions and uploads evidence.
        User::firstOrCreate(
            ['email' => 'agent@transparency.local'],
            [
                'name' => 'Field Agent',
                'password' => Hash::make('agent123456'),
                'role' => UserRole::Agent,
                'status' => UserStatus::Active,
                'email_verified_at' => now(),
            ]
        );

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
}
