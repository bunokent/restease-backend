<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\CasketRequests\CarpentRequest;
use App\Http\Requests\CasketRequests\DesignRequest;
use App\Http\Requests\CasketRequests\PaintRequest;
use App\Http\Requests\CasketRequests\RequestProductionRequest;
use App\Http\Requests\CasketRequests\StoreCasketRequest;
use App\Http\Requests\CasketRequests\StoreJobOrderRequest;
use App\Http\Requests\CasketRequests\UpdateCasketRequest;
use App\Http\Requests\CasketRequests\UpdateJobOrderRequest;
use App\Http\Resources\Manufacturing\CasketOptionResource;
use App\Http\Resources\Manufacturing\CasketResource;
use App\Http\Resources\Manufacturing\DashboardCasketResource;
use App\Http\Resources\Manufacturing\JobOrderResource;
use App\Http\Resources\Manufacturing\ProductionRequestResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ManufacturingController extends ApiController
{
    // ================================================================
    // 1. CASKET CATALOG
    // ================================================================

    public function index(): JsonResponse
    {
        $caskets = Casket::latest()->paginate(15);

        return CasketResource::collection($caskets)->response();
    }

    public function options(): JsonResponse
    {
        $caskets = Casket::orderBy('type')->get();

        return CasketOptionResource::collection($caskets)->response();
    }

    public function store(StoreCasketRequest $request): JsonResponse
    {
        $casket = Casket::create($request->validated());

        return (new CasketResource($casket))->response()->setStatusCode(201);
    }

    public function show(Casket $casket): JsonResponse
    {
        return (new CasketResource($casket))->response();
    }

    public function update(UpdateCasketRequest $request, Casket $casket): JsonResponse
    {
        $casket->update($request->validated());

        return (new CasketResource($casket))->response();
    }

    public function destroy(Casket $casket): JsonResponse
    {
        if ($casket->casketRequests()->exists()) {
            return $this->badRequest('Cannot delete casket with existing production requests.');
        }
        $casket->delete();

        return response()->json(null, 204);
    }

    // ================================================================
    // 2. PRODUCTION REQUESTS
    // ================================================================

    public function requestProduction(RequestProductionRequest $request, Casket $casket): JsonResponse
    {
        $validated = $request->validated();
        $quantity = $validated['quantity'] ?? 1;

        for ($i = 0; $i < $quantity; $i++) {
            $casketRequest = CasketRequest::create([
                'casket_id' => $casket->id,
                'deadline' => $validated['deadline'],
                'custom_size' => $validated['custom_size'] ?? null,
                'custom_color' => $validated['custom_color'] ?? null,
                'custom_price' => $validated['custom_price'] ?? null,
            ]);

            $serialNumber = 'SN-'.strtoupper(Str::random(8));

            ManufacturedCasket::create([
                'casket_request_id' => $casketRequest->id,
                'created_by' => $validated['carpenter_id'] ?? null,
                'painted_by' => $validated['painter_id'] ?? null,
                'designed_by' => $validated['designer_id'] ?? null,
                'serial_num' => $serialNumber,
                'status' => ManufacturedCasket::STATUS_PENDING,
            ]);
        }

        return response()->json([
            'message' => "{$quantity} job order(s) created successfully.",
            'count' => $quantity,
        ], 201);
    }

    public function productionHistory(Casket $casket): JsonResponse
    {
        $history = CasketRequest::with([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->where('casket_id', $casket->id)
            ->latest()
            ->paginate(10);

        return ProductionRequestResource::collection($history)->response();
    }

    // ================================================================
    // 3. ADMIN JOB ORDERS
    // ================================================================

    public function storeJobOrder(StoreJobOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $casketRequest = CasketRequest::create([
            'casket_id' => $validated['casket_id'],
            'deadline' => $validated['deadline'],
            'custom_size' => $validated['custom_size'] ?? null,
            'custom_color' => $validated['custom_color'] ?? null,
            'custom_price' => $validated['custom_price'] ?? null,
        ]);

        $serialNumber = 'SN-'.strtoupper(Str::random(8));

        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'serial_num' => $serialNumber,
            'status' => ManufacturedCasket::STATUS_PENDING,
            'created_by' => $validated['carpenter_id'] ?? null,
            'painted_by' => $validated['painter_id'] ?? null,
            'designed_by' => $validated['designer_id'] ?? null,
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    // ================================================================
    // 4. CARPENTER BUILDS
    // ================================================================

    public function carpenterBuild(StoreJobOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can build caskets.');
        }

        $casket = Casket::find($validated['casket_id']);
        if (! $casket) {
            return $this->badRequest('Casket not found.');
        }

        $casketRequest = CasketRequest::create([
            'casket_id' => $validated['casket_id'],
            'deadline' => $validated['deadline'],
            'custom_size' => $validated['custom_size'] ?? null,
            'custom_color' => $validated['custom_color'] ?? null,
            'custom_price' => $validated['custom_price'] ?? null,
        ]);

        $serialNumber = 'SN-'.strtoupper(Str::random(8));

        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'serial_num' => $serialNumber,
            'status' => ManufacturedCasket::STATUS_CARPENTED,
            'created_by' => $employee->id,
            'carpented' => now(),
            'carpenter_accepted_at' => now(),
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    // ================================================================
    // 5. ADMIN VIEWS
    // ================================================================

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

    public function updateJobOrder(UpdateJobOrderRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $mc = $casketRequest->manufacturedCasket;

        // ✅ Guard: cannot edit once carpenter has accepted
        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot edit — a carpenter has already accepted this job.');
        }

        $validated = $request->validated();

        $casketRequest->update([
            'deadline' => $validated['deadline'] ?? $casketRequest->deadline,
            'custom_size' => $validated['custom_size'] ?? $casketRequest->custom_size,
            'custom_color' => $validated['custom_color'] ?? $casketRequest->custom_color,
            'custom_price' => $validated['custom_price'] ?? $casketRequest->custom_price,
        ]);

        if ($mc) {
            if (isset($validated['carpenter_id'])) {
                $mc->created_by = $validated['carpenter_id'];
            }
            if (isset($validated['painter_id'])) {
                $mc->painted_by = $validated['painter_id'];
            }
            if (isset($validated['designer_id'])) {
                $mc->designed_by = $validated['designer_id'];
            }
            $mc->save();
        }

        $casketRequest->fresh()->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function destroyJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        $mc = $casketRequest->manufacturedCasket;

        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot delete — a carpenter has already accepted this job.');
        }

        $casketRequest->delete();

        return response()->json(null, 204);
    }

    // ================================================================
    // 6. WORKER DASHBOARDS
    // ================================================================

    public function carpenterDashboard(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can access this dashboard.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) {
                $query->whereIn('status', [
                    ManufacturedCasket::STATUS_PENDING,
                    ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
                ]);
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function painterDashboard(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can access this dashboard.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) {
                $query->whereIn('status', [
                    ManufacturedCasket::STATUS_CARPENTED,
                    ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
                ]);
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function designerDashboard(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can access this dashboard.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) {
                $query->whereIn('status', [
                    ManufacturedCasket::STATUS_PAINTED,
                    ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
                ]);
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    // ================================================================
    // 7. ACCEPT JOB
    // ================================================================

    public function acceptCarpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_PENDING) {
            return $this->badRequest('This casket is not in pending state.');
        }

        if (! is_null($mc->created_by) && $mc->created_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another carpenter.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
            'carpenter_accepted_at' => now(),
            'created_by' => $employee->id,
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function acceptPaint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_CARPENTED) {
            return $this->badRequest('Carpentry is not finished yet.');
        }

        if (! is_null($mc->painted_by) && $mc->painted_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another painter.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
            'painter_accepted_at' => now(),
            'painted_by' => $employee->id,
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function acceptDesign(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can accept this job.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_PAINTED) {
            return $this->badRequest('Painting is not finished yet.');
        }

        if (! is_null($mc->designed_by) && $mc->designed_by !== $employee->id) {
            return $this->unauthorized('This job is assigned to another designer.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
            'designer_accepted_at' => now(),
            'designed_by' => $employee->id,
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    // ================================================================
    // 8. MARK AS DONE
    // ================================================================

    public function carpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_CARPENTER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_CARPENTED,
            'created_by' => $employee->id,
            'carpented' => now(),
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function paint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_PAINTER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_PAINTED,
            'painted_by' => $employee->id,
            'painted' => now(),
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function design(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can do this action.');
        }

        $mc = $casketRequest->manufacturedCasket;
        if (! $mc) {
            return $this->badRequest('No manufactured casket found.');
        }

        if ($mc->status !== ManufacturedCasket::STATUS_DESIGNER_ACCEPTED) {
            return $this->badRequest('You must accept the job before marking it done.');
        }

        $mc->update([
            'status' => ManufacturedCasket::STATUS_DONE,
            'designed_by' => $employee->id,
            'designed' => now(),
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    // ================================================================
    // 9. WORKER HISTORY
    // ================================================================

    public function carpenterHistory(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can view their history.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) use ($employee) {
                $query->where('created_by', $employee->id);
            })
            ->latest()
            ->paginate(15);

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function painterHistory(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can view their history.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) use ($employee) {
                $query->where('painted_by', $employee->id);
            })
            ->latest()
            ->paginate(15);

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function designerHistory(): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $employee->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can view their history.');
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($query) use ($employee) {
                $query->where('designed_by', $employee->id);
            })
            ->latest()
            ->paginate(15);

        return DashboardCasketResource::collection($jobs)->response();
    }
    // ================================================================
    // 10. BULK DELETE JOB ORDERS
    // ================================================================

    public function bulkDestroyJobOrders(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|exists:casket_requests,id',
        ]);

        $blocked = [];
        $deleted = 0;

        foreach ($validated['ids'] as $id) {
            $casketRequest = CasketRequest::with('manufacturedCasket')->find($id);

            if (! $casketRequest) {
                continue;
            }

            $mc = $casketRequest->manufacturedCasket;

            // Skip if already accepted by carpenter
            if ($mc && ! is_null($mc->carpenter_accepted_at)) {
                $blocked[] = $mc->serial_num;

                continue;
            }

            $casketRequest->delete();
            $deleted++;
        }

        return response()->json([
            'message' => "{$deleted} job order(s) deleted.",
            'deleted' => $deleted,
            'blocked' => $blocked,
        ], 200);
    }
}
