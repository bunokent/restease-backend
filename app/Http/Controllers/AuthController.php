<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\TokenType;
use App\Http\Requests\AuthRequests\LoginUserRequest;
use App\Http\Requests\AuthRequests\PasswordResetLinkRequest;
use App\Http\Requests\AuthRequests\UpdatePasswordRequest;
use App\Http\Requests\AuthRequests\ValidateTokenRequests;
use App\Http\Requests\HRISRequests\VerifyEmailRequest;
use App\Http\Resources\Auth\UserInfoResource;
use App\Mail\ForgotPasswordEmail;
use App\Models\Employee;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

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
        $user->load('employee');

        return $this->ok("User fetched successful.", new UserInfoResource($user));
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

        if (! $employee->hasRoleName($loginData['role'])) {
            Auth::logout();
            return $this->unauthorized('Invalid credentials.');
        }

        $employee->user->update(['active_role' => $loginData['role']]);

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

        $token = $generateToken->execute($user, TokenType::Setup->value);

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
            ->where('type', TokenType::ForgotPassword->value)
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->update(['expires_at' => now()]);

        $token = $generateToken->execute($user, TokenType::ForgotPassword->value);

        $url = config('app.frontend_url') . '/auth/reset-password?token=' . $token . '&token_type=' . TokenType::ForgotPassword->value;

        Mail::to($email)->send(new ForgotPasswordEmail($url));

        return $this->ok("Please check your email for password reset link.");
    }

    /**
     * Validate both setup and forgot password token via link parameter
     */
    public function validateToken(ValidateTokenRequests $request): JsonResponse
    {
        $data = $request->validated();

        $userToken = UserToken::where('token', $data['token'])
            ->where('type', $data['token_type'])
            ->where('expires_at', '>', now())
            ->whereNull('used_at')->first();

        if (! $userToken) {
            return $this->badRequest();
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
            ->where('type', $data['token_type'])
            ->where('expires_at', '>', now())
            ->whereNull('used_at')
            ->first();

        if (! $userToken) {
            return $this->badRequest();
        }

        $this->resetPassword($userToken->user_id, $data['password']);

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
