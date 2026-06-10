<?php

namespace App\Services;

use App\Http\Resources\EmployeeResource;
use App\Http\Resources\RoleResource;
use App\Mail\SetupLink;
use App\Models\Employee;
use App\Support\Result;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

class HRService
{
    /**
     * Create a new class instance.
     */
    public function __construct(
        private UserService $userService
    ) {}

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
        $tempPass = Str::random(24);
        $user = $this->userService->create([
            'email' => $employeeData['email'],
            'password' => $tempPass,
        ]);

        $employee = $this->create($user->id, $employeeData);

        $roles = array_map(fn ($role) => [
            'employee_id' => $employee->id,
            'role_id' => $role,
        ], $employeeData['roles']);

        DB::table('employee_roles')->insert($roles);

        $token = $this->userService->generateToken($user->id, 'setup');

        $verificationLink = route('user.setup', ['token' => $token]);

        $roleNames = $employee->roles->pluck('name')->toArray();

        Mail::to($employee->user->email)->send(new SetupLink($verificationLink, $roleNames));

        return Result::isOk('Employee created succesfully.', [
            'employee' => new EmployeeResource($employee),
            'roles' => RoleResource::collection($employee->roles),
            'verification_link' => $verificationLink,
        ]);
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

    /**
     * Update Employee Data
     */
    public function update(string $id, array $employeeData): ?Employee
    {
        $employee = Employee::find($id);

        if (! $employee) {
            return null;
        }

        $phone = $employeeData['contact_number'] ? phone(trim(strtolower($employeeData['contact_number'])), 'PH')->formatE164() : $employee->contact_number;

        $employee->fill([
            'f_name' => isset($employeeData['f_name']) ? strtolower(trim($employeeData['f_name'])) : $employee->f_name,
            'l_name' => isset($employeeData['l_name']) ? strtolower(trim($employeeData['l_name'])) : $employee->l_name,
            'm_name' => isset($employeeData['m_name']) ? strtolower(trim($employeeData['m_name'])) : $employee->m_name,
            'sex' => isset($employeeData['sex']) ? strtolower(trim($employeeData['sex'])) : $employee->sex,
            'dob' => isset($employeeData['dob']) ? Carbon::parse($employeeData['dob'])->format('Y-m-d') : $employee->dob,
            'civil_status' => isset($employeeData['civil_status']) ? strtolower(trim($employeeData['civil_status'])) : $employee->civil_status,
            'contact_number' => $phone,
            'address' => isset($employeeData['address']) ? strtolower(trim($employeeData['address'])) : $employee->address,
        ]);

        $employee->save();

        return $employee;
    }
}
