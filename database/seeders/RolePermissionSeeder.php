<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Support\RolePermissionMap;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RolePermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * This seeder is idempotent: re-running it keeps roles, permissions and
     * the role → permission map in sync with the enums, so newly added
     * permission cases (e.g. FrontdeskPermission::CAN_MANAGE_ANNOUNCEMENTS)
     * are picked up without a full database refresh.
     */
    public function run(): void
    {
        foreach (RoleName::cases() as $role) {
            DB::table('roles')->updateOrInsert(
                ['name' => $role->value],
                ['display_name' => $role->displayName()],
            );
        }

        $map = RolePermissionMap::map();
        $allPermissionNames = collect($map)->flatten()->unique()->values();

        foreach ($allPermissionNames as $permissionName) {
            DB::table('permissions')->updateOrInsert(['name' => $permissionName]);
        }

        foreach ($map as $roleName => $permissionValues) {
            $roleId = DB::table('roles')->where('name', $roleName)->value('id');

            if (! $roleId) {
                continue;
            }

            $permissionIds = DB::table('permissions')
                ->whereIn('name', $permissionValues)
                ->pluck('id');

            DB::table('role_permissions')->where('role_id', $roleId)->delete();

            if ($permissionIds->isNotEmpty()) {
                DB::table('role_permissions')->insert(
                    $permissionIds->map(fn ($permissionId) => [
                        'role_id' => $roleId,
                        'permission_id' => $permissionId,
                    ])->all()
                );
            }
        }
    }
}
