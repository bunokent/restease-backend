<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\UpdateCasketStock;
use App\Enums\CasketInventoryLogType;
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
use App\Http\Resources\Manufacturing\DashboardCasketRequest;
use App\Http\Resources\Manufacturing\JobOrderResource;
use App\Http\Resources\Manufacturing\ProductionRequestResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\ManufacturedCasket;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class ManufacturingController extends ApiController
{
    // ================================================================
    // DATE RANGE HELPER
    // ================================================================
    public function index(): JsonResponse
    {
        $caskets = Casket::latest()->paginate(15);

        return CasketResource::collection($caskets)->response();
    }

    // ================================================================
    // CASKET NAME HELPER
    // ================================================================

    public function options(): JsonResponse
    {
        $caskets = Casket::orderBy('type')->get();

        return CasketOptionResource::collection($caskets)->response();
    }

    // ================================================================
    // NOTIFICATION HELPERS
    // ================================================================

    public function store(StoreCasketRequest $request): JsonResponse
    {
        $casket = Casket::create($request->validated());

        return (new CasketResource($casket))->response()->setStatusCode(201);
    }

    public function show(Casket $casket): JsonResponse
    {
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

    public function requestProduction(RequestProductionRequest $request, Casket $casket): JsonResponse
    {
        $validated = $request->validated();
        $quantity = $validated['quantity'] ?? 1;
        $casketName = $this->getCasketName($casket);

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

            if (empty($validated['carpenter_id'])) {
                $this->notifyCarpenters($serialNumber, $casketName);
            } else {
                $this->notifySpecificWorker('carpenter', $validated['carpenter_id'], $serialNumber, $casketName);
            }

            if (! empty($validated['painter_id'])) {
                $this->notifySpecificWorker('painter', $validated['painter_id'], $serialNumber, $casketName);
            }

            if (! empty($validated['designer_id'])) {
                $this->notifySpecificWorker('designer', $validated['designer_id'], $serialNumber, $casketName);
            }
        }

        return response()->json([
            'message' => "{$quantity} job order(s) created successfully.",
            'count' => $quantity,
        ], 201);
    }

    private function getCasketName(?Casket $casket): string
    {
        if (! $casket) {
            return 'Casket';
        }
        $parts = array_filter([$casket->color ?? null, $casket->type ?? null]);
        $name = trim(implode(' ', $parts));

        return $name !== '' ? "{$name} Casket" : 'Casket';
    }

    private function notifyCarpenters(string $serialNumber, string $casketName): void
    {
        $carpenters = User::whereHas('roles', fn ($r) => $r->where('name', 'carpenter'))->get();

        foreach ($carpenters as $carpenter) {
            $this->notifyUser(
                $carpenter,
                'job_assigned',
                'New job available',
                "A new casket ({$serialNumber} - {$casketName}) is available to build.",
                '/carpenter/job-orders'
            );
        }
    }

    private function notifyUser(
        ?User $user,
        string $type,
        string $title,
        string $message,
        ?string $link = null
    ): void {
        if (! $user) {
            return;
        }
        Notification::create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'link' => $link,
            'is_read' => false,
        ]);
    }

    // ================================================================
    // 1. CASKET CATALOG
    // ================================================================

    /**
     * Notify a specific worker that a job has been directly assigned to them.
     */
    private function notifySpecificWorker(
        string $role,
        string $employeeId,
        string $serialNumber,
        string $casketName
    ): void {
        $user = User::whereHas('employee', fn ($q) => $q->where('id', $employeeId))->first();
        if (! $user) {
            return;
        }

        $this->notifyUser(
            $user,
            'job_assigned',
            'New casket assigned to you',
            "You have been assigned to {$serialNumber} ({$casketName}).",
            "/{$role}/job-orders"
        );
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

        $casketRequest->load(['casket', 'manufacturedCasket']);
        $casketName = $this->getCasketName($casketRequest->casket);

        // (13) No carpenter assigned → notify all carpenters
        if (empty($validated['carpenter_id'])) {
            $this->notifyCarpenters($serialNumber, $casketName);
        } else {
            // ✅ NEW: Notify specific carpenter assigned by Admin
            $this->notifySpecificWorker('carpenter', $validated['carpenter_id'], $serialNumber, $casketName);
        }

        // (3) Painter pre-assigned → notify them
        if (! empty($validated['painter_id'])) {
            $this->notifySpecificWorker('painter', $validated['painter_id'], $serialNumber, $casketName);
        }

        // (4) Designer pre-assigned → notify them
        if (! empty($validated['designer_id'])) {
            $this->notifySpecificWorker('designer', $validated['designer_id'], $serialNumber, $casketName);
        }

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    public function carpenterBuild(StoreJobOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();

        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (1) Carpenter finished instantly → notify all painters
        $this->notifyPainters($serialNumber, $this->getCasketName($casket));

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    private function notifyPainters(
        string $serialNumber,
        string $casketName,
        ?string $specificPainterId = null
    ): void {
        $recipients = $specificPainterId
            ? User::whereHas('employee', fn ($q) => $q->where('id', $specificPainterId))->get()
            : User::whereHas('roles', fn ($r) => $r->where('name', 'painter'))->get();

        foreach ($recipients as $painter) {
            $this->notifyUser(
                $painter,
                'job_assigned',
                'Casket ready for painting',
                "{$serialNumber} ({$casketName}) has been carpented and is ready for paint.",
                '/painter/job-orders'
            );
        }
    }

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

    // ================================================================
    // 2. PRODUCTION REQUESTS
    // ================================================================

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

        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot edit — a carpenter has already accepted this job.');
        }

        $validated = $request->validated();

        // Capture old assignees before update
        $oldCarpenter = $mc ? $mc->created_by : null;
        $oldPainter = $mc ? $mc->painted_by : null;
        $oldDesigner = $mc ? $mc->designed_by : null;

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

        $casketRequest->fresh()->load(['casket', 'manufacturedCasket']);
        $casketName = $this->getCasketName($casketRequest->casket);

        if ($mc) {
            // ✅ NEW: Notify NEW assignees if the Admin changed them
            if (! empty($validated['carpenter_id']) && $validated['carpenter_id'] !== $oldCarpenter) {
                $this->notifySpecificWorker('carpenter', $validated['carpenter_id'], $mc->serial_num, $casketName);
            }
            if (! empty($validated['painter_id']) && $validated['painter_id'] !== $oldPainter) {
                $this->notifySpecificWorker('painter', $validated['painter_id'], $mc->serial_num, $casketName);
            }
            if (! empty($validated['designer_id']) && $validated['designer_id'] !== $oldDesigner) {
                $this->notifySpecificWorker('designer', $validated['designer_id'], $mc->serial_num, $casketName);
            }

            // (11) Notify currently assigned workers that the job was updated
            $updaterName = Auth::user()?->employee?->f_name ?? 'Admin';
            foreach ([$mc->carpenter, $mc->painter, $mc->designer] as $worker) {
                $this->notifyUser(
                    $this->userFromEmployee($worker),
                    'job_status_changed',
                    'Job order updated',
                    "{$mc->serial_num} ({$casketName}) was updated by {$updaterName}.",
                    null
                );
            }
        }

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    // ================================================================
    // 3. ADMIN JOB ORDERS
    // ================================================================

    public function update(UpdateCasketRequest $request, Casket $casket): JsonResponse
    {
        $casket->update($request->validated());

        return (new CasketResource($casket))->response();
    }

    // ================================================================
    // 4. CARPENTER BUILDS
    // ================================================================

    private function userFromEmployee(?Employee $employee): ?User
    {
        if (! $employee) {
            return null;
        }

        return $employee->user
            ?? User::whereHas('employee', fn ($q) => $q->where('id', $employee->id))->first();
    }

    // ================================================================
    // 5. ADMIN VIEWS
    // ================================================================

    public function destroyJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        $mc = $casketRequest->manufacturedCasket;

        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot delete — a carpenter has already accepted this job.');
        }

        $mcRef = $mc;
        $casketName = $this->getCasketName($casketRequest->casket);

        $casketRequest->delete();

        // (12) Notify assigned workers that the job was removed
        if ($mcRef) {
            foreach ([$mcRef->carpenter, $mcRef->painter, $mcRef->designer] as $worker) {
                $this->notifyUser(
                    $this->userFromEmployee($worker),
                    'job_status_changed',
                    'Job order removed',
                    "{$mcRef->serial_num} ({$casketName}) has been cancelled.",
                    null
                );
            }
        }

        return response()->json(null, 204);
    }

    public function carpenterDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can access this dashboard.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->where('status', ManufacturedCasket::STATUS_PENDING)
                            ->orWhere('created_by', $employee->id);
                    });
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    private function getDateRange(Request $request): array
    {
        $from = $request->query('from');
        $to = $request->query('to');

        if ($from && $to) {
            return [
                Carbon::parse($from)->startOfDay(),
                Carbon::parse($to)->endOfDay(),
            ];
        }

        $now = Carbon::now();
        $daysSinceSaturday = ($now->dayOfWeek - Carbon::SATURDAY + 7) % 7;
        $weekStart = $now->copy()->subDays($daysSinceSaturday)->startOfDay();
        $weekEnd = $now->copy()->endOfDay();

        return [$weekStart, $weekEnd];
    }

    public function painterDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can access this dashboard.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->whereIn('status', [
                            ManufacturedCasket::STATUS_CARPENTED,
                            ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
                        ])->orWhere('painted_by', $employee->id);
                    });
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    // ================================================================
    // 6. WORKER DASHBOARDS (Weekly + Date Range)
    // ================================================================

    public function designerDashboard(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can access this dashboard.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where(function ($inner) use ($employee) {
                        $inner->whereIn('status', [
                            ManufacturedCasket::STATUS_PAINTED,
                            ManufacturedCasket::STATUS_DESIGNER_ACCEPTED,
                        ])->orWhere('designed_by', $employee->id);
                    });
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function acceptCarpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (9) Notify admins that a carpenter accepted the job
        $casketName = $this->getCasketName($casketRequest->casket);
        $this->notifyAdmins(
            'Carpenter accepted a job',
            "{$employee->f_name} {$employee->l_name} accepted {$mc->serial_num} ({$casketName}).",
            '/admin/manufacturing/job-orders'
        );

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    private function notifyAdmins(string $title, string $message, ?string $link = null): void
    {
        $admins = User::whereHas('roles', fn ($r) => $r->where('name', 'admin'))->get();

        foreach ($admins as $admin) {
            $this->notifyUser($admin, 'job_status_changed', $title, $message, $link);
        }
    }

    // ================================================================
    // 7. ACCEPT JOB
    // ================================================================

    public function acceptPaint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (7) Notify the carpenter that their casket was accepted for painting
        $this->notifyUser(
            $this->userFromEmployee($mc->carpenter),
            'job_accepted',
            'Your casket was accepted for painting',
            "{$mc->serial_num} was accepted by painter {$employee->f_name} {$employee->l_name}.",
            '/carpenter/history'
        );

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function acceptDesign(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (8) Notify the painter that their work was accepted for design
        $this->notifyUser(
            $this->userFromEmployee($mc->painter),
            'job_accepted',
            'Your casket was accepted for design',
            "{$mc->serial_num} was accepted by designer {$employee->f_name} {$employee->l_name}.",
            '/painter/history'
        );

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function carpent(CarpentRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (1) Notify all painters
        $this->notifyPainters($mc->serial_num, $this->getCasketName($casketRequest->casket));

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    // ================================================================
    // 8. MARK AS DONE
    // ================================================================

    public function paint(PaintRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        // (2) Notify all designers
        $this->notifyDesigners($mc->serial_num, $this->getCasketName($casketRequest->casket));

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    private function notifyDesigners(
        string $serialNumber,
        string $casketName,
        ?string $specificDesignerId = null
    ): void {
        $recipients = $specificDesignerId
            ? User::whereHas('employee', fn ($q) => $q->where('id', $specificDesignerId))->get()
            : User::whereHas('roles', fn ($r) => $r->where('name', 'designer'))->get();

        foreach ($recipients as $designer) {
            $this->notifyUser(
                $designer,
                'job_assigned',
                'Casket ready for design',
                "{$serialNumber} ({$casketName}) has been painted and is ready for design.",
                '/designer/job-orders'
            );
        }
    }

    public function design(DesignRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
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

        $casketRequest->load(['casket', 'manufacturedCasket']);

        if ($casketRequest->casket) {
            app(UpdateCasketStock::class)->execute(
                casket: $casketRequest->casket,
                stockChange: 1,
                logType: CasketInventoryLogType::Manufacture,
                manufacturedCasket: $mc,
                note: "Manufactured casket completed ({$mc->serial_num})"
            );
        }

        $casketName = $this->getCasketName($casketRequest->casket);

        // (10) Notify carpenter + painter that the pipeline is fully done
        foreach ([$mc->carpenter, $mc->painter] as $worker) {
            $role = $worker === $mc->carpenter ? 'carpenter' : 'painter';
            $this->notifyUser(
                $this->userFromEmployee($worker),
                'job_completed',
                'Casket fully completed',
                "{$mc->serial_num} ({$casketName}) has been fully designed and marked done.",
                "/{$role}/history"
            );
        }

        // (10) Notify admins too
        $this->notifyAdmins(
            'Job order fully completed',
            "{$mc->serial_num} ({$casketName}) has completed the entire pipeline.",
            '/admin/manufacturing/job-orders'
        );

        $casketRequest->load([
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ]);

        return (new JobOrderResource($casketRequest))->response();
    }

    // ================================================================
    // 9. WORKER HISTORY
    // ================================================================

    public function carpenterHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('carpenter')) {
            return $this->unauthorized('Only carpenters can view their history.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where('created_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function painterHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('painter')) {
            return $this->unauthorized('Only painters can view their history.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where('painted_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
    }

    public function designerHistory(Request $request): JsonResponse
    {
        /** @var User|null $user */
        $user = Auth::user();
        if (! $user) {
            return $this->unauthorized('Unauthenticated.');
        }

        $employee = $user->employee;
        if (! $employee || ! $user->hasRoleName('designer')) {
            return $this->unauthorized('Only designers can view their history.');
        }

        [$from, $to] = $this->getDateRange($request);

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', function ($q) use ($employee, $from, $to) {
                $q->whereBetween('updated_at', [$from, $to])
                    ->where('designed_by', $employee->id);
            })
            ->latest()
            ->get();

        return DashboardCasketRequest::collection($jobs)->response();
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

    public function getWorkers(Request $request): JsonResponse
    {
        $role = strtolower($request->query('role', ''));

        $users = User::with('employee')
            ->whereHas('roles', function ($q) use ($role) {
                $q->whereRaw('LOWER(name) = ?', [$role]);
            })
            ->get();

        $workers = $users->map(function ($user) {
            return [
                'value' => (string) $user->employee?->id,
                'label' => trim("{$user->employee?->f_name} {$user->employee?->l_name}") ?: $user->email,
            ];
        })->filter(fn ($w) => ! empty($w['value']))->values();

        return response()->json(['data' => $workers]);
    }
}
