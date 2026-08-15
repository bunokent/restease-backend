<?php

namespace App\Http\Controllers\ResourceManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\ChapelRequests\CreateChapelRequest;
use App\Http\Requests\ChapelRequests\updateChapelRequest;
use App\Http\Requests\ChapelRequests\updateChapelStatus;
use App\Http\Resources\ChapelResource;
use App\Models\Chapel;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class ChapelController extends ApiController
{
    public function createChapel(CreateChapelRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $chapel = DB::transaction(function () use ($data) {
                return Chapel::create($data);
            });

            return $this->created('Chapel created successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getChapelById(string $id): JsonResponse
    {
        try {
            $chapel = Chapel::findOrFail($id);

            return $this->ok('Chapel retrieved successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function getAllChapels(): JsonResponse
    {
        try {
            $chapels = Chapel::all();

            return $this->ok('Chapels retrieved successfully', [
                'chapels' => ChapelResource::collection($chapels),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }

    public function updateChapel(string $id, updateChapelRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            // Force status to always be available
            $data['status'] = 'available';

            $chapel = DB::transaction(function () use ($id, $data) {
                $chapel = Chapel::findOrFail($id);
                $chapel->update($data);

                return $chapel;
            });

            return $this->ok('Chapel updated successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            return $this->dump($error->getMessage());
        }
    }

    public function updateChapelStatus(string $id, updateChapelStatus $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $chapel = DB::transaction(function () use ($id, $data) {
                $chapel = Chapel::findOrFail($id);
                $chapel->update(['status' => $data['status']]);

                return $chapel;
            });

            return $this->ok('Chapel status updated successfully', [
                'chapel' => new ChapelResource($chapel),
            ]);

        } catch (Throwable $error) {
            // for debugging purpose
            return $this->dump($error->getMessage());
        }
    }
}
