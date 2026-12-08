<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\UserRole;
use App\Models\RolePermission;
use Illuminate\Database\Seeder;

class PermissionSeeder extends Seeder
{
    /**
     * Seed role permissions from each role's default set.
     */
    public function run(): void
    {
        // Reset only built-in roles; custom-role grants are preserved so a
        // reseed does not wipe console-created roles or their permissions.
        $builtinValues = array_map(fn (UserRole $r) => $r->value, UserRole::cases());
        RolePermission::query()->whereIn('role', $builtinValues)->delete();

        foreach (UserRole::cases() as $role) {
            foreach ($role->defaultPermissions() as $permission) {
                if ($permission === '*') {
                    foreach (Permission::values() as $perm) {
                        RolePermission::firstOrCreate(
                            ['role' => $role->value, 'permission' => $perm],
                            ['granted' => true],
                        );
                    }

                    continue;
                }

                RolePermission::firstOrCreate(
                    ['role' => $role->value, 'permission' => $permission],
                    ['granted' => true],
                );
            }
        }
    }

    /**
     * Human-readable label for a permission value.
     */
    public static function label(string $permission): string
    {
        $enum = Permission::tryFrom($permission);

        return $enum?->label() ?? str_replace(['_', '.'], ' ', $permission);
    }
}
