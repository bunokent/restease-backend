<?php

namespace App\Http\Controllers;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\Roles;
use App\Http\Requests\HRISRequests\CreateEmployeeRequest;
use App\Http\Resources\RoleResource;
use App\Models\Employee;
use App\Models\Role;
use App\Http\Resources\EmployeeResource;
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
    public function getEmployees(Request $request): JsonResponse
    {
        $employees = null;
        if ($request->user()->employee->hasRoleName(Roles::Admin->value)) {
            $employees = Employee::with('user')->get();
        }

        if ($request->user()->employee->hasRoleName(Roles::HRPersonnel->value)) {
            $employees = Employee::with(['roles', 'user'])
                ->whereDoesntHave('roles', function ($query) {
                    $query->whereIn('name', [
                        Roles::Admin->value,
                        Roles::HRPersonnel->value,
                    ]);
                })->get();
        }

        if ($employees === null) {
            return $this->unauthorized();
        }

        return $this->ok(
            "Employees data successfully fetched",
            EmployeeResource::collection($employees)
        );
    }

    public function getEmployee(string $id): JsonResponse
    {
        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->notFound('Employee not found.');
        }

        return $this->ok(
            'Employee data successfully fetched',
            new EmployeeResource($employee)
        );
    }

    public function getRolePermissions(): JsonResponse
    {
        $rolePermissions = Role::with('permissions:id,name')->get();

        return $this->ok(
            'Roles & Permissions successfully fetched',
            RoleResource::collection($rolePermissions)
        );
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
                    'f_name' => strtolower(trim($employeeData['f_name'])),
                    'l_name' => strtolower(trim($employeeData['l_name'])),
                    'm_name' => strtolower(trim($employeeData['m_name'])),
                    'sex' => strtolower(trim($employeeData['sex'])),
                    'dob' => Carbon::parse($employeeData['dob'])->format('Y-m-d'),
                    'civil_status' => strtolower(trim($employeeData['civil_status'])),
                    'contact_number' => $phone->formatE164(),
                    'address' => strtolower(trim($employeeData['address'])),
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
                }

            });
        } catch (Throwable $error) {
            // for debugging purpose
            \Illuminate\Log\log($error);
        }

        $token = $generateToken->execute($user, 'setup');

        $employee->load('roles');
        $roles = $employee->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles);

        return $this->created('Employee added successfully.', new EmployeeResource($employee));
    }
}
