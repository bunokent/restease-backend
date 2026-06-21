<?php

namespace App\Services;

use App\Http\Resources\InclusionResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Inclusion;
use App\Models\ServicePackage;
use App\Support\Result;

class PlanService
{
    // Create new Service Package with Inclusions
    public function create(array $servicePackageData, array $inclusionData): Result
    {
        $servicePackage = ServicePackage::create($servicePackageData);

        $inclusions = [];
        foreach ($inclusionData as $inclusion) {
            $inclusions[] = Inclusion::create(array_merge($inclusion, ['service_package_id' => $servicePackage->id]));
        }

        return Result::isOk('Service Package created successfully', [
            'service_package' => new ServicePackageResource($servicePackage),
            'inclusions' => InclusionResource::collection($inclusions),
        ]);
    }

    // Update Service Package
    public function updateServicePackage(int $id, array $servicePackageData): Result
    {
        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return Result::isFail('Service Package not found');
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

        return Result::isOk('Service Package updated successfully');
    }

    // Update Service Package Status
    public function updateServicePackageStatus(int $id, string $status): Result
    {
        $servicePackage = ServicePackage::find($id);

        if (! $servicePackage) {
            return Result::isFail('Service Package not found');
        }

        $servicePackage->status = $status;
        $servicePackage->save();

        return Result::isOk('Service Package status updated successfully');
    }

    // Update Inclusions of a Service Package
    public function updateInclusion(int $id, array $inclusionData): Result
    {
        $inclusion = Inclusion::find($id);

        if (! $inclusion) {
            return Result::isFail('Inclusion not found');
        }

        $inclusion->fill([
            'name' => $inclusionData['name'] ?? $inclusion->name,
            'description' => $inclusionData['description'] ?? $inclusion->description,
        ]);

        $inclusion->save();

        return Result::isOk('Inclusion updated successfully');
    }

    // Add Inclusion to a Service Package
    public function addInclusion(int $servicePackageId, array $inclusionData): ?Result
    {
        $servicePackage = ServicePackage::find($servicePackageId);

        if (! $servicePackage) {
            return Result::isFail('Service Package not found');
        }

        $inclusion = Inclusion::create(array_merge($inclusionData, ['service_package_id' => $servicePackageId]));

        return Result::isOk('Inclusion added successfully', new InclusionResource($inclusion));
    }
}
