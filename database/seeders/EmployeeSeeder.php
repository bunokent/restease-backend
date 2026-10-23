<?php

namespace Database\Seeders;

use App\Actions\GenerateEmployeeCode;
use App\Enums\RoleName;
use App\Models\EducationalBackground;
use App\Models\Employee;
use App\Models\EmployeeReferral;
use App\Models\License;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class EmployeeSeeder extends Seeder
{
    public function run(): void
    {
        $roles = Role::with('permissions')->get()->keyBy('name');

        if ($roles->isEmpty()) {
            $this->command->error('No roles found. Please run RoleSeeder first.');

            return;
        }

        $roleEnumValues = array_column(RoleName::cases(), 'value');
        $codeAction = new GenerateEmployeeCode();
        $createdEmployees = [];

        $attainmentLevels = [
            'None',
            'Elementary',
            'High School',
            'Senior High School',
            'Vocational',
            'College',
            'Post Graduate',
        ];

        $seedEducation = function ($employee, $attainment) {
            switch ($attainment) {
                case 'None':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'None',
                    ]);
                    break;
                case 'Elementary':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'Elementary',
                        'institution' => 'Springfield Elementary School',
                        'start_year' => 2000,
                        'end_year' => 2006,
                        'honors' => 'With Honors',
                    ]);
                    break;
                case 'High School':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'High School',
                        'institution' => 'Springfield High School',
                        'start_year' => 2006,
                        'end_year' => 2010,
                        'honors' => 'With Honors',
                    ]);
                    break;
                case 'Senior High School':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'Senior High School',
                        'strand' => 'STEM',
                        'institution' => 'Springfield Senior High School',
                        'start_year' => 2010,
                        'end_year' => 2012,
                        'honors' => 'High Honors',
                    ]);
                    break;
                case 'Vocational':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'Vocational',
                        'degree_or_program' => 'Certificate in Culinary Arts',
                        'field_of_study' => 'Culinary',
                        'institution' => 'ABC Technical Institute',
                        'start_year' => 2012,
                        'end_year' => 2014,
                        'honors' => 'Best in Practical',
                    ]);
                    break;
                case 'College':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'College',
                        'degree_or_program' => 'Bachelor',
                        'field_of_study' => 'Information Technology',
                        'institution' => 'University of the Philippines',
                        'start_year' => 2014,
                        'end_year' => 2018,
                        'honors' => 'Cum Laude',
                    ]);
                    break;
                case 'Post Graduate':
                    EducationalBackground::create([
                        'employee_id' => $employee->id,
                        'highest_attainment' => 'Post Graduate',
                        'degree_or_program' => "Master's",
                        'field_of_study' => 'Business Administration',
                        'institution' => 'Harvard University',
                        'start_year' => 2018,
                        'end_year' => 2020,
                        'honors' => 'With Highest Honors',
                    ]);
                    break;
            }
        };

        DB::transaction(function () use ($roles, $roleEnumValues, $codeAction, &$createdEmployees, $attainmentLevels, $seedEducation) {
            // --- 1. Create 10 random employees with a single random role each ---
            for ($i = 0; $i < 10; $i++) {
                $sex = fake()->randomElement(['male', 'female']);
                $firstName = fake()->firstName($sex);
                $lastName = fake()->lastName();

                $user = User::create([
                    'email' => fake()->unique()->safeEmail(),
                    'password' => Hash::make('123'),
                ]);

                $employee = Employee::create([
                    'user_id' => $user->id,
                    'code' => $codeAction->execute(),
                    'f_name' => $firstName,
                    'l_name' => $lastName,
                    'm_name' => fake()->lastName(),
                    'sex' => $sex,
                    'dob' => fake()->dateTimeBetween('-65 years', '-18 years')->format('Y-m-d'),
                    'civil_status' => fake()->randomElement(['single', 'married', 'widowed', 'separated']),
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                ]);

                $createdEmployees[] = $employee;

                // Seed Educational Background covering all levels
                $attainment = $attainmentLevels[$i % count($attainmentLevels)];
                $seedEducation($employee, $attainment);

                // Seed License
                if ($i % 2 === 0) {
                    License::create([
                        'employee_id' => $employee->id,
                        'license_name' => 'Professional Driver License',
                        'issuing_authority' => 'LTO',
                        'license_number' => 'N01-' . fake()->numerify('########'),
                        'date_issued' => '2020-01-01',
                        'expiry_date' => '2025-01-01',
                        'status' => 'Active',
                    ]);
                }

                // Pick 1 random role
                $selectedRoleName = fake()->randomElement($roleEnumValues);
                $role = $roles->get($selectedRoleName);

                if (! $role) {
                    continue;
                }

                // Attach role as default
                $user->roles()->attach($role->id, ['default' => true]);

                // Attach ALL permissions that belong to that role directly to the user
                $permissionIds = $role->permissions->pluck('id')->toArray();
                if (! empty($permissionIds)) {
                    $user->permissions()->sync($permissionIds);
                }

                // Set active_role so the user logs into the correct context
                $user->update(['active_role' => $role->name]);
            }

            // --- 2. Demo user per role (excluding client) with all its permissions ---
            $emailPrefixes = [
                RoleName::Admin->value => 'admin',
                RoleName::HRPersonnel->value => 'hr',
                RoleName::Frontdesk->value => 'frontdesk',
                RoleName::PropertyCustodian->value => 'pc',
                RoleName::Carpenter->value => 'carpenter',
                RoleName::Painter->value => 'painter',
                RoleName::Designer->value => 'designer',
                RoleName::Driver->value => 'driver',
                RoleName::Rider->value => 'rider',
            ];

            $demoIndex = 0;
            foreach ($emailPrefixes as $roleValue => $emailLocal) {
                $role = $roles->get($roleValue);

                if (! $role) {
                    $this->command->warn("Role '{$roleValue}' not found. Skipping {$emailLocal}@gmail.com.");

                    continue;
                }

                if (User::where('email', "{$emailLocal}@gmail.com")->exists()) {
                    continue;
                }

                $sex = fake()->randomElement(['male', 'female']);
                $firstName = fake()->firstName($sex);
                $lastName = fake()->lastName();

                $user = User::create([
                    'email' => "{$emailLocal}@gmail.com",
                    'password' => Hash::make('123'),
                    'active_role' => $roleValue,
                ]);

                $employee = Employee::create([
                    'user_id' => $user->id,
                    'code' => $codeAction->execute(),
                    'f_name' => $firstName,
                    'l_name' => $lastName,
                    'm_name' => fake()->lastName(),
                    'sex' => $sex,
                    'dob' => fake()->dateTimeBetween('-65 years', '-18 years')->format('Y-m-d'),
                    'civil_status' => fake()->randomElement(['single', 'married', 'widowed', 'separated']),
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                ]);

                $createdEmployees[] = $employee;

                // Seed Educational Background
                $attainment = $attainmentLevels[$demoIndex % count($attainmentLevels)];
                $seedEducation($employee, $attainment);
                $demoIndex++;

                $user->markEmailAsVerified();
                $user->roles()->attach($role->id, ['default' => true]);

                $permissionIds = $role->permissions->pluck('id')->toArray();
                if (! empty($permissionIds)) {
                    $user->permissions()->sync($permissionIds);
                }

                $this->command->info(
                    "Created demo user: {$emailLocal}@gmail.com ({$roleValue}) with "
                    .count($permissionIds).' permission(s).'
                );
            }

            // --- 3. Seed Referrals (Internal and External) ---
            foreach ($createdEmployees as $index => $employee) {
                // Internal referral (if there are other employees)
                if (count($createdEmployees) > 1) {
                    $otherEmployees = array_filter($createdEmployees, fn($e) => $e->id !== $employee->id);
                    if (!empty($otherEmployees)) {
                        $referredEmployee = fake()->randomElement($otherEmployees);
                        EmployeeReferral::create([
                            'employee_id' => $employee->id,
                            'type' => 'internal',
                            'referred_employee_id' => $referredEmployee->id,
                            'referral_name' => null,
                            'referral_contact_number' => null,
                        ]);
                    }
                }

                // External referral
                EmployeeReferral::create([
                    'employee_id' => $employee->id,
                    'type' => 'external',
                    'referred_employee_id' => null,
                    'referral_name' => fake()->name(),
                    'referral_contact_number' => '09181234567',
                ]);
            }
        });
    }
}
