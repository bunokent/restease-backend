<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Employee;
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

        DB::transaction(function () use ($roles, $roleEnumValues) {
            // --- 1. Create 10 random employees with a single random role each ---
            for ($i = 0; $i < 10; $i++) {
                $sex = fake()->randomElement(['male', 'female']);
                $firstName = fake()->firstName($sex);
                $lastName = fake()->lastName();

                $user = User::create([
                    'email' => fake()->unique()->safeEmail(),
                    'password' => Hash::make('123'),
                ]);

                Employee::create([
                    'user_id' => $user->id,
                    'f_name' => $firstName,
                    'l_name' => $lastName,
                    'm_name' => fake()->lastName(),
                    'sex' => $sex,
                    'dob' => fake()->dateTimeBetween('-65 years', '-18 years')->format('Y-m-d'),
                    'civil_status' => fake()->randomElement(['single', 'married', 'widowed', 'separated']),
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                ]);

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
                // ClientSeeder owns client@gmail.com
            ];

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

                Employee::create([
                    'user_id' => $user->id,
                    'f_name' => $firstName,
                    'l_name' => $lastName,
                    'm_name' => fake()->lastName(),
                    'sex' => $sex,
                    'dob' => fake()->dateTimeBetween('-65 years', '-18 years')->format('Y-m-d'),
                    'civil_status' => fake()->randomElement(['single', 'married', 'widowed', 'separated']),
                    'contact_number' => '09171234567',
                    'address' => fake()->address(),
                ]);

                $user->markEmailAsVerified();
                // Role (default = true)
                $user->roles()->attach($role->id, ['default' => true]);

                // All permissions belonging to that role, attached directly to the user
                $permissionIds = $role->permissions->pluck('id')->toArray();
                if (! empty($permissionIds)) {
                    $user->permissions()->sync($permissionIds);
                }

                $this->command->info(
                    "Created demo user: {$emailLocal}@gmail.com ({$roleValue}) with "
                    .count($permissionIds).' permission(s).'
                );
            }
        });
    }
}
