<?php

namespace Database\Seeders;

use App\Actions\GenerateEmployeeCode;
use App\Enums\RoleName;
use App\Models\CashAdvanceRequest;
use App\Models\EducationalBackground;
use App\Models\Employee;
use App\Models\EmployeeReferral;
use App\Models\License;
use App\Models\Role;
use App\Models\User;
use Carbon\Carbon;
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
        $codeAction = new GenerateEmployeeCode;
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

        /**
         * Build a deterministic, human-like PNG signature for an employee.
         *
         * The shape is a flowing cursive similar to a handwritten "fl": a long
         * shallow connecting stroke, two tall loops that cross it, and a short
         * finishing tail with a dot. The name seeds the randomness, so every
         * employee gets a unique signature while the same name always renders
         * the same. The result is a base64 PNG data URL — exactly what the app
         * stores for a captured e-signature. No names are drawn on the image.
         */
        $makeSignature = function (string $name): string {
            $width = 600;
            $height = 200;

            $image = imagecreatetruecolor($width, $height);
            imagealphablending($image, false);
            imagesavealpha($image, true);

            $transparent = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefill($image, 0, 0, $transparent);
            imagealphablending($image, true);

            $ink = imagecolorallocate($image, 17, 24, 39);
            imagesetthickness($image, 4);

            /** Sample a quadratic Bézier curve into a list of points. */
            $quad = function (array $from, array $control, array $to, int $steps): array {
                $points = [];

                for ($i = 0; $i <= $steps; $i++) {
                    $t = $i / $steps;
                    $m = 1 - $t;
                    $points[] = [
                        $m * $m * $from[0] + 2 * $m * $t * $control[0] + $t * $t * $to[0],
                        $m * $m * $from[1] + 2 * $m * $t * $control[1] + $t * $t * $to[1],
                    ];
                }

                return $points;
            };

            /** Sample a rotated ellipse arc into a list of points. */
            $ellipse = function (float $cx, float $cy, float $rx, float $ry, float $rotationDeg, float $startDeg, float $endDeg, int $steps): array {
                $points = [];
                $rotation = deg2rad($rotationDeg);

                for ($i = 0; $i <= $steps; $i++) {
                    $t = $i / $steps;
                    $angle = deg2rad($startDeg + ($endDeg - $startDeg) * $t);
                    $ex = cos($angle) * $rx;
                    $ey = sin($angle) * $ry;
                    $points[] = [
                        $cx + $ex * cos($rotation) - $ey * sin($rotation),
                        $cy + $ex * sin($rotation) + $ey * cos($rotation),
                    ];
                }

                return $points;
            };

            /** Connect a list of points into a single stroke. */
            $stroke = function (array $points) use ($image, $ink): void {
                for ($i = 1; $i < count($points); $i++) {
                    imageline(
                        $image,
                        (int) $points[$i - 1][0],
                        (int) $points[$i - 1][1],
                        (int) $points[$i][0],
                        (int) $points[$i][1],
                        $ink,
                    );
                }
            };

            // Deterministic per-name randomness keeps every signature unique
            // while still looking the same on every seed run.
            mt_srand(crc32($name));

            $baseline = 118;
            $tailX = mt_rand(548, 590);

            // Long shallow connecting stroke from the far left out to the tail.
            $stroke(array_merge(
                $quad([18, $baseline + 34], [200, $baseline + 6], [330, $baseline - 4], 36),
                $quad([330, $baseline - 4], [470, $baseline + 14], [$tailX, $baseline - 8], 30),
            ));

            // Two tall loops crossing the stroke — a flowing, "fl"-like cursive.
            foreach ([[mt_rand(230, 250), mt_rand(70, 84)], [mt_rand(360, 382), mt_rand(64, 78)]] as $center) {
                $stroke($ellipse(
                    $center[0],
                    $center[1],
                    mt_rand(26, 34),
                    mt_rand(74, 90),
                    mt_rand(-16, -4),
                    90,
                    90 + mt_rand(320, 338),
                    54,
                ));
            }

            // Finishing dot.
            imagefilledellipse(
                $image,
                $tailX + mt_rand(12, 22),
                ($baseline - 8) + mt_rand(-8, 4),
                7,
                7,
                $ink,
            );

            ob_start();
            imagepng($image);
            $contents = ob_get_clean();
            imagedestroy($image);

            mt_srand();

            return 'data:image/png;base64,'.base64_encode((string) $contents);
        };

        DB::transaction(function () use ($roles, $roleEnumValues, $codeAction, &$createdEmployees, $attainmentLevels, $seedEducation, $makeSignature) {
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
                    'employment_status' => 'active',
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                    'signature' => $makeSignature("{$firstName} {$lastName}"),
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
                        'license_number' => 'N01-'.fake()->numerify('########'),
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
                RoleName::Embalmer->value => 'embalmer',
            ];

            $demoIndex = 0;
            $demoEmployees = [];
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
                    'employment_status' => 'active',
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                    'signature' => $makeSignature("{$firstName} {$lastName}"),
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

                $demoEmployees[$roleValue] = $employee;

                $this->command->info(
                    "Created demo user: {$emailLocal}@gmail.com ({$roleValue}) with "
                    .count($permissionIds).' permission(s).'
                );
            }

            // --- 3. Seed cash advances for the task-based payroll roles ---
            //
            // A paid-out, still-outstanding advance (payment_status = ongoing)
            // gives payroll a real deduction to pick up when a period is synced.
            $reviewer = $demoEmployees[RoleName::Admin->value]
                ?? $demoEmployees[RoleName::HRPersonnel->value]
                ?? null;

            $advances = [
                RoleName::Driver->value => 3000,
                RoleName::Carpenter->value => 5000,
                RoleName::Painter->value => 4000,
                RoleName::Designer->value => 4500,
            ];

            $advanceSequence = 1;

            foreach ($advances as $roleValue => $amount) {
                $employee = $demoEmployees[$roleValue] ?? null;

                if ($employee === null) {
                    continue;
                }

                CashAdvanceRequest::create([
                    'advance_number' => 'CAR-'.str_pad((string) $advanceSequence, 8, '0', STR_PAD_LEFT),
                    'employee_id' => $employee->id,
                    'advance_amount' => $amount,
                    'required_date' => Carbon::now()->toDateString(),
                    'status' => 'completed',
                    // Outstanding, so payroll draws it down on the next sync.
                    'payment_status' => 'ongoing',
                    'reviewed_by' => $reviewer?->id,
                    'reviewed_at' => Carbon::now(),
                    'actual_released_amount' => $amount,
                    'released_at' => Carbon::now()->toDateString(),
                    'form_generated_at' => Carbon::now(),
                    'form_generated_by' => $reviewer?->id,
                    'completed_at' => Carbon::now(),
                    'completed_by' => $reviewer?->id,
                    'remarks' => 'Seeded cash advance for the payroll deduction demo.',
                ]);

                $advanceSequence++;
            }

            // --- 4. Seed Referrals (Internal and External) ---
            foreach ($createdEmployees as $index => $employee) {
                // Internal referral (if there are other employees)
                if (count($createdEmployees) > 1) {
                    $otherEmployees = array_filter($createdEmployees, fn ($e) => $e->id !== $employee->id);
                    if (! empty($otherEmployees)) {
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
