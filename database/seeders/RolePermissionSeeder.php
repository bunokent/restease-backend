<?php

namespace Database\Seeders;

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
        $roles = array_map(fn ($case) => [
            'name' => $case->value,
            'display_name' => $case->displayName(),
        ], RoleName::cases());

        Role::insert($roles);

        $map = RolePermissionMap::map();
        $allPermissionNames = collect($map)->flatten()->unique()->values();

        $permissions = $allPermissionNames->map(fn ($permissionName) => [
            'name' => $permissionName,
            'created_at' => now(),
        ])->toArray();

        Permission::insert($permissions);

        $mapData = [];
        foreach ($map as $role => $permissionValues) {
            $roleModel = Role::where('name', $role)->firstOrFail();
            foreach ($permissionValues as $permissionValue) {
                $permModel = Permission::where('name', $permissionValue)->firstOrFail();
                $mapData[] = [
                    'role_id' => $roleModel->id,
                    'permission_id' => $permModel->id,
                ];
            }
        }

        DB::table('role_permissions')->insert($mapData);
    }
}
