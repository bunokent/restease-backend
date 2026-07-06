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
use App\Http\Resources\HRIS\EmpRolePermissionResource;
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

    /*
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

    /*
     * Get Employee Details
     */
    public function getEmployee(string $id): JsonResponse
    {
        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->notFound('Employee not found.');
        }

        return $this->ok(
            'Employee data fetched successfully.',
            new EmpProfileResource($employee)
        );
    }

    /*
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

    /*
     * Get Employees RoleName & PermissionName (Admin & HR)
     */
    public function getEmployeeRoles(Request $request): JsonResponse
    {
        $employee = $request->user()->employee;
        if (!$employee->hasRoleName(RoleName::Admin->value) && !$employee->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $query = Employee::with(['roles:id,name', 'user.permissions:id,name']);
        if ($employee->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereDoesntHave('roles', function($builder) {
                $builder->whereIn('name', [
                    RoleName::Admin->value,
                    RoleName::HRPersonnel->value,
                ]);
            })->get();
        }

        $employees = $query->get();
        return $this->ok('Employees roles fetched successfully.', EmpRolePermissionResource::collection($employees));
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

                $rolesData = array_map(fn($role) => [
                    'role_id' => $role,
                    'employee_id' => $employee->id
                ], $employeeData['roles']);
                DB::table('employee_roles')->insert($rolesData);

                if (array_key_exists('permissions', $employeeData)) {
                    $permissionsData = array_map(fn($permission) => [
                        'permission_id' => $permission,
                        'user_id' => $user->id
                    ], $employeeData['permissions']);

                    DB::table('user_permissions')->insert($permissionsData);
                    \Illuminate\Log\log('damn');
                }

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

        $employee = Employee::find($id);
        if (! $employee) {
            return $this->badRequest();
        }

        array_map(fn($role) => [
            'role_id'  => $role,
            'employee_id' =>  $employee->id,
        ], $data['roles']);

        return $this->ok("Employee Role & Permission updated successful.");
    }
}
