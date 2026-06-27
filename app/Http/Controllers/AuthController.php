<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UserRequests\LoginUserRequest;
use App\Http\Requests\UserRequests\PasswordResetLinkRequest;
use App\Http\Requests\UserRequests\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Models\Employee;
use App\Models\Role;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController extends ApiController
{
    /**
     * ========== GET REQUESTS ==========
     */
    public function getUser(Request $request): JsonResponse {
        return $this->ok("User fetched successful.", new UserResource($request->user()));
    }

    /**
     * ========== POST REQUESTS ==========
     */

    public function loginUser(LoginUserRequest $request): JsonResponse
    {
        $loginData = $request->validated();

        $credentials = [
            'email' => $loginData['email'],
            'password' => $loginData['password']
        ];

        if (! Auth::attempt($credentials)) {
            return $this->unauthorized('Invalid credentials.');
        }

        $employee = Employee::where('user_id', Auth::id())->first();

        if (! $employee) {
            Auth::logout();
            return $this->unauthorized('Invalid credentials.');
        }

        $role = Role::find($loginData['role']);

        if (! $employee->hasRole($loginData['role']) || !$role) {
            Auth::logout();
            return $this->unauthorized('Invalid credentials.');
        }

        $employee->user->update(['active_role' => $role->name]);

        session()->regenerate();

        // for postman line of code
        $token = Auth::user()->createToken('access-token')->plainTextToken;
        return $this->ok("Login successful.", $token);
    }

    public function logoutUser(): JsonResponse
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        return $this->noContent();
    }

    public function requestPasswordReset(PasswordResetLinkRequest $request): JsonResponse
    {
        $email = ($request->validated())['email'];
        $user = User::where('email', $email)->first();

        if (! $user) {
            return $this->ok('Please check your email for password reset link.');
        }

        UserToken::where('user_id', $user->id)
            ->where('type', 'forgot_password')
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->update(['expires_at' => now()]);

        $token = $this->generateToken($user->id, 'forgot_password');

        $verificationLink = route('user.forgot_password', ['token' => $token]);

        return $this->ok('Please check your email for password reset link.', ['verification_link' => $verificationLink]);
    }

    public function validateSetupLink(Request $request): JsonResponse
    {
        $token = $request->query('token');
        $userToken = UserToken::where('token', $token)->where('expires_at', '>', now())->whereNull('used_at')->first();

        if (! $userToken) {
            return $this->unauthorized('Token missing, invalid, or expired.');
        }

        return $this->noContent();
    }

    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $data = $request->validated();


        $userToken = UserToken::where('token', $data['token'])
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->first();

        if (! $userToken) {
            return $this->unauthorized('Invalid or expired token.');
        }

        $user = $this->resetPassword($userToken->user_id, $data['password']);

        if (! $user) {
            return $this->unauthorized('Invalid or expired token.');
        }

        $userToken->update(['used_at' => now()]);

        return $this->ok('Password updated successful.');
    }

    /**
     * ========== HELPER FUNCTIONS ==========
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

    public function resetPassword(string $id, string $password): ?User
    {
        $user = User::find($id);

        if (! $user) {
            return null;
        }

        $user->update(['password' => Hash::make($password)]);

        return $user;
    }
}
