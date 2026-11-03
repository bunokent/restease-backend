<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\GenerateToken;
use App\Actions\SendVerificationEmail;
use App\Enums\RoleName;
use App\Enums\TokenType;
use App\Http\Requests\Authentication\ChangePasswordRequest;
use App\Http\Requests\Authentication\LoginUserRequest;
use App\Http\Requests\Authentication\PasswordResetLinkRequest;
use App\Http\Requests\Authentication\SwitchRoleRequest;
use App\Http\Requests\Authentication\UpdatePasswordRequest;
use App\Http\Requests\Authentication\ValidateTokenRequests;
use App\Http\Requests\Authentication\VerifyEmailRequest;
use App\Mail\ChangePasswordMail;
use App\Mail\ForgotPasswordMail;
use App\Mail\PostSetupMail;
use App\Mail\ResetPasswordMail;
use App\Models\Role;
use App\Models\User;
use App\Models\UserToken;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

class AuthController extends ApiController
{
    /**
     * ========== GET REQUESTS ==========
     */

    /**
     * Get current user info
     */
    public function getUser(Request $request): JsonResponse
    {
        $user = $request->user();
        $user->load(['employee', 'client', 'roles' => function ($query) {
            $query->wherePivot('default', true)->get();
        }, 'permissions']);

        return $this->ok('User fetched successful.', $user);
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
            'password' => $loginData['password'],
        ];

        if (! Auth::attempt($credentials)) {
            return $this->unauthorized('Invalid credentials.');
        }

        $user = Auth::user();

        if (! $user->hasVerifiedEmail()) {
            return $this->unauthorized('Invalid credentials.');
        }

        $role = $user->roles()->wherePivot('default', true)->first();
        if (! $role) {
            Auth::logout();

            return $this->unauthorized('Invalid credentials.');
        }

        $user->update([
            'active_role' => $role->name,
            'active_role_display' => $role->display_name,
        ]);

        session()->regenerate();

        if ($user->active_role === RoleName::Client->value) {
            $token = Auth::user()->createToken('access-token')->plainTextToken;

            return $this->ok('Login successful.', ['token' => $token]);
        }

        $token = Auth::user()->createToken('access-token')->plainTextToken;

        return $this->ok('Login Successful', $token);
    }

    /**
     * Logout current user
     */
    public function logoutUser(): JsonResponse
    {
        Auth::user()->update([
            'active_role' => null,
            'active_role_display' => null,
        ]);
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
    ): JsonResponse {
        $email = $request->validated()['email'];

        $user = User::with('employee', 'client', 'roles')->whereNull('email_verified_at')->where('email', $email)->first();

        $token = $generateToken->execute($user, TokenType::Setup->value);

        $roles = $user->roles->pluck('name')->toArray();

        $sendVerificationEmail->execute($user, $token, $roles, $user->firstName());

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

        $url = config('app.frontend_url').'/auth/reset-password?token='.$token.'&token_type='.TokenType::ForgotPassword->value;

        Mail::to($email)->send(new ForgotPasswordMail($url));

        return $this->ok('Please check your email for password reset link.');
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

        $user = $userToken->load([
            'user:id,email',
            'user.employee:id,f_name,user_id',
            'user.client:id,f_name,user_id',
            'user.roles',
        ])->user;

        if (! $user) {
            $userToken->update(['used_at' => now()]);

            return $this->badRequest();
        }

        $user->update(['password' => Hash::make($data['password'])]);
        $userToken->update(['used_at' => now()]);

        $firstName = $user->firstName();

        if ($data['token_type'] === TokenType::Setup->value) {
            $user->markEmailAsVerified();
            $mail = new PostSetupMail(
                $user->updated_at,
                $firstName,
                config('app.frontend_login_url'),
                $user->roles->pluck('name')->all(),
            );
        } else {
            $mail = new ResetPasswordMail($user->updated_at, $firstName, config('app.frontend_login_url'));
        }

        Mail::to($user->email)->send($mail);

        return $this->ok('Password updated successfully.');
    }

    /**
     * Change the authenticated user's password after confirming the current one.
     */
    public function changePassword(ChangePasswordRequest $request): JsonResponse
    {
        $data = $request->validated();
        $user = $request->user();

        if (! Hash::check($data['current_password'], (string) $user->password)) {
            return $this->unprocessableEntity([
                'errors' => ['current_password' => ['The current password is incorrect.']],
            ]);
        }

        if (Hash::check($data['password'], (string) $user->password)) {
            return $this->unprocessableEntity([
                'errors' => ['password' => ['Your new password must be different from your current password.']],
            ]);
        }

        try {
            $user->update(['password' => $data['password']]);

            // A password change invalidates any previously issued bearer tokens
            // so a leaked token can no longer be used against the account. The
            // current SPA session (cookie-based) is left untouched.
            $user->tokens()->delete();

            try {
                Mail::to($user->email)->send(new ChangePasswordMail(
                    $user->updated_at,
                    $user->firstName(),
                    config('app.frontend_login_url'),
                ));
            } catch (Throwable $mailThrowable) {
                // The password is already changed - a failed notification email
                // must never turn the successful change into an error response.
                Log::warning('Failed to send password change confirmation email', [
                    'user_id' => $user->id,
                    'message' => $mailThrowable->getMessage(),
                ]);
            }

            return $this->ok('Password changed successfully.');
        } catch (Throwable $throwable) {
            Log::error('Failed to change password', [
                'user_id' => $user->id,
                'message' => $throwable->getMessage(),
            ]);

            return $this->internalServerError('Something went wrong while changing your password.');
        }
    }

    public function switchRole(SwitchRoleRequest $request): JsonResponse
    {
        $data = $request->validated();

        $role = Role::find($data['role']);
        if (! $role) {
            return $this->notFound('Role not found');
        }

        $user = Auth::user();

        if (! $user->hasRoleName($role->name)) {
            return $this->badRequest("You don't have this role");
        }

        $user->update([
            'active_role' => $role->name,
            'active_role_display' => $role->display_name,
        ]);

        return $this->ok('Switch role successful');
    }

    public function getUserRoles(): JsonResponse
    {
        $roles = Auth::user()->roles()->get();

        return $this->ok('User Roles fetch successfully', $roles);
    }
}
