<?php

namespace App\Console\Commands;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

#[Signature('create:user')]
#[Description('Create user with employee details')]
class CreateUser extends Command
{
    /**
     * Execute the console command.
     */
    public function handle()
    {
        $email = $this->ask('Email');
        $password = $this->secret('Password');
        $roleInputs = explode(',', $this->ask('RoleName'));

        if (User::where('email', $email)->exists()) {
            $this->error('Email already exists.');

            return;
        }

        DB::transaction(function () use ($email, $password, $roleInputs) {
            $user = User::create([
                'email' => $email,
                'password' => Hash::make($password),
            ]);

            $user->markEmailAsVerified();

            $employee = Employee::create([
                'user_id' => $user->id,
                'f_name' => fake()->firstName(),
                'l_name' => fake()->lastName(),
                'm_name' => fake()->lastName(),
                'sex' => 'male',
                'dob' => fake()->date(),
                'civil_status' => 'single',
                'contact_number' => '09171234567',
                'address' => '58 Colon Street, Cebu City',
            ]);

            if (count($roleInputs) > 1) {
                $roles = [];
                for ($i = 0; $i < count($roleInputs); $i++) {
                    $r = Role::where('name', strtolower(trim($roleInputs[$i])))->firstOrFail();

                    $roles[$r->id] = ['default' => $i === 0 ? true : false];
                }

                $employee->roles()->attach($roles);
            } else {
                $r = Role::where('name', strtolower(trim($roleInputs[0])))->firstOrFail();
                $employee->roles()->attach([$r->id]);
            }
        });

        $this->info('User created successfully ✅');
    }
}
