<?php

namespace App\Support;

use App\Enums\RoleName;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Shared helpers for the "filter employees by role" query parameter that both
 * the employee index and the employee roles & permissions index expose.
 */
class EmployeeRoleFilter
{
    /**
     * Read the role filter from the query string.
     */
    public static function roleId(Request $request): ?int
    {
        $role = $request->query('role');

        if (! is_numeric($role)) {
            return null;
        }

        $roleId = (int) $role;

        return $roleId > 0 ? $roleId : null;
    }

    /**
     * Narrow an employee query down to the employees holding the given role.
     */
    public static function apply(Builder $query, ?int $roleId): Builder
    {
        if ($roleId === null) {
            return $query;
        }

        return $query->whereHas(
            'user.roles',
            fn ($roleQuery) => $roleQuery->where('roles.id', $roleId)
        );
    }

    /**
     * Hide accounts that do not belong to the HRIS directory.
     *
     * Client accounts are never managed through the HRIS employee lists. Admin
     * accounts are hidden from everyone except an admin viewer, so an admin
     * managing the directory still sees their fellow admins. HR personnel also
     * never see other HR accounts.
     */
    public static function applyVisibility(Builder $query, User $user): Builder
    {
        $excludedRoles = [RoleName::Client->value];

        // An admin viewing the directory sees admins; everyone else does not.
        if (! $user->hasRoleName(RoleName::Admin->value)) {
            $excludedRoles[] = RoleName::Admin->value;
        }

        if ($user->hasRoleName(RoleName::HRPersonnel->value)) {
            $excludedRoles[] = RoleName::HRPersonnel->value;
        }

        return $query->whereHas('user', function ($builder) use ($excludedRoles) {
            $builder->whereDoesntHave('roles', function ($roleQuery) use ($excludedRoles) {
                $roleQuery->whereIn('name', $excludedRoles);
            });
        });
    }

    /**
     * The roles the given user is allowed to filter by.
     */
    public static function options(User $user): Collection
    {
        $query = Role::query()
            ->whereNotIn('name', [RoleName::Client->value])
            ->orderBy('display_name');

        // Only an admin may filter by the admin role.
        if (! $user->hasRoleName(RoleName::Admin->value)) {
            $query->whereNotIn('name', [RoleName::Admin->value]);
        }

        if ($user->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereNotIn('name', [RoleName::HRPersonnel->value]);
        }

        return $query->get(['id', 'name', 'display_name']);
    }
}
