<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Resources\RoleResource;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApiController
{
    protected function base(string $message, mixed $data, int $statusCode): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
        ], $statusCode);
    }

    protected function minimal_base(string $message, int $statusCode): JsonResponse
    {
        return response()->json([
            'message' => $message,
        ], $statusCode);
    }

    protected function empty_base(int $statusCode): JsonResponse
    {
        return response()->json([], $statusCode);
    }

    protected function decide_response(?string $message, mixed $data, int $statusCode): JsonResponse
    {

        if ($data === null && $message === null) {
            return $this->empty_base($statusCode);
        }

        if ($data === null) {
            return $this->minimal_base($message, $statusCode);
        }

        return $this->base($message, $data, $statusCode);
    }

    /**
     *  =============== SUCCESS RESPONSE ===============
     */
    protected function ok(string $message , mixed $data = null): JsonResponse
    {
        return $this->decide_response($message, $data, Response::HTTP_OK);
    }

    protected function created(string $message, mixed $data = null): JsonResponse
    {
        return $this->decide_response($message, $data, Response::HTTP_CREATED);
    }

    protected function noContent(): JsonResponse
    {
        return $this->decide_response(null, null, Response::HTTP_NO_CONTENT);
    }

    /**
     *  =============== FAILED RESPONSE  ===============
     */
    protected function forbidden(?string $message = null): JsonResponse
    {
        return $this->decide_response($message ?? 'Forbidden', null, Response::HTTP_FORBIDDEN);
    }

    protected function badRequest(?string $message = null): JsonResponse
    {
        return $this->decide_response($message ?? 'Bad Request', null, Response::HTTP_BAD_REQUEST);
    }

    protected function unauthorized(?string $message = null): JsonResponse
    {
        return $this->decide_response($message ?? 'Unauthorized', null, Response::HTTP_UNAUTHORIZED);
    }

    protected function notFound(?string $message = null): JsonResponse
    {
        return $this->decide_response($message ?? 'Not Found', null, Response::HTTP_NOT_FOUND);
    }

    protected function internalServerError(?string $message = null): JsonResponse
    {
        return  $this->decide_response($message ?? 'Internal Server Error', null, Response::HTTP_INTERNAL_SERVER_ERROR);
    }

    protected function requestTimeout(?string $message = null): JsonResponse
    {
        return  $this->decide_response($message ?? 'Request Timeout', null, Response::HTTP_REQUEST_TIMEOUT);
    }

    protected function unprocessableEntity(mixed $data): JsonResponse
    {
        return response()->json($data, Response::HTTP_UNPROCESSABLE_ENTITY);
    }
    /**
     *  =============== META REQUESTS  ===============
     */
    public function getRoles(Request $request): JsonResponse
    {
        $roles = Role::all();
        return $this->ok("RoleName retrieved successfully.", RoleResource::collection($roles));
    }

    /**
     *  =============== DEBUG REQUESTS  ===============
     */
    public function dump(mixed $data): JsonResponse
    {
        return response()->json([
            'debug' => $data
        ]);
    }
}
