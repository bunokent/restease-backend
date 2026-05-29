<?php

namespace App\Http\Controllers;

use App\Http\Requests\AuthRequests\LoginUserRequest;
use App\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends ApiController
{
    public function __construct(
        private readonly UserService $userService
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

    public function validateSetupLink(Request $request): JsonResponse
    {
        if (! $request->filled('token')) {
            return $this->badRequest();
        }

        $response = $this->userService->validateToken($request->query('token'));

        if (! $response->getSuccess()) {
            return $this->notFound();
        }

        return $this->ok($response->getMessage(), $response->getData());
    }
}
