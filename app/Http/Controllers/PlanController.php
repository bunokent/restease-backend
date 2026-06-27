<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PlanRequests\CreateInclusionRequest;
use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateInclusionRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Http\Resources\InclusionResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Inclusion;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class PlanController extends ApiController
{
    // Create Service Package
    public function createServicePackage(CreateServicePackageRequest $request): JsonResponse
    {
        $data = $request->validated();

        $response = DB::transaction(function () use ($data) {
            $servicePackageData = collect($data)
                ->except('inclusions')
                ->toArray();

            $servicePackage = ServicePackage::create($servicePackageData);

            $inclusions = [];

            foreach ($data['inclusions'] as $inclusion) {
                $inclusions[] = Inclusion::create([
                    ...$inclusion,
                    'service_package_id' => $servicePackage->id,
                ]);
            }

            return $this->created('Service Package created successfully', [
                'service_package' => new ServicePackageResource($servicePackage),
                'inclusions' => InclusionResource::collection($inclusions),
            ]);
        });

        return $this->ok('Service Package created successfully');
    }

    // Update Service Package
    public function updateServicePackage(int $id, UpdateServicePackageRequest $request): JsonResponse
    {
        $servicePackageData = $request->validated();

        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $servicePackage->fill([
            'name' => $servicePackageData['name'] ?? $servicePackage->name,
            'description' => $servicePackageData['description'] ?? $servicePackage->description,
            'terms' => $servicePackageData['terms'] ?? $servicePackage->terms,
            'payment_frequency' => $servicePackageData['payment_frequency'] ?? $servicePackage->payment_frequency,
            'price' => $servicePackageData['price'] ?? $servicePackage->price,
            'base_price' => $servicePackageData['base_price'] ?? $servicePackage->base_price,
        ]);

        $servicePackage->save();

        return $this->ok('Service Package updated successfully');
    }

    // Update Service Package Status
    public function updateServicePackageStatus(int $id, string $status): JsonResponse
    {
        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $servicePackage->status = $status;
        $servicePackage->save();

        return $this->ok('Service Package status updated successfully');
    }

    // Update Service Package Inclusions
    public function updateInclusion(int $id, UpdateInclusionRequest $request): JsonResponse
    {
        $inclusionData = $request->validated();

        $inclusion = Inclusion::find($id);

        if (! $inclusion) {
            return $this->notFound('Inclusion not found');
        }

        $inclusion->fill([
            'name' => $inclusionData['name'] ?? $inclusion->name,
            'description' => $inclusionData['description'] ?? $inclusion->description,
        ]);

        $inclusion->save();

        return $this->ok('Inclusion updated successfully');
    }

    // Add additional Inclusion to a Service Package
    public function addInclusion(int $servicePackageId, CreateInclusionRequest $request): JsonResponse
    {
        $data = $request->validated();
        $servicePackage = ServicePackage::find($servicePackageId);

        if (! $servicePackage) {
            return $this->notFound('Service Package not found');
        }

        $inclusion = $servicePackage->inclusions()->create($data);

        return $this->created(
            'Inclusion added successfully',
            new InclusionResource($inclusion)
        );
    }
}
