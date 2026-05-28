<?php

namespace App\Services;

use App\Http\Resources\EmployeeResource;
use App\Http\Resources\RoleResource;
use App\Models\Employee;
use App\Models\User;
use App\Support\Result;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeService
{
    /**
     * Create a new class instance.
     */
    public function __construct()
    {
        //
    }

    /**
     * Register Employee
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
    public function register(array $employeeData): Result
    {
        $user = User::create([
            'email' => trim(strtolower($employeeData['email'])),
            'password' => Hash::make('p@ssword'),
        ]);

        $phone = phone(trim(strtolower($employeeData['contact_number'])), 'PH');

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

        $roles = array_map(fn ($role) => [
            'employee_id' => $employee->id,
            'role_id' => $role,
        ], $employeeData['roles']);

        DB::table('employee_roles')->insert($roles);

        return Result::isOk('Employee created succesfully.', [
            'employee' => new EmployeeResource($employee),
            'roles' => RoleResource::collection($employee->roles),
            // 'verification_link' => $verificationLink,
        ]);
    }
}
