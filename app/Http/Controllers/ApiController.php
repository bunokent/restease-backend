<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ApiController
{
    protected function base(mixed $data, string $message, int $statusCode): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'message' => $message,
        ], $statusCode);
    }

    protected function ok(mixed $data, string $message): JsonResponse
    {
        return $this->base($data, $message, Response::HTTP_OK);
    }

    protected function created(string $message, mixed $data = null): JsonResponse
    {
        return $this->base($data, $message, Response::HTTP_CREATED);
    }

    protected function forbidden(string $message, mixed $data = null): JsonResponse
    {
        return $this->base($data, $message, Response::HTTP_FORBIDDEN);
    }
}
