<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Http\Requests\AuthRequests\LoginUserRequest;
use App\Http\Requests\AuthRequests\PasswordResetLinkRequest;
use App\Http\Requests\AuthRequests\UpdatePasswordRequest;
use App\Http\Requests\HRISRequests\VerifyEmailRequest;
use App\Http\Resources\RoleResource;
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

    /**
     * Get current user info
     */
    public function getUser(Request $request): JsonResponse {
        $user = $request->user();
        $user->load('employee:id,f_name,l_name,m_name,user_id');

        return $this->ok("User fetched successful.", new UserResource($user));
    }

    /**
     * ========== POST REQUESTS ==========
     */

    /**
     * Login user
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

    /**
     * Logout current user
     */
    public function logoutUser(): JsonResponse
    {
        Auth::guard('web')->logout();

        session()->invalidate();
        session()->regenerateToken();

        return $this->noContent();
    }

    /**
     * Send verification link to the employee email
     */
    public function verifyEmail(
        VerifyEmailRequest $request,
        GenerateToken $generateToken,
        SendVerificationEmail $sendVerificationEmail,
    ): JsonResponse
    {
        $email = $request->validated()['email'];

        $user = User::with("employee.roles:id,name")->where('email', $email)->first();

        $token = $generateToken->execute($user, 'setup');

        $roles = $user->employee->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles);

        return $this->ok('Verification link has been sent.');
    }

    /**
     * Forgot Password
     */
    public function requestPasswordReset(PasswordResetLinkRequest $request, GenerateToken $generateToken): JsonResponse
    {
        $email = $request->validated()['email'];
        $user = User::where('email', $email)->first();

        if (! $user) {
            return $this->ok('Please check your email for password reset link.');
        }

        UserToken::where('user_id', $user->id)
            ->where('type', 'forgot_password')
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->update(['expires_at' => now()]);

        $token = $generateToken->execute($user, 'forgot_password');

        $verificationLink = route('user.forgot_password', ['token' => $token]);

        return $this->ok('Please check your email for password reset link.', ['verification_link' => $verificationLink]);
    }

    /**
     * Validate both setup and forgot password token via link parameter
     */
    public function validateLink(Request $request): JsonResponse
    {
        $token = $request->query('token');
        $userToken = UserToken::where('token', $token)->where('expires_at', '>', now())->whereNull('used_at')->first();

        if (! $userToken) {
            return $this->unauthorized('Token missing, invalid, or expired.');
        }

        return $this->noContent();
    }

    /**
     * Update the current user password
     */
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
