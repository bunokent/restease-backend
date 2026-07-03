<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use App\Support\RolePermissionMap;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // insert roles
        $roles = array_map(fn ($case) => [
            'name' => $case->value,
            'created_at' => now(),
        ], RoleName::cases());

        Role::insert($roles);

        // insert permissions
        $permissions = array_map(fn ($permission) => [
            'name' => $permission->value,
            'created_at' => now(),
        ], PermissionName::cases());

        Permission::insert($permissions);

        // insert role_permissions
        $map = RolePermissionMap::map();
        $mapData = [];
        foreach ($map as $role => $permissions) {
            $role = Role::where('name', $role)->firstOrFail();
            foreach ($permissions as $permission) {
                $perm = Permission::where('name', $permission->value)->firstOrFail();
                $mapData[] = [
                    'role_id' => $role->id,
                    'permission_id' => $perm->id,
                ];
            }
        }

        DB::table('role_permissions')->insert($mapData);
    }

}
