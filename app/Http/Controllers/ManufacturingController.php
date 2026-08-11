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
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ManufacturingController extends ApiController
{
    // ================================================================
    // 1. CASKET CATALOG (CRUD)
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

        return (new CasketResource($casket))
            ->response()
            ->setStatusCode(201);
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
            'created_by' => $validated['carpenter_id'],
            'painted_by' => $validated['painter_id'] ?? null,
            'designed_by' => $validated['designer_id'] ?? null,
            'serial_num' => $serialNumber,
            'status' => 'pending',
        ]);

        $casketRequest->load([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new ProductionRequestResource($casketRequest))
            ->response()
            ->setStatusCode(201);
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
    // 3. ADMIN CREATES JOB ORDER (Specific Workers)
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
            'status' => 'pending',
            'created_by' => $validated['carpenter_id'],
            'painted_by' => $validated['painter_id'] ?? null,
            'designed_by' => $validated['designer_id'] ?? null,
        ]);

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

    // ================================================================
    // 4. CARPENTER BUILDS CASKET (Flexible)
    // ================================================================

    public function carpenterBuild(StoreJobOrderRequest $request): JsonResponse
    {
        try {
            $validated = $request->validated();
            dd($validated);

            // Debug Step 1: Check user
            $user = Auth::user();
            if (! $user) {
                return response()->json(['error' => 'User not authenticated'], 401);
            }

            // Debug Step 2: Check employee
            $employee = $user->employee;
            if (! $employee) {
                return response()->json(['error' => 'User has no employee record'], 400);
            }

            // Debug Step 3: Check role
            if (! $employee->hasRoleName('carpenter')) {
                return response()->json([
                    'error' => 'User is not a carpenter',
                    'roles' => $employee->roles->pluck('name'),
                ], 403);
            }

            // Debug Step 4: Check casket exists
            $casket = Casket::find($validated['casket_id']);
            if (! $casket) {
                return response()->json(['error' => 'Casket not found'], 404);
            }

            // Debug Step 5: Create CasketRequest
            $casketRequest = CasketRequest::create([
                'casket_id' => $validated['casket_id'],
                'deadline' => $validated['deadline'],
                'custom_size' => $validated['custom_size'] ?? null,
                'custom_color' => $validated['custom_color'] ?? null,
                'custom_price' => $validated['custom_price'] ?? null,
            ]);

            // Debug Step 6: Generate serial number
            $serialNumber = 'SN-'.strtoupper(Str::random(8));

            // Debug Step 7: Create ManufacturedCasket
            $manufactured = ManufacturedCasket::create([
                'casket_request_id' => $casketRequest->id,
                'serial_num' => $serialNumber,
                'status' => 'carpented',
                'created_by' => $employee->id,
                'carpented' => now(),
            ]);

            $casketRequest->load([
                'casket',
                'manufacturedCasket.carpenter',
                'manufacturedCasket.painter',
                'manufacturedCasket.designer',
            ]);

            return (new JobOrderResource($casketRequest))
                ->response()
                ->setStatusCode(201);
        } catch (\Exception $e) {
            return response()->json([
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ], 500);
        }
    }
    // ================================================================
    // 5. ADMIN VIEWS (Job Orders)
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
        $validated = $request->validated();

        $casketRequest->update([
            'deadline' => $validated['deadline'] ?? $casketRequest->deadline,
            'custom_size' => $validated['custom_size'] ?? $casketRequest->custom_size,
            'custom_color' => $validated['custom_color'] ?? $casketRequest->custom_color,
            'custom_price' => $validated['custom_price'] ?? $casketRequest->custom_price,
        ]);

        $manufactured = $casketRequest->manufacturedCasket;

        if ($manufactured) {
            if (isset($validated['carpenter_id'])) {
                $manufactured->created_by = $validated['carpenter_id'];
            }
            if (isset($validated['painter_id'])) {
                $manufactured->painted_by = $validated['painter_id'];
            }
            if (isset($validated['designer_id'])) {
                $manufactured->designed_by = $validated['designer_id'];
            }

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
                $query->where('status', 'pending');
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function painterDashboard(): JsonResponse
    {
        $employee = Auth::user()->employee;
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
                $query->where('status', 'carpented');
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    public function designerDashboard(): JsonResponse
    {
        $employee = Auth::user()->employee;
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
                $query->where('status', 'painted');
            })
            ->latest()
            ->get();

        return DashboardCasketResource::collection($jobs)->response();
    }

    // ================================================================
    // 7. WORKER CLAIMS JOB (Status Updates)
    // ================================================================

    public function carpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $employee = Auth::user()->employee;
        if (! $employee || ! $employee->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can do this action.');
        }

        $manufactured = $casketRequest->manufacturedCasket;

        if (! $manufactured) {
            return $this->badRequest('No manufactured casket found for this job.');
        }

        if ($manufactured->status !== 'pending') {
            return $this->badRequest('This casket is not ready for carpentry.');
        }

        if (! is_null($manufactured->created_by)) {
            return $this->badRequest('A carpenter is already assigned to this casket.');
        }

        $manufactured->update([
            'status' => 'carpented',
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
        $employee = Auth::user()->employee;
        if (! $employee || ! $employee->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can do this action.');
        }

        $manufactured = $casketRequest->manufacturedCasket;

        if (! $manufactured) {
            return $this->badRequest('No manufactured casket found for this job.');
        }

        if (! is_null($manufactured->painted_by)) {
            return $this->badRequest('A painter is already assigned to this casket.');
        }

        if ($manufactured->status !== 'carpented') {
            return $this->badRequest('This casket is not ready for painting.');
        }

        $manufactured->update([
            'status' => 'painted',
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
        $employee = Auth::user()->employee;
        if (! $employee || ! $employee->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can do this action.');
        }

        $manufactured = $casketRequest->manufacturedCasket;

        if (! $manufactured) {
            return $this->badRequest('No manufactured casket found for this job.');
        }

        if (! is_null($manufactured->designed_by)) {
            return $this->badRequest('A designer is already assigned to this casket.');
        }

        if ($manufactured->status !== 'painted') {
            return $this->badRequest('This casket is not ready for design.');
        }

        $manufactured->update([
            'status' => 'done',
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
    // 8. WORKER HISTORY
    // ================================================================

    public function carpenterHistory(): JsonResponse
    {
        $employee = Auth::user()->employee;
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
        $employee = Auth::user()->employee;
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
        $employee = Auth::user()->employee;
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
}
