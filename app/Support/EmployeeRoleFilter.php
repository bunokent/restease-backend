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
     * The roles the given user is allowed to filter by.
     */
    public static function options(User $user): Collection
    {
        $query = Role::query()->orderBy('display_name');

        if ($user->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereNotIn('name', [
                RoleName::Admin->value,
                RoleName::HRPersonnel->value,
            ]);
        }

        return $query->get(['id', 'name', 'display_name']);
    }
}
