<?php

namespace Database\Seeders;

use App\Enums\Roles;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RoleSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $roles = array_map(fn ($case) => [
            'name' => $case->value,
            'created_at' => now(),
        ], Roles::cases());

        Role::insert($roles);
    }
}
