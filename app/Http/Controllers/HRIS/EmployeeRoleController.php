<?php

namespace App\Http\Controllers\HRIS;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\HRIS\EditEmployeeRoleRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
        $employee = $request->user()->employee;
        if (! $employee->hasRoleName(RoleName::Admin->value) && ! $employee->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $query = Employee::with(['roles', 'user.permissions']);
        if ($employee->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereDoesntHave('roles', function ($builder) {
                $builder->whereIn('name', [
                    RoleName::Admin->value,
                    RoleName::HRPersonnel->value,
                ]);
            });
        }

        $employees = $query->orderBy('l_name')->get();

        return $this->ok('Employees roles fetched successfully.', EmployeeResource::collection($employees));
    }

    /**
     *  Get Employee Role(s) & Permission(s)
     */
    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest();
        }

        $employee = Employee::with(['roles', 'user.permissions'])->find($id);

        if (! $employee) {
            $this->badRequest();
        }

        $roles = $employee->roles->pluck('id')->toArray();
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

        $employee = Employee::find($id);

        if (! $employee) {
            return $this->badRequest('Employee not found.');
        }

        if (array_key_exists('permissions', $data)) {
            $roles = Role::with('permissions')->whereIn('id', $data['roles'])->get();

            $rolePermissionIds = $roles->flatMap(fn ($role) => $role->permissions->pluck('id'))->unique()->toArray();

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
                        $roles[$data['roles'][$i]] = ['default' => $i === 0 ? true : false];
                    }
                    $employee->roles()->sync($roles);
                } else {
                    $employee->roles()->sync($data['roles']);
                }

                if (array_key_exists('permissions', $data)) {
                    $employee->user->permissions()->sync($data['permissions']);
                }
            });

        } catch (Throwable $throwable) {
            \Illuminate\Log\log($throwable);
            $this->internalServerError();
        }

        $employee->refresh()->load('user.permissions', 'roles');
        $roles = $employee->roles->pluck('id')->toArray();
        $permissions = $employee->user->permissions->pluck('id')->toArray();

        return $this->ok('Employee Role & Permission updated successful.', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }
}
