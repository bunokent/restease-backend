<?php

namespace App\Http\Controllers;

use App\Enums\Roles;
use App\Http\Requests\EmployeeRequests\CreateEmployeeRequest;
use App\Http\Resources\RoleResource;
use App\Models\Employee;
use App\Models\Role;
use App\Http\Resources\EmployeeResource;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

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
        $rolePermissions = Role::with(['permissions' => function($query) {
            $query->select('id', 'name');
        }])->get();

        return $this->ok(
            'Roles & Permissions successfully fetched',
            RoleResource::collection($rolePermissions)
        );
    }

    /**
     * ========== POST REQUESTS ==========
     */

    public function createEmployee(CreateEmployeeRequest $request) {

    }

    /**
     * ========== HELPER FUNCTIONS ==========
     */

    /**
     * Create Employee
     *
     * @param array{
     * email: string,
     * f_name: string,
     * l_name: string,
     * m_name: string,
     * sex: string,
     * dob: string,
     * civil_status: string,
     * contact_number: string,
     * address: string,
     * roles: array,
     * } $employeeData
     */
    public function create(string $userId, array $employeeData): Employee
    {
        $phone = phone(trim(strtolower($employeeData['contact_number'])), 'PH');

        return Employee::create([
            'user_id' => $userId,
            'f_name' => strtolower(trim($employeeData['f_name'])),
            'l_name' => strtolower(trim($employeeData['l_name'])),
            'm_name' => strtolower(trim($employeeData['m_name'])),
            'sex' => strtolower(trim($employeeData['sex'])),
            'dob' => Carbon::parse($employeeData['dob'])->format('Y-m-d'),
            'civil_status' => strtolower(trim($employeeData['civil_status'])),
            'contact_number' => $phone->formatE164(),
            'address' => strtolower(trim($employeeData['address'])),
        ]);
    }

}
