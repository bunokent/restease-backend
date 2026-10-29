<?php

namespace App\Http\Controllers\ResourceManagement;

use App\Http\Controllers\ApiController;
use App\Http\Requests\VehicleRequests\CreateVehicleRequest;
use App\Http\Requests\VehicleRequests\UpdateVehicleRequest;
use App\Http\Requests\VehicleRequests\UpdateVehicleStatusRequest;
use App\Http\Resources\VehicleResource;
use App\Models\Vehicle;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

class VehicleController extends ApiController
{
    public function index(): JsonResponse
    {
        try {
            $vehicles = Vehicle::orderBy('name')->get();

            return $this->ok('Vehicles retrieved successfully.', [
                'vehicles' => VehicleResource::collection($vehicles),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch vehicles: '.$e->getMessage());
        }
    }

    public function store(CreateVehicleRequest $request): JsonResponse
    {
        try {
            $vehicle = DB::transaction(function () use ($request) {
                return Vehicle::create($request->validated());
            });

            return $this->created(
                'Vehicle created successfully.',
                ['vehicle' => new VehicleResource($vehicle)]
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to create vehicle: '.$e->getMessage());
        }
    }

    public function show(string $id): JsonResponse
    {
        try {
            $vehicle = Vehicle::findOrFail($id);

            return $this->ok('Vehicle retrieved successfully.', [
                'vehicle' => new VehicleResource($vehicle),
            ]);
        } catch (Throwable $e) {
            return $this->dump('Failed to fetch vehicle: '.$e->getMessage());
        }
    }

    public function update(UpdateVehicleRequest $request, string $id): JsonResponse
    {
        try {
            $vehicle = DB::transaction(function () use ($id, $request) {
                $vehicle = Vehicle::findOrFail($id);
                $vehicle->update($request->validated());

                return $vehicle;
            });

            return $this->ok(
                'Vehicle updated successfully.',
                ['vehicle' => new VehicleResource($vehicle)]
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to update vehicle: '.$e->getMessage());
        }
    }

    public function updateStatus(
        UpdateVehicleStatusRequest $request,
        string $id
    ): JsonResponse {
        try {
            $vehicle = DB::transaction(function () use ($id, $request) {
                $vehicle = Vehicle::findOrFail($id);
                $vehicle->update(['status' => $request->validated('status')]);

                return $vehicle;
            });

            return $this->ok(
                'Vehicle status updated successfully.',
                ['vehicle' => new VehicleResource($vehicle)]
            );
        } catch (Throwable $e) {
            return $this->dump('Failed to update vehicle status: '.$e->getMessage());
        }
    }

    public function destroy(string $id): JsonResponse
    {
        try {
            $vehicle = Vehicle::findOrFail($id);

            // Block deletion if the vehicle is tied to an active interment.
            if ($vehicle->intermentAssignments()->whereIn(
                'status',
                ['assigned', 'picked_up', 'in_transit']
            )->exists()) {
                return $this->forbidden(
                    'Cannot delete a vehicle that is tied to an active interment assignment.'
                );
            }

            $vehicle->delete();

            return $this->ok('Vehicle deleted successfully.');
        } catch (Throwable $e) {
            return $this->dump('Failed to delete vehicle: '.$e->getMessage());
        }
    }
}
