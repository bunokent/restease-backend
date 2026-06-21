<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\UserRequests\LoginUserRequest;
use App\Http\Requests\UserRequests\PasswordResetLinkRequest;
use App\Http\Requests\UserRequests\UpdatePasswordRequest;
use App\Http\Resources\UserResource;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends ApiController
{
    public function __construct(
        private readonly UserService $userService
    ) {}

    /**
     * Login User
     */
    public function loginUser(LoginUserRequest $request): JsonResponse
    {
        $loginData = $request->validated();

        $response = $this->userService->login($loginData);

        if (! $response->getSuccess()) {
            return $this->unauthorized($response->getMessage());
        }

        return $this->ok($response->getMessage());
    }

    /**
     * Logout Current User
     */
    public function logoutUser(): JsonResponse
    {
        $response = $this->userService->logout();

        return $this->ok($response->getMessage());
    }

    /**
     * Request Password Reset (Forgot Password)
     */
    public function requestPasswordReset(PasswordResetLinkRequest $request): JsonResponse
    {
        $resetData = $request->validated();
        $response = $this->userService->sendPasswordRestLink($resetData['email']);

        return $this->ok($response->getMessage(), $response->getData());
    }

    /**
     * Validate Token for Setup / Forgot Password Links
     */
    public function validateSetupLink(Request $request): JsonResponse
    {
        $response = $this->userService->validateToken($request->query('token'));

        if (! $response->getSuccess()) {
            return $this->notFound($response->getMessage());
        }

        return $this->noContent();
    }

    /**
     * Setup / Forgot Password
     */
    public function updatePassword(UpdatePasswordRequest $request): JsonResponse
    {
        $setupData = $request->validated();

        $response = $this->userService->updateUserPassword([
            'token' => $setupData['token'],
            'password' => $setupData['password'],
        ]);

        if (! $response->getSuccess()) {
            return $this->badRequest($response->getMessage());
        }

        return $this->ok($response->getMessage());
    }

    public function getUser(Request $request): JsonResponse
    {
        return $this->ok('User fetched successful.', new UserResource($request->user()));
    }
}
