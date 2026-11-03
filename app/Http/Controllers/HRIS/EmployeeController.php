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
use App\Models\Certificate;
use App\Models\EducationalBackground;
use App\Models\Employee;
use App\Models\EmployeeReferral;
use App\Models\License;
use App\Models\Role;
use App\Models\User;
use App\Support\EmployeeRoleFilter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
    public function index(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user->hasRoleName(RoleName::Admin->value) && ! $user->hasRoleName(RoleName::HRPersonnel->value)) {
            return $this->unauthorized();
        }

        $search = trim((string) $request->query('search', ''));
        $roleId = EmployeeRoleFilter::roleId($request);

        $base = Employee::query();
        EmployeeRoleFilter::applyVisibility($base, $user);

        // ── Stats ─────────────────────────────────────────────────────────
        $stats = [
            'total' => (clone $base)->count(),
            'active' => (clone $base)->where('employment_status', 'active')->count(),
            'resigned' => (clone $base)->where('employment_status', 'resigned')->count(),
            'terminated' => (clone $base)->where('employment_status', 'terminated')->count(),
        ];
        // ──────────────────────────────────────────────────────────────────

        $query = (clone $base)->with('user')->orderBy('l_name');

        if ($search !== '') {
            $query->whereRaw('LOWER(f_name) LIKE ?', [strtolower($search).'%']);
        }

        EmployeeRoleFilter::apply($query, $roleId);

        $employees = $query->paginate(8);
        $employees->setPath(config('app.frontend_url').'/employees');
        $employees->getCollection()->transform(
            fn ($employee) => (new EmployeeResource($employee))->resolve()
        );

        return $this->ok('Employees fetched successfully.', [
            ...$employees->toArray(),
            'stats' => $stats,
            'roles' => EmployeeRoleFilter::options($user),
        ]);
    }

    /**
     * Active employees whose account has not been verified yet — drives the
     * sidebar badge so HR / Admin can chase them up.
     */
    public function countUnverifiedActive(): JsonResponse
    {
        $count = Employee::where('employment_status', 'active')
            ->whereHas('user', fn ($query) => $query->whereNull('email_verified_at'))
            ->count();

        return $this->ok('Unverified active employees fetched successfully.', $count);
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

        if ($selectedRoles->count() !== count($employeeData['roles'])) {
            return $this->badRequest('The selected roles are invalid');
        }

        if (count($employeeData['roles']) > 1) {
            $selectedRoleNames = $selectedRoles->pluck('name')->toArray();
            $invalidRoles = array_diff($selectedRoleNames, $allowedMultipleRoles);

            if (count($invalidRoles) > 0) {
                return $this->badRequest('The selected roles are invalid');
            }
        }

        if (! empty($employeeData['permissions'])) {
            $rolePermissionIds = $selectedRoles
                ->flatMap(fn ($role) => $role->permissions->pluck('id'))
                ->unique()
                ->toArray();

            $invalidPermissions = array_diff($employeeData['permissions'], $rolePermissionIds);

            if (count($invalidPermissions) > 0) {
                return $this->badRequest('Invalid permission(s)');
            }
        }

        try {
            DB::transaction(function () use ($employeeData, &$employee, &$user) {
                $tmpPass = Str::random(64);

                $user = User::create([
                    'email' => strtolower(trim($employeeData['email'])),
                    'password' => Hash::make($tmpPass),
                ]);

                $phone = phone($employeeData['contact_number'], 'PH');

                $employee = Employee::create([
                    'user_id' => $user->id,
                    'f_name' => trim($employeeData['f_name']),
                    'l_name' => trim($employeeData['l_name']),
                    'm_name' => isset($employeeData['m_name']) && $employeeData['m_name'] !== null ? trim($employeeData['m_name']) : '',
                    'sex' => trim($employeeData['sex']),
                    'dob' => Carbon::parse($employeeData['dob'])->format('Y-m-d'),
                    'civil_status' => trim($employeeData['civil_status']),
                    'contact_number' => $phone->formatNational(),
                    'address' => strtolower(trim($employeeData['address'])),
                    'signature' => $employeeData['signature'] ?? null,
                ]);

                // An employee has at most one educational background, and it is
                // only stored when something was actually filled in.
                $edu = $employeeData['educational_background'] ?? [];

                if (! empty($edu['highest_attainment'])) {
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => $edu['highest_attainment'],
                        'degree_or_program' => $edu['degree_or_program'] ?? null,
                        'field_of_study' => $edu['field_of_study'] ?? null,
                        'strand' => $edu['strand'] ?? null,
                        'institution' => $edu['institution'] ?? null,
                        'start_year' => ! empty($edu['start_year']) ? (int) $edu['start_year'] : null,
                        'end_year' => ! empty($edu['end_year']) ? (int) $edu['end_year'] : null,
                        'honors' => $edu['honors'] ?? null,
                    ]);
                }

                if (! empty($employeeData['certificates']) && is_array($employeeData['certificates'])) {
                    foreach ($employeeData['certificates'] as $cert) {
                        if (empty($cert['certificate_name']) || empty($cert['issuing_organization'])) {
                            continue;
                        }
                        Certificate::create([
                            'employee_id' => $employee->id,
                            'certificate_name' => $cert['certificate_name'],
                            'issuing_organization' => $cert['issuing_organization'],
                            'date_issued' => $cert['date_issued'] ?? null,
                            'expiry_date' => $cert['expiry_date'] ?? null,
                            'credential_id' => $cert['credential_id'] ?? null,
                        ]);
                    }
                }

                if (! empty($employeeData['licenses']) && is_array($employeeData['licenses'])) {
                    foreach ($employeeData['licenses'] as $license) {
                        if (empty($license['license_name']) || empty($license['issuing_authority']) || empty($license['license_number'])) {
                            continue;
                        }
                        License::create([
                            'employee_id' => $employee->id,
                            'license_name' => $license['license_name'],
                            'issuing_authority' => $license['issuing_authority'],
                            'license_number' => $license['license_number'],
                            'date_issued' => $license['date_issued'] ?? null,
                            'expiry_date' => $license['expiry_date'] ?? null,
                            'status' => $license['status'] ?? 'Active',
                        ]);
                    }
                }

                if (! empty($employeeData['referrals']) && is_array($employeeData['referrals'])) {
                    foreach ($employeeData['referrals'] as $referral) {
                        if (empty($referral['type'])) {
                            continue;
                        }

                        if ($referral['type'] === 'internal') {
                            $referredId = $referral['referred_employee_id'] ?? null;
                            if (! $referredId) {
                                continue;
                            }
                            EmployeeReferral::create([
                                'employee_id' => $employee->id,
                                'type' => 'internal',
                                'referred_employee_id' => $referredId,
                                'referral_name' => null,
                                'referral_contact_number' => null,
                            ]);
                        } elseif ($referral['type'] === 'external') {
                            $name = trim($referral['referral_name'] ?? '');
                            $phone = trim($referral['referral_contact_number'] ?? '');
                            if ($name === '' || $phone === '') {
                                continue;
                            }
                            EmployeeReferral::create([
                                'employee_id' => $employee->id,
                                'type' => 'external',
                                'referred_employee_id' => null,
                                'referral_name' => $name,
                                'referral_contact_number' => $phone,
                            ]);
                        }
                    }
                }

                if (count($employeeData['roles']) > 1) {
                    $roles = [];
                    $first = true;

                    foreach ($employeeData['roles'] as $roleId) {
                        $roles[$roleId] = ['default' => $first];
                        $first = false;
                    }

                    $user->roles()->attach($roles);
                } else {
                    $user->roles()->attach($employeeData['roles']);
                }

                if (! empty($employeeData['permissions'])) {
                    $user->permissions()->attach($employeeData['permissions']);
                }
            });
        } catch (Throwable $error) {
            \Illuminate\Log\log($error->getMessage());

            return $this->internalServerError('Something went wrong.');
        }

        $token = $generateToken->execute($user, TokenType::Setup->value);

        $employee->load('user.roles', 'educationalBackground', 'certificates', 'licenses', 'referrals.referredEmployee');
        $roles = $user->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles, $employee->f_name);

        return $this->created('Employee added successfully.', new EmployeeResource($employee));
    }

    /**
     * The slice of every employee the referral picker needs: an internal
     * referral links to another employee, so the dialog only needs names.
     */
    public function referralOptions(): JsonResponse
    {
        $employees = Employee::query()
            ->orderBy('l_name')
            ->get(['id', 'code', 'f_name', 'm_name', 'l_name', 'employment_status']);

        return $this->ok('Employees fetched successfully.', [
            'employees' => $employees->map(fn (Employee $employee) => [
                'id' => $employee->id,
                'code' => $employee->code,
                'f_name' => $employee->f_name,
                'm_name' => $employee->m_name,
                'l_name' => $employee->l_name,
                'employment_status' => $employee->employment_status,
            ])->values(),
        ]);
    }

    /**
     * Get Employee Details
     */
    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest();
        }

        $employee = Employee::with('user', 'educationalBackground', 'certificates', 'licenses', 'referrals.referredEmployee')->find($id);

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
        $employee = Employee::with('user')->find($id);

        if (! $employee) {
            return $this->badRequest();
        }

        $newEmail = strtolower(trim($data['email']));
        $currentEmail = strtolower(trim($employee->user->email));
        $emailChanged = $currentEmail !== $newEmail;

        try {
            DB::transaction(function () use ($employee, $data, $emailChanged, $newEmail) {
                $user = $employee->user;

                if ($emailChanged) {
                    $user->email = $newEmail;
                    $user->active_role = null;
                }

                $shouldUnverify = $emailChanged
                    || in_array($data['employment_status'], ['resigned', 'terminated'], true);

                if ($shouldUnverify) {
                    $user->markEmailAsUnverified();
                }

                if ($emailChanged) {
                    $user->userTokens()
                        ->where('expires_at', '>', now())
                        ->whereNull('used_at')
                        ->update(['expires_at' => now()]);
                }

                $phone = phone(trim($data['contact_number']), 'PH');

                $employee->update([
                    'f_name' => trim($data['f_name']),
                    'l_name' => trim($data['l_name']),
                    'm_name' => trim($data['m_name'] ?? ''),
                    'sex' => trim($data['sex']),
                    'dob' => Carbon::parse($data['dob'])->format('Y-m-d'),
                    'civil_status' => trim($data['civil_status']),
                    'employment_status' => trim($data['employment_status']),
                    'contact_number' => $phone->formatNational(),
                    'address' => strtolower(trim($data['address'])),
                    // Only touch the signature when it was part of the payload,
                    // so clearing it (null) is possible without clobbering it on
                    // unrelated edits.
                    'signature' => array_key_exists('signature', $data)
                        ? $data['signature']
                        : $employee->signature,
                ]);

                $this->syncQualifications($employee, $data);
            });
        } catch (Throwable $throwable) {
            report($throwable);

            return $this->badRequest('Unable to update employee.');
        }

        return $this->ok(
            'Employee updated successfully',
            new EmployeeResource($employee->fresh()->load('user', 'educationalBackground', 'certificates', 'licenses', 'referrals.referredEmployee'))
        );
    }

    /**
     * Persist the education, certificate and license sections of the employee.
     *
     * The educational background is a single row: null removes it, an object
     * replaces it. Certificates and licenses are synced by id so a row that is
     * still present keeps its identity.
     *
     * @param  array<string, mixed>  $data
     */
    private function syncQualifications(Employee $employee, array $data): void
    {
        if (array_key_exists('educational_background', $data)) {
            $education = $data['educational_background'];

            if ($education === null || ! filled($education['highest_attainment'] ?? null)) {
                $employee->educationalBackground()->delete();
            } else {
                $attributes = [
                    'highest_attainment' => trim($education['highest_attainment']),
                    'degree_or_program' => $this->nullableString($education['degree_or_program'] ?? null),
                    'field_of_study' => $this->nullableString($education['field_of_study'] ?? null),
                    'strand' => $this->nullableString($education['strand'] ?? null),
                    'institution' => $this->nullableString($education['institution'] ?? null),
                    'start_year' => $this->nullableYear($education['start_year'] ?? null),
                    'end_year' => $this->nullableYear($education['end_year'] ?? null),
                    'honors' => $this->nullableString($education['honors'] ?? null),
                ];

                $existing = $employee->educationalBackground()->first();

                if ($existing) {
                    $existing->update($attributes);
                } else {
                    $employee->educationalBackground()->create($attributes);
                }
            }
        }

        if (array_key_exists('certificates', $data)) {
            $this->syncRows($employee->certificates(), $data['certificates'] ?? [], [
                'certificate_name',
                'issuing_organization',
                'date_issued',
                'expiry_date',
                'credential_id',
            ]);
        }

        if (array_key_exists('licenses', $data)) {
            $this->syncRows($employee->licenses(), $data['licenses'] ?? [], [
                'license_name',
                'issuing_authority',
                'license_number',
                'date_issued',
                'expiry_date',
                'status',
            ]);
        }

        if (array_key_exists('referrals', $data)) {
            $this->syncReferrals($employee, $data['referrals'] ?? []);
        }
    }

    /**
     * Replace the rows of a one-to-many qualification section, keeping the
     * rows that were submitted with an id.
     *
     * @param  HasMany<Certificate|License, Employee>  $relation
     * @param  array<int, array<string, mixed>>  $rows
     * @param  array<int, string>  $columns
     */
    private function syncRows(HasMany $relation, array $rows, array $columns): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $attributes = [];

            foreach ($columns as $column) {
                $attributes[$column] = $this->nullableString($row[$column] ?? null);
            }

            $id = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;
            $existing = $id !== null ? $relation->whereKey($id)->first() : null;

            if ($existing) {
                $existing->update($attributes);
                $keep[] = $existing->getKey();
            } else {
                $keep[] = $relation->create($attributes)->getKey();
            }
        }

        if ($keep === []) {
            $relation->delete();
        } else {
            $relation->whereNotIn('id', $keep)->delete();
        }
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        return trim((string) $value);
    }

    private function nullableYear(mixed $value): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        return (int) $value;
    }

    private function syncReferrals(Employee $employee, array $rows): void
    {
        $keep = [];

        foreach ($rows as $row) {
            $type = $row['type'] ?? null;

            if ($type === 'internal') {
                $referredId = $row['referred_employee_id'] ?? null;
                if (! $referredId) {
                    continue;
                }
                $referral = EmployeeReferral::firstOrCreate(
                    [
                        'employee_id' => $employee->id,
                        'type' => 'internal',
                        'referred_employee_id' => $referredId,
                    ],
                    [
                        'referral_name' => null,
                        'referral_contact_number' => null,
                    ]
                );
                $referral->update([
                    'referred_employee_id' => $referredId,
                    'referral_name' => null,
                    'referral_contact_number' => null,
                ]);
                $keep[] = $referral->getKey();
            } elseif ($type === 'external') {
                $name = $this->nullableString($row['referral_name'] ?? null);
                $phone = $this->nullableString($row['referral_contact_number'] ?? null);
                if (! $name || ! $phone) {
                    continue;
                }
                $id = isset($row['id']) && is_numeric($row['id']) ? (int) $row['id'] : null;
                $existing = $id !== null ? $employee->referrals()->whereKey($id)->first() : null;

                if ($existing) {
                    $existing->update([
                        'type' => 'external',
                        'referred_employee_id' => null,
                        'referral_name' => $name,
                        'referral_contact_number' => $phone,
                    ]);
                    $keep[] = $existing->getKey();
                } else {
                    $keep[] = EmployeeReferral::create([
                        'employee_id' => $employee->id,
                        'type' => 'external',
                        'referred_employee_id' => null,
                        'referral_name' => $name,
                        'referral_contact_number' => $phone,
                    ])->getKey();
                }
            }
        }

        if ($keep === []) {
            $employee->referrals()->delete();
        } else {
            $employee->referrals()->whereNotIn('id', $keep)->delete();
        }
    }
}
