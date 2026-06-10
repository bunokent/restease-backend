<?php

namespace App\Services;

use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\UserToken;
use App\Support\Result;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserService
{
    /**
     * Login User
     *
     * @param  array{ email: string, password: string, role: int }  $userData
     */
    public function login(array $userData): Result
    {
        $credentials = [
            'email' => $userData['email'],
            'password' => $userData['password']
        ];

        if (! Auth::attempt($credentials)) {
            return Result::isFail('Invalid credentials.');
        }

        $employee = Employee::where('user_id', Auth::id())->first();

        if (! $employee) {
            Auth::logout();
            return Result::isFail('Invalid credentials.');
        }

        $role = Role::find($userData['role']);

        if (!$employee->hasRole($userData['role']) || !$role) {
            Auth::logout();
            return Result::isFail('Invalid credentials.');
        }

        $employee->user->update(['active_role' => $role->name]);

        session()->regenerate();

        return Result::isOk("Login successful.");
    }

    /**
     * Logout User
     */
    public function logout(): Result
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        return Result::isOk("Logout successful.");
    }

    /**
     * Validate Token
     */
    public function validateToken(string $token): Result
    {
        $userToken = UserToken::where('token', $token)->where('expires_at', '>', now())->whereNull('used_at')->first();

        if (! $userToken) {
            return Result::isFail('Invalid or expired token.');
        }

        return Result::isOk('Token verification successful.');
    }

    /**
     * Setup/Reset User Password
     *
     * @param array{
     * token: string,
     * password: string
     * } $userData
     */
    public function updateUserPassword(array $userData): Result
    {

        $userToken = UserToken::where('token', $userData['token'])
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->first();

        if (! $userToken) {
            return Result::isFail('Invalid or expired token.');
        }

        $user = $this->updatePassword($userToken->user_id, $userData['password']);

        if (! $user) {
            return Result::isFail('Invalid or expired token.');
        }

        $userToken->update(['used_at' => now()]);

        return Result::isOk('Password updated successful.');
    }

    /**
     * Send Forgot Password Link
     */
    public function sendPasswordRestLink(string $email): Result
    {
        $user = User::where('email', $email)->first();

        if (! $user) {
            return Result::isOk('Please check your email for password reset link.');

        }

        UserToken::where('user_id', $user->id)
            ->where('type', 'forgot_password')
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->update(['expires_at' => now()]);

        $token = $this->generateToken($user->id, 'forgot_password');

        $verificationLink = route('user.forgot_password', ['token' => $token]);

        return Result::isOk('Please check your email for password reset link.', ['verification_link' => $verificationLink]);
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
     * Update User Password
     */
    public function updatePassword(string $id, string $password): ?User
    {
        $user = User::find($id);

        if (! $user) {
            return null;
        }

        $user->update(['password' => Hash::make($password)]);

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
