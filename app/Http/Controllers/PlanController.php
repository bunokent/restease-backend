<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateInclusionRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Services\PlanService;
use Illuminate\Http\JsonResponse;

class PlanController extends ApiController
{
    public function __construct(
        private readonly PlanService $planService
    ) {}

    // Create Service Package
    public function createServicePackage(CreateServicePackageRequest $request): JsonResponse
    {
        $data = $request->validated();

        $servicePackageData = collect($data)
            ->except('inclusions')
            ->toArray();

        $inclusions = $data['inclusions'];

        $response = $this->planService->create($servicePackageData, $inclusions);

        return $this->created($response->getMessage(), $response->getData());
    }

    // Update Service Package
    public function updateServicePackage(int $id, UpdateServicePackageRequest $request): JsonResponse
    {
        $data = $request->validated();

        $servicePackageData = collect($data)
            ->except('inclusions')
            ->toArray();

        $response = $this->planService->updateServicePackage($id, $servicePackageData);

        if (! $response->getSuccess()) {
            return $this->notFound('Service Package not found');
        }

        return $this->ok($response->getMessage(), $response->getData());
    }

    // Update Service Package Status
    public function updateServicePackageStatus(int $id, string $status): JsonResponse
    {
        $response = $this->planService->updateServicePackageStatus($id, $status);

        if (! $response->getSuccess()) {
            return $this->notFound('Service Package not found');
        }

        return $this->ok($response->getMessage(), $response->getData());
    }

    // Update Service Package Inclusions
    public function updateInclusion(int $id, UpdateInclusionRequest $request): JsonResponse
    {
        $data = $request->validated();

        $response = $this->planService->updateInclusion($id, $data);

        if (! $response->getSuccess()) {
            return $this->notFound('Inclusion not found');
        }

        return $this->ok($response->getMessage(), $response->getData());
    }
}
