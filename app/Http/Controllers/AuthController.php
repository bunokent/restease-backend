<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\AuthRequests\LoginUserRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends ApiController
{
    public function __construct(
        private readonly AuthService $userService
    ) {}

    public function loginUser(LoginUserRequest $request): JsonResponse
    {
        $loginData = $request->validated();

        $response = $this->userService->login($loginData);

        if (! $response->getSuccess()) {
            return $this->unauthorized($response->getMessage());
        }

        return $this->ok($response->getMessage(), $response->getData());
    }

    public function logoutUser(Request $request): JsonResponse
    {
        $this->userService->logout($request->user());

        return $this->noContent();
    }
}
