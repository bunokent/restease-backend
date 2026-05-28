<?php

namespace App\Services;

use App\Models\User;
use App\Support\Result;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Login User
     *
     * @param  array{ email: string, password: string }  $userData
     */
    public function login(array $userData): Result
    {
        $user = User::where('email', $userData['email'])->first();

        if (! $user) {
            return Result::isFail('Invalid credentials.');
        }

        if (! Hash::check($userData['password'], $user->password)) {

            return Result::isFail('Invalid credentials.');
        }

        $token = $user->createToken('auth-token')->plainTextToken;

        return Result::isOk('Login successful.', ['user' => $user, 'token' => $token]);
    }

    /**
     * Logout User
     */
    public function logout(User $user): Result
    {
        $user->currentAccessToken()->delete();

        return Result::isOk();
    }
}
