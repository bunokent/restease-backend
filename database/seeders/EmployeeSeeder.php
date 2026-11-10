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
         * Build a deterministic, high-resolution PNG signature for an employee.
         *
         * One fluid, elegant autograph drawn with a matte black fountain pen —
         * thick downstrokes, thin upstrokes. The pattern is the same for
         * everyone: two tall, sweeping, overlapping vertical loops on the left,
         * flowing down into a wavy cursive "m" / "w" in the middle, then
         * crossing to the right in a wide, elegant horizontal loop that ends in
         * a distinct dot. It is deliberately a little asymmetrical so it reads
         * as a real hand, and each employee gets their own subtle variation
         * (seeded by their name, so the same name always renders the same).
         *
         * Rendered on a transparent background and drawn at 2x before being
         * downscaled, so the edges are smooth and anti-aliased. The result is a
         * base64 PNG data URL — exactly what the app stores for a captured
         * e-signature. No names are drawn.
         */
        $makeSignature = function (string $name): string {
            // A compact, roughly square canvas — the autograph is not a long
            // horizontal strip.
            $width = 480;
            $height = 440;
            $ss = 2; // supersample factor for smooth, anti-aliased edges

            // Draw on a transparent canvas at 2x, then downscale alpha intact.
            $image = imagecreatetruecolor($width * $ss, $height * $ss);
            imagealphablending($image, false);
            imagesavealpha($image, true);
            $clear = imagecolorallocatealpha($image, 0, 0, 0, 127);
            imagefill($image, 0, 0, $clear);
            imagealphablending($image, true);
            imageantialias($image, true);

            // Matte black fountain-pen ink.
            $ink = imagecolorallocatealpha($image, 16, 16, 18, 0);

            // Deterministic per-name randomness keeps every signature unique
            // while still looking the same on every seed run.
            mt_srand(crc32($name));

            /** Sample a cubic Bézier into a list of points. */
            $cubic = function (array $p0, array $p1, array $p2, array $p3, int $steps): array {
                $points = [];

                for ($i = 1; $i <= $steps; $i++) {
                    $t = $i / $steps;
                    $m = 1 - $t;
                    $points[] = [
                        $m * $m * $m * $p0[0] + 3 * $m * $m * $t * $p1[0] + 3 * $m * $t * $t * $p2[0] + $t * $t * $t * $p3[0],
                        $m * $m * $m * $p0[1] + 3 * $m * $m * $t * $p1[1] + 3 * $m * $t * $t * $p2[1] + $t * $t * $t * $p3[1],
                    ];
                }

                return $points;
            };

            /**
             * Sample a segment densely enough (~1.6px apart) that consecutive
             * stamps overlap into one continuous pen line.
             */
            $dense = function (array $p0, array $p1, array $p2, array $p3) use ($cubic): array {
                $chord = sqrt(($p3[0] - $p0[0]) ** 2 + ($p3[1] - $p0[1]) ** 2)
                    + sqrt(($p1[0] - $p0[0]) ** 2 + ($p1[1] - $p0[1]) ** 2)
                    + sqrt(($p3[0] - $p2[0]) ** 2 + ($p3[1] - $p2[1]) ** 2);

                return $cubic($p0, $p1, $p2, $p3, max(24, (int) round($chord / 1.6)));
            };

            /** Nudge a control point so no two signatures share a shape. */
            $jitter = function (array $point, int $amplitude = 5): array {
                return [
                    $point[0] + mt_rand(-$amplitude, $amplitude),
                    $point[1] + mt_rand(-$amplitude, $amplitude),
                ];
            };

            // One unbroken gesture: two tall overlapping loops on the left, the
            // wavy "m" / "w" middle, then the wide right flourish. Each segment
            // chains from where the previous one ended.
            $cursor = $jitter([86, 350]);
            $segments = [
                [[78, 262], [92, 150], [118, 92]],      // up the left of loop 1
                [[136, 60], [162, 70], [166, 126]],     // over the top of loop 1
                [[170, 200], [168, 296], [152, 348]],   // down, crossing the baseline
                [[138, 384], [122, 312], [140, 230]],   // bottom of loop 1, back up
                [[150, 194], [162, 118], [186, 88]],    // up into loop 2 (overlaps loop 1)
                [[204, 58], [228, 70], [232, 126]],     // over the top of loop 2
                [[236, 200], [232, 296], [216, 350]],   // down, crossing the baseline
                [[202, 384], [186, 312], [204, 232]],   // bottom of loop 2, back up
                [[216, 270], [236, 342], [258, 310]],   // wavy "m" / "w" — dip
                [[276, 284], [288, 224], [306, 256]],   // rise
                [[322, 286], [338, 342], [358, 312]],   // dip
                [[376, 286], [388, 226], [400, 210]],   // rise into the flourish
                [[424, 184], [462, 198], [454, 242]],   // wide loop — out and over
                [[446, 288], [396, 306], [344, 292]],   // wide loop — down and back
                [[312, 284], [402, 292], [450, 270]],   // sweep out to the right
            ];

            $points = [];

            foreach ($segments as [$c1, $c2, $end]) {
                $bend1 = $jitter($c1);
                $bend2 = $jitter($c2);
                $target = $jitter($end);

                foreach ($dense($cursor, $bend1, $bend2, $target) as $point) {
                    $points[] = $point;
                }

                $cursor = $target;
            }

            // Centre the mark, let the baseline waver slightly and add a fine
            // hand tremor.
            $xs = array_column($points, 0);
            $ys = array_column($points, 1);
            $shiftX = $width / 2 - (min($xs) + max($xs)) / 2;
            $shiftY = $height / 2 - (min($ys) + max($ys)) / 2;

            foreach ($points as $i => $point) {
                $x = $point[0] + $shiftX;

                $points[$i][0] = $x + sin($x * 0.03) * 0.6;
                $points[$i][1] = $point[1] + $shiftY
                    + sin($x * 0.035) * 1.2
                    + sin($x * 0.09 + 1.7) * 0.5;
            }

            // Ink the gesture: thick downstrokes, thin upstrokes, a little
            // heavier through turns, and the nib skipping faintly on a fast
            // upstroke.
            $count = count($points);
            $skip = 0;

            for ($i = 0; $i < $count; $i++) {
                $prev = $points[max(0, $i - 1)];
                $next = $points[min($count - 1, $i + 1)];
                $cur = $points[$i];

                $dy = $next[1] - $prev[1];
                $downStroke = $dy > 0;

                // Curvature — 0 on a straight run, up to 2 at a hard turn.
                $pdx = $cur[0] - $prev[0];
                $pdy = $cur[1] - $prev[1];
                $ndx = $next[0] - $cur[0];
                $ndy = $next[1] - $cur[1];
                $pl = max(0.0001, sqrt($pdx * $pdx + $pdy * $pdy));
                $nl = max(0.0001, sqrt($ndx * $ndx + $ndy * $ndy));
                $cos = (($pdx / $pl) * ($ndx / $nl)) + (($pdy / $pl) * ($ndy / $nl));
                $turn = 1 - max(-1.0, min(1.0, $cos));

                $progress = $i / max(1, $count - 1);
                $pressure = 1.0
                    + ($downStroke ? 0.8 : -0.6)     // thick down, thin up
                    + ($turn * 0.30)
                    + sin($progress * 16.0) * 0.07
                    + (mt_rand(-26, 26) / 1000);

                // Taper the lead-in and the tail to a fine point.
                $taper = min(
                    1.0,
                    $i / 30,
                    ($count - 1 - $i) / 40,
                );
                $pressure *= 0.30 + 0.70 * $taper;

                $radius = max(0.55, $pressure * 0.95);

                if ($skip > 0) {
                    $skip--;

                    continue;
                }

                if (! $downStroke && $radius < 1.6 && mt_rand(0, 1000) < 5) {
                    $skip = 1;

                    continue;
                }

                $diameter = max(3, (int) round($radius * 2 * $ss));
                imagefilledellipse($image, (int) round($cur[0] * $ss), (int) round($cur[1] * $ss), $diameter, $diameter, $ink);

                // A touch heavier where the pen slows into a turn.
                if ($turn > 1.15 && $radius > 1.4) {
                    $pool = (int) round($radius * 1.35 * $ss);
                    imagefilledellipse($image, (int) round($cur[0] * $ss), (int) round($cur[1] * $ss), $pool, $pool, $ink);
                }
            }

            // A distinct, deliberate dot at the end of the flourish.
            $end = $points[$count - 1];
            $dotX = (int) round(($end[0] + 12) * $ss);
            $dotY = (int) round(($end[1] - 2) * $ss);
            $dot = (int) round(8 * $ss);

            for ($pass = 0; $pass < 3; $pass++) {
                imagefilledellipse($image, $dotX, $dotY, $dot, $dot, $ink);
            }

            // Downscale to the final resolution, preserving the alpha channel so
            // the edges come out smooth and anti-aliased.
            $final = imagecreatetruecolor($width, $height);
            imagealphablending($final, false);
            imagesavealpha($final, true);
            $clear = imagecolorallocatealpha($final, 0, 0, 0, 127);
            imagefill($final, 0, 0, $clear);
            imagecopyresampled($final, $image, 0, 0, 0, 0, $width, $height, $width * $ss, $height * $ss);

            ob_start();
            imagepng($final);
            $contents = ob_get_clean();
            imagedestroy($image);
            imagedestroy($final);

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

            // Small advances — never more than ₱500 so payroll can settle them
            // without the deduction ever swallowing a week's net pay.
            $advances = [
                RoleName::Driver->value => 300,
                RoleName::Carpenter->value => 500,
                RoleName::Painter->value => 400,
                RoleName::Designer->value => 450,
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
