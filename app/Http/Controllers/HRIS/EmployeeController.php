<?php

namespace App\Http\Controllers\HRIS;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Controllers\ApiController;
use App\Http\Requests\HRIS\CreateEmployeeRequest;
use App\Http\Requests\HRIS\EditEmployeeRequest;
use App\Http\Resources\EmployeeResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class EmployeeController extends ApiController
{
    /**
     * Get All Employees (Admin & HR)
     */
    public function index(): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRoleName(RoleName::Admin->value) && ! $user->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $query = Employee::with(['user']);
        if ($user->hasRoleName(RoleName::HRPersonnel->value)) {
            $query->whereHas('user', function ($builder) {
                $builder->whereDoesntHave('roles', function ($roleBuilder) {
                    $roleBuilder->whereIn('name', [
                        RoleName::Admin->value,
                        RoleName::HRPersonnel->value,
                    ]);
                });
            });
        }

        $employees = $query->orderBy('l_name')->get();

        return $this->ok(
            'Employees data fetched successfully.',
            EmployeeResource::collection($employees)
        );
    }

    /**
     * Add new Employee
     */
    public function create(
        CreateEmployeeRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail
    ): JsonResponse {
        $employeeData = $request->validated();
        $employee = null;
        $user = null;

        $allowedMultipleRoles = [RoleName::Carpenter->value, RoleName::Painter->value];

        $selectedRoles = Role::with('permissions')->whereIn('id', $employeeData['roles'])->get();
        if (count($employeeData['roles']) > 1) {
            $selectedRoleNames = $selectedRoles->pluck('name')->toArray();

            $invalidRoles = array_diff($selectedRoleNames, $allowedMultipleRoles);
            if (count($invalidRoles) > 0) {
                return $this->badRequest('The selected roles are invalid');
            }

        }

        if (! empty($employeeData['permissions'])) {
            $rolePermissionIds = $selectedRoles->flatMap(fn ($role) => $role->permissions->pluck('id'))->unique()->toArray();

            $invalidPermissions = array_diff($employeeData['permissions'], $rolePermissionIds);

            if (count($invalidPermissions) > 0) {
                return $this->badRequest('Invalid permission(s)');
            }

        }

        try {
            DB::transaction(function () use ($employeeData, &$employee, &$user) {
                $tmpPass = Str::random(64);
                $user = User::create([
                    'email' => $employeeData['email'],
                    'password' => Hash::make($tmpPass),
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
                    'contact_number' => $phone->formatNational(),
                    'address' => trim($employeeData['address']),
                ]);

                if (count($employeeData['roles']) > 1) {
                    $roles = [];
                    for ($i = 0; $i < count($employeeData['roles']); $i++) {
                        $roles[$employeeData['roles'][$i]] = ['default' => $i === 0 ? true : false];
                    }

                    $user->roles()->attach($roles);
                } else {
                    $user->roles()->attach($employeeData['roles']);
                }
                if (array_key_exists('permissions', $employeeData)) {
                    $user->permissions()->attach($employeeData['permissions']);
                }
            });
        } catch (Throwable $error) {
            // for debugging purpose
            \Illuminate\Log\log($error);

            return $this->internalServerError();
        }

        $token = $generateToken->execute($user, TokenType::Setup->value);

        $employee->load('user.roles');
        $roles = $user->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles, $employee->f_name);

        return $this->created('Employee added successfully.', new EmployeeResource($employee));
    }

    /**
     * Get Employee Details
     */
    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest();
        }

        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->notFound('Employee not found.');
        }

        return $this->ok(
            'Employee data fetched successfully.',
            new EmployeeResource($employee)
        );
    }

    /**
     * Edit Employee Details
     */
    public function update(EditEmployeeRequest $request, string $id)
    {
        $data = $request->validated();
        $employee = Employee::find($id);

        if (! $employee) {
            return $this->badRequest();
        }

        if (strtolower(trim($employee->user->email)) !== strtolower(trim($data['email']))) {
            if (User::where('email', strtolower(trim($data['email'])))->exists()) {
                return $this->unprocessableEntity([
                    'errors' => [
                        'email' => ['Email already exists.'],
                    ],
                ]);
            }
            try {
                DB::transaction(function () use ($employee, $data) {
                    $employee->user()->update([
                        'email' => $data['email'],
                        'active_role' => null,
                        'email_verified_at' => null,
                    ]);

                    $activeToken = $employee->user->userTokens()
                        ->where('expires_at', '>', now())
                        ->whereNull('used_at')
                        ->first();

                    $activeToken?->update([
                        'expires_at' => now(),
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
            'contact_number' => $phone->formatNational(),
            'address' => strtolower(trim($data['address'])),
        ]);

        return $this->ok('Employee updated successfully', new EmployeeResource($employee->fresh()->load('user')));
    }
}
