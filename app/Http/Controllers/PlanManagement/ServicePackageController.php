<?php

namespace App\Http\Controllers\PlanManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Http\Resources\Manufacturing\CasketResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Casket;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

class ServicePackageController extends ApiController
{
    public function getCaskets(): JsonResponse
    {
        try {
            $caskets = Casket::orderBy('type')->get();

            return $this->ok('Caskets fetched successfully', CasketResource::collection($caskets));
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch caskets: '.$e->getMessage());
        }
    }

    public function index(): JsonResponse
    {
        try {
            $servicePackages = ServicePackage::with(['casket', 'inclusions'])->get();

            return $this->ok('Service packages fetched successfully', [
                'service_packages' => ServicePackageResource::collection($servicePackages),
            ]);

        } catch (Throwable $e) {
            return $this->dump('Failed to fetch service packages: '.$e->getMessage());
        }
    }

    public function createServicePackage(CreateServicePackageRequest $request): JsonResponse
    {
        try {
            $data = $request->validated();
            $inclusionIds = $data['inclusion_ids'] ?? [];
            unset($data['inclusion_ids']);

            $servicePackage = DB::transaction(function () use ($data, $inclusionIds) {
                $servicePackage = ServicePackage::create($data);
                $servicePackage->inclusions()->sync($inclusionIds);

                return $servicePackage;
            });

            $servicePackage->load(['casket', 'inclusions']);

            return $this->created('Service package created successfully', new ServicePackageResource($servicePackage));

        } catch (Throwable $e) {
            return $this->dump('Failed to create service package: '.$e->getMessage());
        }
    }

    public function getServicePackageById($id): JsonResponse
    {
        try {
            $servicePackage = ServicePackage::with(['casket', 'inclusions'])
                ->withCount('inclusions')
                ->findOrFail($id);

            return $this->ok(
                'Service package retrieved successfully',
                new ServicePackageResource($servicePackage)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch service package: '.$e->getMessage());
        }
    }

    public function updateServicePackage(UpdateServicePackageRequest $request, $id): JsonResponse
    {
        try {
            $servicePackage = ServicePackage::findOrFail($id);

            $validated = $request->validated();

            DB::transaction(function () use ($servicePackage, $validated) {
                // Pull inclusion_ids out so they don't get passed to update()
                $inclusionIds = $validated['inclusion_ids'] ?? null;
                unset($validated['inclusion_ids']);

                // Update the package fields
                $servicePackage->update($validated);

                // Sync inclusions if they were provided
                if ($inclusionIds !== null) {
                    $servicePackage->inclusions()->sync($inclusionIds);
                }
            });

            // Reload with fresh relationships
            $servicePackage->refresh()
                ->load(['casket', 'inclusions'])
                ->loadCount('inclusions');

            return $this->ok(
                'Service package updated successfully',
                new ServicePackageResource($servicePackage)
            );

        } catch (ValidationException $e) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (Throwable $e) {
            return $this->dump('Failed to update service package: '.$e->getMessage());
        }
    }

    public function updateServicePackageStatus($id, $status): JsonResponse
    {
        try {
            if (! in_array($status, ['active', 'inactive'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Invalid status. Allowed: active, inactive',
                ], 422);
            }

            $servicePackage = ServicePackage::findOrFail($id);

            $servicePackage->status = $status;
            $servicePackage->save();

            $servicePackage->load(['casket', 'inclusions']);

            return $this->ok(
                'Service package status updated successfully',
                new ServicePackageResource($servicePackage)
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to update service package status: '.$e->getMessage());
        }
    }

    public function deleteServicePackage($id): JsonResponse
    {
        try {
            $servicePackage = ServicePackage::findOrFail($id);
            $servicePackage->delete();

            return $this->ok('Service package deleted successfully');
        } catch (Throwable $e) {
            return $this->dump('Failed to delete service package: '.$e->getMessage());
        }
    }
}
