<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CasketRequests\StoreCasketRequest;
use App\Http\Requests\CasketRequests\StoreJobOrderRequest;
use App\Http\Requests\CasketRequests\UpdateCasketRequest;
use App\Http\Requests\CasketRequests\UpdateJobOrderRequest;
use App\Http\Resources\Manufacturing\CasketOptionResource;
use App\Http\Resources\Manufacturing\CasketResource;
use App\Http\Resources\Manufacturing\JobOrderResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

class ManufacturingController extends ApiController
{
    // ============================================================
    // 1. CASKET CATALOG (The "Menu")
    // ============================================================

    /**
     * List all caskets with pagination (for admin management).
     * GET /api/manufacturing/caskets
     */
    public function index(): JsonResponse
    {
        $caskets = Casket::latest()->paginate(15);
        return CasketResource::collection($caskets)->response();
    }

    /**
     * Store a newly created casket (add new type via dropdown).
     * POST /api/manufacturing/caskets
     */
    public function store(StoreCasketRequest $request): JsonResponse
    {
        $casket = Casket::create($request->validated());
        return (new CasketResource($casket))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified casket.
     * GET /api/manufacturing/caskets/{casket}
     */
    public function show(Casket $casket): JsonResponse
    {
        return (new CasketResource($casket))->response();
    }

    /**
     * Update the specified casket.
     * PUT /api/manufacturing/caskets/{casket}
     */
    public function update(UpdateCasketRequest $request, Casket $casket): JsonResponse
    {
        $casket->update($request->validated());
        return (new CasketResource($casket))->response();
    }

    /**
     * Remove the specified casket.
     * DELETE /api/manufacturing/caskets/{casket}
     */
    public function destroy(Casket $casket): JsonResponse
    {
        $casket->delete();
        return response()->json(null, 204);
    }

    /**
     * Get simplified options for dropdowns.
     * This is what the frontend calls to populate the select list.
     * GET /api/manufacturing/caskets/options
     */
    public function options(): JsonResponse
    {
        $caskets = Casket::orderBy('type')->get();
        return CasketOptionResource::collection($caskets)->response();
    }

    // ============================================================
    // 2. JOB ORDERS (Production Management)
    // ============================================================

    /**
     * Display a paginated list of all job orders.
     * GET /api/manufacturing/job-orders
     */
    public function indexJobOrders(): JsonResponse
    {
        $jobOrders = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
        ->latest()
        ->paginate(15);

        return JobOrderResource::collection($jobOrders)->response();
    }

    /**
     * Store a newly created job order (assign carpenters, set deadline).
     * POST /api/manufacturing/job-orders
     */
    public function storeJobOrder(StoreJobOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        // 1. Create the Casket Request
        $casketRequest = CasketRequest::create([
            'casket_id'     => $validated['casket_id'],
            'deadline'      => $validated['deadline'],
            'custom_size'   => $validated['custom_size'] ?? null,
            'custom_color'  => $validated['custom_color'] ?? null,
            'custom_price'  => $validated['custom_price'] ?? null,
            // 'special_requests' => $validated['special_requests'] ?? null, // Uncomment if column exists
        ]);

        // 2. Generate a unique Serial Number
        $serialNumber = 'SN-' . strtoupper(Str::random(8));

        // 3. Create the Manufactured Casket (starts production)
        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'created_by'        => $validated['carpenter_id'],
            'painted_by'        => $validated['painter_id'] ?? null,
            'designed_by'       => $validated['designer_id'] ?? null,
            'serial_num'        => $serialNumber,
            'status'            => 'carpented',
            'carpented'         => now(), // Mark carpentry as started
        ]);

        // 4. Load relationships for the response
        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))
            ->response()
            ->setStatusCode(201);
    }

    /**
     * Display the specified job order.
     * GET /api/manufacturing/job-orders/{casketRequest}
     */
    public function showJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    /**
     * Update the specified job order.
     * (Reassign workers, change status, adjust deadline/customizations)
     * PUT /api/manufacturing/job-orders/{casketRequest}
     */
    public function updateJobOrder(UpdateJobOrderRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $validated = $request->validated();

        // 1. Update the Casket Request
        $casketRequest->update([
            'deadline'      => $validated['deadline'] ?? $casketRequest->deadline,
            'custom_size'   => $validated['custom_size'] ?? $casketRequest->custom_size,
            'custom_color'  => $validated['custom_color'] ?? $casketRequest->custom_color,
            'custom_price'  => $validated['custom_price'] ?? $casketRequest->custom_price,
            // 'special_requests' => $validated['special_requests'] ?? $casketRequest->special_requests,
        ]);

        // 2. Update the Manufactured Casket (employees + status)
        $manufactured = $casketRequest->manufacturedCasket;

        if ($manufactured) {
            // Update employee assignments
            if (isset($validated['carpenter_id'])) {
                $manufactured->created_by = $validated['carpenter_id'];
            }
            if (isset($validated['painter_id'])) {
                $manufactured->painted_by = $validated['painter_id'];
            }
            if (isset($validated['designer_id'])) {
                $manufactured->designed_by = $validated['designer_id'];
            }

            // Handle Status Updates (with automatic timestamps)
            if (isset($validated['status'])) {
                $manufactured->status = $validated['status'];

                if ($validated['status'] === 'painted' && is_null($manufactured->painted)) {
                    $manufactured->painted = now();
                }

                if ($validated['status'] === 'done' && is_null($manufactured->designed)) {
                    $manufactured->designed = now();
                }
            }

            $manufactured->save();
        }

        // 3. Reload fresh data with relationships
        $casketRequest->fresh()->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    /**
     * Remove the specified job order (cancel production).
     * DELETE /api/manufacturing/job-orders/{casketRequest}
     */
    public function destroyJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        // The "onDelete('cascade')" in the migration automatically deletes the linked manufactured_casket.
        $casketRequest->delete();
        return response()->json(null, 204);
    }
}