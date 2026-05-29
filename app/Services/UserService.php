<?php

namespace App\Services;

use App\Models\User;
use App\Models\UserToken;
use App\Support\Result;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserService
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

    /**
     * Validate Token
     */
    public function validateToken(string $token): Result
    {
        $userToken = UserToken::where('token', $token)->where('expires_at', '>', now())->whereNull('used_at')->first();

        if (! $userToken) {
            return Result::isFail();
        }

        $userToken->used_at = now();
        $userToken->save();

        return Result::isOk('Token verification successful.', ['$user_id' => $userToken->user_id]);
    }

    /**
     * ========== HELPER FUNCTIONS ==========
     */

    /**
     * Create User
     *
     * @param array{
     * email: string,
     * password: string,
     * } $userData
     */
    public function create(array $userData): User
    {
        return User::create([
            'email' => $userData['email'],
            'password' => Hash::make($userData['password']),
        ]);
    }

    /**
     * Update Active Role
     */
    public function updateActiveRole(string $id, string $activeRole): ?User
    {
        $user = User::find($id);

        if (! $user) {
            return null;
        }

        $user->active_role = $activeRole;
        $user->save();

        return $user;
    }

    /**
     * Update User Password
     */
    public function updatePassword(string $id, string $password): ?User
    {
        $user = User::find($id);

        if (! $user) {
            return null;
        }

        $user->password = $password;
        $user->save();

        return $user;
    }

    /**
     * Generate Token [forgot_password | setup]
     */
    public function generateToken(string $id, string $tokenType): ?string
    {
        $user = User::find($id);

        if (! $user) {
            return null;
        }

        do {
            $token = Str::random(64);
        } while (UserToken::where('token', $token)->exists());

        UserToken::create([
            'user_id' => $user->id,
            'token' => $token,
            'type' => strtolower(trim($tokenType)),
            'expires_at' => now()->addMinutes(30),
        ]);

        return $token;
    }
}
