<?php

namespace App\Http\Controllers\PlanManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Http\Resources\ServicePackageResource;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class ServicePackageController extends ApiController
{
    public function index(): JsonResponse
    {
        try {
            $servicePackages = ServicePackage::with(['casket', 'inclusions'])->get();

            return $this->ok('Service packages fetched successfully',
                ServicePackageResource::collection($servicePackages)
            );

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

    //    public function updateServicePackage(UpdateServicePackageRequest $request, int $id): JsonResponse
    //    {
    // //return logic waley pa
    //    }

    //    public function show(ServicePackage $servicePackage): JsonResponse
    //    {
    //        $servicePackage->load(['casket', 'inclusions']);
    //
    //        return response()->json([
    //            'data' => new ServicePackageResource($servicePackage),
    //            'message' => 'Service package retrieved successfully',
    //        ]);
    //    }
    //
    //    public function update(
    //        Request $request,
    //        ServicePackage $servicePackage
    //    ): JsonResponse {
    //        $data = $request->all();
    //        $inclusions = $data['inclusions'] ?? [];
    //        unset($data['inclusions']);
    //
    //        DB::transaction(function () use ($servicePackage, $data, $inclusions) {
    //            $servicePackage->update($data);
    //
    //            if (! empty($inclusions)) {
    //                $servicePackage->inclusions()->delete();
    //
    //                foreach ($inclusions as $inclusion) {
    //                    $servicePackage->inclusions()->create([
    //                        'name' => $inclusion['name'],
    //                        'description' => $inclusion['description'] ?? null,
    //                    ]);
    //                }
    //            }
    //        });
    //
    //        $servicePackage->load(['casket', 'inclusions']);
    //
    //        return response()->json([
    //            'data' => new ServicePackageResource($servicePackage),
    //            'message' => 'Service package updated successfully',
    //        ]);
    //    }
    //
    //    public function destroy(ServicePackage $servicePackage): JsonResponse
    //    {
    //        $servicePackage->delete();
    //
    //        return response()->json([
    //            'message' => 'Service package deleted successfully',
    //        ]);
    //    }
}
