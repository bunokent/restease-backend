<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

class EmployeeSeeder extends Seeder
{
    /**
     * @throws Throwable
     */
    public function run(): void
    {
        $roles = Role::all()->pluck('id', 'name')->toArray();

        if (empty($roles)) {
            $this->command->error('No roles found. Please run RoleSeeder first.');

            return;
        }

        $roleEnumValues = array_column(RoleName::cases(), 'value');

        DB::transaction(function () use ($roles, $roleEnumValues) {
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
                    'f_name' => $firstName,
                    'l_name' => $lastName,
                    'm_name' => fake()->lastName(),
                    'sex' => $sex,
                    'dob' => fake()->date(),
                    'civil_status' => fake()->randomElement(['single', 'married', 'divorced', 'widowed']),
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                ]);

                $selectedRoles = fake()->randomElements($roleEnumValues, fake()->numberBetween(1, 3));
                $employeeRoles = [];

                foreach ($selectedRoles as $roleName) {
                    if (isset($roles[$roleName])) {
                        $employeeRoles[] = [
                            'employee_id' => $employee->id,
                            'role_id' => $roles[$roleName],
                        ];
                    }
                }

                if (! empty($employeeRoles)) {
                    DB::table('employee_roles')->insert($employeeRoles);
                }
            }
        });

    }
}
