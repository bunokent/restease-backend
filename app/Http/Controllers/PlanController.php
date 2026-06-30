<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\PlanRequests\CreateClientRequest;
use App\Http\Requests\PlanRequests\CreateInclusionRequest;
use App\Http\Requests\PlanRequests\CreateServicePackageRequest;
use App\Http\Requests\PlanRequests\UpdateInclusionRequest;
use App\Http\Requests\PlanRequests\UpdateServicePackageRequest;
use App\Http\Resources\ClientResource;
use App\Http\Resources\InclusionResource;
use App\Http\Resources\ServicePackageResource;
use App\Models\Client;
use App\Models\Inclusion;
use App\Models\ServicePackage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class PlanController extends ApiController
{
    /**
     * ======== SERVICE PACKAGE MANAGEMENT =======
     * */

    // Create Service Package
    public function createServicePackage(CreateServicePackageRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $result = DB::transaction(function () use ($data) {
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

                return [
                    'servicePackage' => $servicePackage,
                    'inclusions' => $inclusions,
                ];
            });

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }

        return $this->created('Service Package created successfully', [
            'service_package' => new ServicePackageResource($result['servicePackage']),
            'inclusions' => InclusionResource::collection($result['inclusions']),
        ]);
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

    /**
     * ===== CLIENT DATA MANAGEMENT =====
     **/

    // Add Client Data
    public function createClient(CreateClientRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $client = Client::create($data);
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }

        return $this->created('Client created successfully', [
            'client' => new ClientResource($client),
        ]);
    }

    // Update Client Data
    public function updateClient(CreateClientRequest $request): JsonResponse {}
}
