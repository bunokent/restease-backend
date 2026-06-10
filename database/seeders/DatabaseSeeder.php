<?php

namespace Database\Seeders;

use App\Enums\Roles;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();
        $roles = array_map(fn ($case) => [
            'name' => $case->value,
            'created_at' => now(),
        ], Roles::cases());

        Role::insert($roles);
    }
}
