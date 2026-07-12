<?php

namespace App\Http\Controllers;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Requests\HRISRequests\CreateEmployeeRequest;
use App\Http\Requests\HRISRequests\EditEmployeeRequest;
use App\Http\Requests\HRISRequests\EditRolePermissionRequest;
use App\Http\Resources\HRIS\EmpProfileResource;
use App\Http\Resources\HRIS\EmpRoleResource;
use App\Http\Resources\HRIS\RolePermissionResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class HRController extends ApiController
{
    /**
     * ========== GET REQUESTS ==========
     */

    /**
     * Get All Employees (Admin & HR)
     */
    public function getEmployees(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (! $employee->hasRoleName(RoleName::Admin->value) && ! $employee->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $query = Employee::with('user:id,email,email_verified_at');

        if ($request->user()->employee->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereDoesntHave('roles', function ($builder) {
                    $builder->whereIn('name', [
                        RoleName::Admin->value,
                        RoleName::HRPersonnel->value,
                    ]);
                })->get();
        }

        $employees = $query->get();

        return $this->ok(
            "Employees data fetched successfully.",
            EmpProfileResource::collection($employees)
        );
    }

    /**
     * Get Employee Details
     */
    public function getEmployee(string $id): JsonResponse
    {
        if (!Str::isUuid($id))
            return $this->badRequest();

        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->notFound('Employee not found.');
        }

        return $this->ok(
            'Employee data fetched successfully.',
            new EmpProfileResource($employee)
        );
    }

    /**
     * Get RoleName & PermissionName
     */
    public function getRolePermissions(): JsonResponse
    {
        $rolePermissions = Role::with('permissions:id,name')->get();

        return $this->ok(
            'RoleName & PermissionName fetched successfully.',
            RolePermissionResource::collection($rolePermissions)
        );
    }

    /**
     * Get Employees RoleName & PermissionName (Admin & HR)
     */
    public function getEmployeesRoles(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (!$employee->hasRoleName(RoleName::Admin->value) && !$employee->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $query = Employee::with(['roles', 'user.permissions']);
        if ($employee->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereDoesntHave('roles', function($builder) {
                $builder->whereIn('name', [
                    RoleName::Admin->value,
                    RoleName::HRPersonnel->value,
                ]);
            })->get();
        }

        $employees = $query->get();
        return $this->ok('Employees roles fetched successfully.', EmpRoleResource::collection($employees));
    }

    /**
     *  Get Employee Role/s & Permissions
     */
    public function getEmployeeRoles(string $id): JsonResponse
    {
        if (!Str::isUuid($id))
            return $this->badRequest();

       $employee =  Employee::with(['roles', 'user.permissions'])->find($id);

       if (!$employee)
           $this->badRequest();

       $roles = $employee->roles->pluck('id')->toArray();
       $permissions = $employee->user->permissions->pluck('id')->toArray();

        return $this->ok('Employee roles fetched successfully.', ['employee' => $employee, 'roles' => $roles, 'permissions' => $permissions]);
    }

    /**
     * ========== POST REQUESTS ==========
     */

    /**
     * Add new Employee
     */
    public function createEmployee(
        CreateEmployeeRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse
    {
        $employeeData = $request->validated();
        $employee = null;
        $user = null;

        if (array_key_exists('permissions', $employeeData)) {
            $roles = Role::with('permissions')->whereIn('id', $employeeData['roles'])->get();

            $rolePermissionIds = $roles->flatMap(fn($role) => $role->permissions->pluck('id'))->unique()->toArray();

            $invalidPermissions = array_diff($employeeData['permissions'], $rolePermissionIds);

            if (count($invalidPermissions) > 0) {
                return $this->badRequest('Invalid permission(s)');
            }
        }

        try {
            DB::transaction(function() use($employeeData, &$employee, &$user) {
                $tmpPass = Str::random(64);
                $user = User::create([
                    "email" => $employeeData['email'],
                    "password" => Hash::make($tmpPass)
                ]);

                $phone = phone($employeeData['contact_number'], 'PH');
                $employee = Employee::create([
                    'user_id' => $user->id,
                    'f_name' => trim($employeeData['f_name']),
                    'l_name' => trim($employeeData['l_name']),
                    'm_name' => trim($employeeData['m_name']),
                    'sex' => trim($employeeData['sex']),
                    'dob' => Carbon::parse($employeeData['dob'])->format('Y-m-d'),
                    'civil_status' => trim($employeeData['civil_status']),
                    'contact_number' => $phone->formatE164(),
                    'address' => trim($employeeData['address']),
                ]);

                $employee->roles()->attach($employeeData['roles']);
                if (array_key_exists('permissions', $employeeData))
                    $employee->user->permissions()->attach($employeeData['permissions']);
            });
        } catch (Throwable $error) {
            // for debugging purpose
            \Illuminate\Log\log($error);
        }

        $token = $generateToken->execute($user, TokenType::Setup->value);

        $employee->load('roles');
        $roles = $employee->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles, $employee->f_name);

        return $this->created('Employee added successfully.', new EmpProfileResource($employee));
    }


    /**
     * ========== PATCH REQUESTS ==========
     */


    /**
     * Edit Employee Details
     */
    public function editEmployee(EditEmployeeRequest $request, string $id) {
        $data = $request->validated();
        $employee = Employee::find($id);

        if (!$employee) {
            return $this->badRequest();
        }

        if (strtolower(trim($employee->user->email)) !== strtolower(trim($data['email']))) {
            if (User::where('email', strtolower(trim($data['email'])))->exists()) {
                return $this->unprocessableEntity([
                    'errors' => [
                        'email' => ['Email already exists.']
                    ]
                ]);
            }
            try {
                DB::transaction(function() use($employee, $data){
                    $employee->user()->update([
                        'email' => $data['email'],
                        'active_role' => null,
                        'email_verified_at' => null
                    ]);

                    $activeToken = $employee->user->userToken()
                        ->where('expires_at', '>', now())
                        ->whereNull('used_at')
                        ->first();

                    $activeToken?->update([
                        'expires_at' => now()
                    ]);
                });
            } catch (Throwable $throwable) {
                $this->dump($throwable->getMessage());
            }
        }

        $phone = phone(trim($data['contact_number']), 'PH');
        $employee->update([
            'f_name' => trim($data['f_name']),
            'l_name' => trim($data['l_name']),
            'm_name' => trim($data['m_name']),
            'sex' => trim($data['sex']),
            'dob' => Carbon::parse($data['dob'])->format('Y-m-d'),
            'civil_status' => trim($data['civil_status']),
            'employment_status' => trim($data['employment_status']),
            'contact_number' => $phone->formatE164(),
            'address' => strtolower(trim($data['address'])),
        ]);

        return $this->ok('Employee updated successfully', new EmpProfileResource($employee->fresh()->load('user')));
    }

    public function editRolePermission(EditRolePermissionRequest $request, string $id) : JsonResponse
    {
        $data = $request->validated();

        if (!Str::isUuid($id))
            return $this->badRequest('Invalid employee ID format.');

        $employee = Employee::find($id);

        if (! $employee) {
            return $this->badRequest('Employee not found.');
        }

        if (array_key_exists('permissions', $data)) {
            $roles = Role::with('permissions')->whereIn('id', $data['roles'])->get();

            $rolePermissionIds = $roles->flatMap(fn($role) => $role->permissions->pluck('id'))->unique()->toArray();

            $invalidPermissions = array_diff($data['permissions'], $rolePermissionIds);

            if (count($invalidPermissions) > 0) {
                return $this->badRequest("Invalid permission(s)");
            }
        }

        try {
            DB::transaction(function() use ($employee, $data){
                $employee->roles()->sync($data['roles']);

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

        return $this->ok("Employee Role & Permission updated successful.", [
            'roles' => $roles,
            'permissions' => $permissions
        ]);
    }
}
