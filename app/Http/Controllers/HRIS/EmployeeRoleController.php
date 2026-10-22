<?php

namespace App\Http\Controllers\HRIS;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\HRIS\EditEmployeeRoleRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use App\Support\EmployeeRoleFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class EmployeeRoleController extends ApiController
{
    /**
     *  Get Employees Role(s) & Permission(s)
     */
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRoleName(RoleName::Admin->value) && ! $user->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $search = trim((string) $request->query('search', ''));
        $roleId = EmployeeRoleFilter::roleId($request);

        $base = Employee::query();
        if ($user->hasRoleName(RoleName::HRPersonnel->value)) {
            $base->whereHas('user', function ($builder) {
                $builder->whereDoesntHave('roles', function ($roleBuilder) {
                    $roleBuilder->whereIn('name', [
                        RoleName::Admin->value,
                        RoleName::HRPersonnel->value,
                    ]);

                });
            });
        }

        // ── Stats ─────────────────────────────────────────────────────────
        $stats = [
            'total' => (clone $base)->count(),
            'multi_role' => (clone $base)->has('user.roles', '>', 1)->count(),
        ];
        // ──────────────────────────────────────────────────────────────────

        $query = (clone $base)
            ->with(['user', 'user.roles', 'user.permissions'])
            ->orderBy('l_name');

        if ($search !== '') {
            $query->whereRaw('LOWER(f_name) LIKE ?', [strtolower($search).'%']);
        }

        EmployeeRoleFilter::apply($query, $roleId);

        $employees = $query->paginate(8);
        $employees->setPath(config('app.frontend_url').'/roles');
        $employees->getCollection()->transform(
            fn ($employee) => (new EmployeeResource($employee))->resolve()
        );

        return $this->ok('Employees roles fetched successfully.', [
            ...$employees->toArray(),
            'stats' => $stats,
            'roles' => EmployeeRoleFilter::options($user),
        ]);
    }

    /**
     *  Get Employee Role(s) & Permission(s)
     */
    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest();
        }

        $employee = Employee::with(['user.roles', 'user.permissions'])->find($id);

        if (! $employee) {
            $this->badRequest();
        }

        $roles = $employee->user->roles->pluck('id')->toArray();
        $permissions = $employee->user->permissions->pluck('id')->toArray();

        return $this->ok('Employee roles fetched successfully.', [
            'employee' => new EmployeeResource($employee),
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    /**
     *  Update Employee Role(s) & Permission(s)
     */
    public function update(EditEmployeeRoleRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid employee ID format.');
        }

        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->badRequest('Employee not found.');
        }

        $allowedMultipleRoles = [RoleName::Carpenter->value, RoleName::Painter->value];

        $selectedRoles = Role::with('permissions')->whereIn('id', $data['roles'])->get();
        if (count($data['roles']) > 1) {
            $selectedRoleNames = $selectedRoles->pluck('name')->toArray();

            $invalidRoles = array_diff($selectedRoleNames, $allowedMultipleRoles);
            if (count($invalidRoles) > 0) {
                return $this->badRequest('The selected roles are invalid');
            }

        }

        if (! empty($data['permissions'])) {

            $rolePermissionIds = $selectedRoles->flatMap(fn ($role) => $role->permissions->pluck('id'))->unique()->toArray();

            $invalidPermissions = array_diff($data['permissions'], $rolePermissionIds);

            if (count($invalidPermissions) > 0) {
                return $this->badRequest('Invalid permission(s)');
            }
        }

        try {
            DB::transaction(function () use ($employee, $data) {
                if (count($data['roles']) > 1) {
                    $roles = [];

                    for ($i = 0; $i < count($data['roles']); $i++) {
                        $roles[$data['roles'][$i]] = ['default' => $i === 0];
                    }
                    $employee->user->roles()->sync($roles);
                } else {
                    $employee->user->roles()->sync($data['roles']);
                }

                if (array_key_exists('permissions', $data)) {
                    $employee->user->permissions()->sync($data['permissions']);
                }
            });

        } catch (Throwable $throwable) {
            \Illuminate\Log\log($throwable);

            return $this->internalServerError();
        }

        $employee->refresh()->load('user.permissions', 'user.roles');
        $roles = $employee->user->roles->pluck('id')->toArray();
        $permissions = $employee->user->permissions->pluck('id')->toArray();

        return $this->ok('Employee Role & Permission updated successful.', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }
}
