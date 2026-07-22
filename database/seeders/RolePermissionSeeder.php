<?php

namespace Database\Seeders;

use App\Enums\PermissionName;
use App\Enums\RoleName;
use App\Models\Permission;
use App\Models\Role;
use App\Support\RolePermissionMap;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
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
