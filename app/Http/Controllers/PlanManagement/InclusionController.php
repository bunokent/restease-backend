<?php

namespace App\Http\Controllers\PlanManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\CreateInclusionRequest;
use App\Http\Requests\PlanRequests\UpdateInclusionRequest;
use App\Http\Resources\InclusionResource;
use App\models\Inclusion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class InclusionController extends ApiController
{
    public function index(): JsonResponse
    {
        try {
            $inclusions = Inclusion::orderBy('name', 'asc')->get();

            return $this->ok('Inclusion retrieved successfully', [
                'inclusions' => InclusionResource::collection($inclusions),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to create service package: '.$e->getMessage());
        }

    }

    public function createInclusion(CreateInclusionRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();

            $inclusion = DB::transaction(function () use ($data) {
                return Inclusion::create($data);
            });

            return $this->created('Inclusion created successfully', [
                'inclusion' => new InclusionResource($inclusion),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to create inclusion: '.$e->getMessage());
        }
    }

    public function updateInclusion(UpdateInclusionRequest $request, int $id): JsonResponse
    {
        $data = $request->validated();

        try {
            $inclusion = DB::transaction(function () use ($id, $data) {
                $inclusion = Inclusion::find($id);

                if (! $inclusion) {
                    throw new \Exception('Inclusion not found');
                }

                $inclusion->update($data);

                return $inclusion;
            });

            return $this->ok('Inclusion updated successfully', [
                'inclusion' => new InclusionResource($inclusion),
            ]);

        } catch (Throwable $e) {
            if ($e->getMessage() === 'Inclusion not found') {
                return $this->notFound('Inclusion not found');
            }

            return $this->dump('Failed to update inclusion: '.$e->getMessage());
        }
    }

    public function deleteInclusion(int $id): JsonResponse
    {
        try {
            $inclusion = Inclusion::find($id)
                ->delete();

            return $this->ok('Inclusion deleted successfully');
        } catch (Throwable $e) {
            return $this->dump('Failed to delete inclusion: '.$e->getMessage());
        }
    }
}
