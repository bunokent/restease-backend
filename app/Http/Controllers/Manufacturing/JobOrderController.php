<?php

declare(strict_types=1);

namespace App\Http\Controllers\Manufacturing;

use App\Http\Controllers\ApiController;
use App\Http\Controllers\Manufacturing\Concerns\HandlesManufacturing;
use App\Http\Requests\CasketRequests\RequestProductionRequest;
use App\Http\Requests\CasketRequests\StoreJobOrderRequest;
use App\Http\Requests\CasketRequests\UpdateJobOrderRequest;
use App\Http\Resources\Manufacturing\JobOrderResource;
use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\ManufacturedCasket;
use App\Models\PayRate;
use App\Models\Role;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class JobOrderController extends ApiController
{
    use HandlesManufacturing;

    public function requestProduction(RequestProductionRequest $request, Casket $casket): JsonResponse
    {
        $validated = $request->validated();
        $quantity = $validated['quantity'] ?? 1;
        $casketName = $this->getCasketName($casket);

        // Rates default to the casket's active rates, but the requester may
        // override them for this batch of job orders.
        $rates = array_merge(
            $this->activeRatesForCasket($casket),
            array_filter([
                'carpenter_rate' => $validated['carpenter_rate'] ?? null,
                'painter_rate' => $validated['painter_rate'] ?? null,
                'designer_rate' => $validated['designer_rate'] ?? null,
            ], fn ($value) => $value !== null),
        );

        for ($i = 0; $i < $quantity; $i++) {
            $casketRequest = CasketRequest::create([
                'casket_id' => $casket->id,
                'deadline' => $validated['deadline'],
                'custom_size' => $validated['custom_size'] ?? null,
                'custom_color' => $validated['custom_color'] ?? null,
                'custom_price' => $validated['custom_price'] ?? null,
                'is_urgent' => $validated['is_urgent'] ?? false,
            ]);

            $serialNumber = 'SN-'.strtoupper(Str::random(8));

            ManufacturedCasket::create([
                'casket_request_id' => $casketRequest->id,
                'created_by' => $validated['carpenter_id'] ?? null,
                'painted_by' => $validated['painter_id'] ?? null,
                'designed_by' => $validated['designer_id'] ?? null,
                'serial_num' => $serialNumber,
                'status' => ManufacturedCasket::STATUS_PENDING,
                ...$rates,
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

        return response()->json(['message' => "{$quantity} job order(s) created successfully.", 'count' => $quantity], 201);
    }

    /**
     * The casket's active manufacturing rates (carpenter / painter / designer)
     * as of today, so the request-production dialog can show the defaults.
     */
    public function activeRates(Casket $casket): JsonResponse
    {
        return $this->ok(
            'Active manufacturing rates fetched successfully.',
            $this->activeRatesForCasket($casket)
        );
    }

    /**
     * The casket's active manufacturing rates, taken from the pay rates in
     * effect today. A null value means no rate is configured for that role.
     *
     * @return array{carpenter_rate: float|null, painter_rate: float|null, designer_rate: float|null}
     */
    private function activeRatesForCasket(Casket $casket): array
    {
        $roleIds = Role::whereIn('name', ['carpenter', 'painter', 'designer'])
            ->pluck('id', 'name');

        $today = now()->toDateString();

        $ratesByRole = PayRate::where('casket_id', $casket->id)
            ->whereIn('role_id', $roleIds->values())
            ->whereDate('effective_from', '<=', $today)
            ->where(function ($query) use ($today) {
                $query->whereNull('effective_to')
                    ->orWhereDate('effective_to', '>=', $today);
            })
            ->orderByDesc('effective_from')
            ->get()
            ->groupBy('role_id')
            ->map(fn ($rows) => (float) $rows->first()->day_rate);

        $rateFor = fn (string $role) => $roleIds->has($role)
            ? ($ratesByRole[$roleIds[$role]] ?? null)
            : null;

        return [
            'carpenter_rate' => $rateFor('carpenter'),
            'painter_rate' => $rateFor('painter'),
            'designer_rate' => $rateFor('designer'),
        ];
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
            'is_urgent' => $validated['is_urgent'] ?? false,
        ]);

        $serialNumber = 'SN-'.strtoupper(Str::random(8));

        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'serial_num' => $serialNumber,
            'status' => ManufacturedCasket::STATUS_PENDING,
            'created_by' => $validated['carpenter_id'] ?? null,
            'painted_by' => $validated['painter_id'] ?? null,
            'designed_by' => $validated['designer_id'] ?? null,
            ...$this->activeRatesForCasket(Casket::findOrFail($validated['casket_id'])),
        ]);

        $casketRequest->load(['casket', 'manufacturedCasket']);
        $casketName = $this->getCasketName($casketRequest->casket);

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

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response()->setStatusCode(201);
    }

    public function indexJobOrders(): JsonResponse
    {
        $jobOrders = CasketRequest::with(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer'])
            ->latest();

        // Return all records when ?all=1 is passed (used by the dashboard for full stats/job-order table).
        if (request()->boolean('all')) {
            $jobOrders = $jobOrders->get();

            return JobOrderResource::collection($jobOrders)->response();
        }

        $jobOrders = $jobOrders->paginate(15);

        return JobOrderResource::collection($jobOrders)->response();
    }

    public function showJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        $casketRequest->load(['casket', 'manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function updateJobOrder(UpdateJobOrderRequest $request, CasketRequest $casketRequest): JsonResponse
    {
        $mc = $casketRequest->manufacturedCasket;

        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot edit — a carpenter has already accepted this job.');
        }

        $validated = $request->validated();
        $oldCarpenter = $mc ? $mc->created_by : null;
        $oldPainter = $mc ? $mc->painted_by : null;
        $oldDesigner = $mc ? $mc->designed_by : null;

        $casketRequest->update([
            'deadline' => $validated['deadline'] ?? $casketRequest->deadline,
            'custom_size' => $validated['custom_size'] ?? $casketRequest->custom_size,
            'custom_color' => $validated['custom_color'] ?? $casketRequest->custom_color,
            'custom_price' => $validated['custom_price'] ?? $casketRequest->custom_price,
            'is_urgent' => $validated['is_urgent'] ?? $casketRequest->is_urgent,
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
            if (! empty($validated['carpenter_id']) && $validated['carpenter_id'] !== $oldCarpenter) {
                $this->notifySpecificWorker('carpenter', $validated['carpenter_id'], $mc->serial_num, $casketName);
            }
            if (! empty($validated['painter_id']) && $validated['painter_id'] !== $oldPainter) {
                $this->notifySpecificWorker('painter', $validated['painter_id'], $mc->serial_num, $casketName);
            }
            if (! empty($validated['designer_id']) && $validated['designer_id'] !== $oldDesigner) {
                $this->notifySpecificWorker('designer', $validated['designer_id'], $mc->serial_num, $casketName);
            }

            $updaterName = Auth::user()?->employee?->f_name ?? 'Admin';
            foreach ([$mc->carpenter, $mc->painter, $mc->designer] as $worker) {
                $this->notifyUser($this->userFromEmployee($worker), 'job_status_changed', 'Job order updated', "{$mc->serial_num} ({$casketName}) was updated by {$updaterName}.", null);
            }
        }

        $casketRequest->load(['manufacturedCasket.carpenter', 'manufacturedCasket.painter', 'manufacturedCasket.designer']);

        return (new JobOrderResource($casketRequest))->response();
    }

    public function destroyJobOrder(CasketRequest $casketRequest): JsonResponse
    {
        $mc = $casketRequest->manufacturedCasket;

        if ($mc && ! is_null($mc->carpenter_accepted_at)) {
            return $this->badRequest('Cannot delete — a carpenter has already accepted this job.');
        }

        $mcRef = $mc;
        $casketName = $this->getCasketName($casketRequest->casket);
        $casketRequest->delete();

        if ($mcRef) {
            foreach ([$mcRef->carpenter, $mcRef->painter, $mcRef->designer] as $worker) {
                $this->notifyUser($this->userFromEmployee($worker), 'job_status_changed', 'Job order removed', "{$mcRef->serial_num} ({$casketName}) has been cancelled.", null);
            }
        }

        return response()->json(null, 204);
    }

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

        return response()->json(['message' => "{$deleted} job order(s) deleted.", 'deleted' => $deleted, 'blocked' => $blocked], 200);
    }

    /**
     * Get workers (employees) by role for the production request dropdown.
     * Returns WorkerOption[] with value (employee id) and label (full name).
     */
    public function getWorkers(Request $request): JsonResponse
    {
        $role = $request->query('role');

        $allowedRoles = ['carpenter', 'painter', 'designer'];
        if (! $role || ! in_array($role, $allowedRoles, true)) {
            return $this->badRequest('Invalid or missing role parameter.');
        }

        $workers = Employee::query()
            ->whereHas('user.roles', function ($query) use ($role) {
                $query->where('name', $role);
            })
            ->orderBy('f_name')
            ->orderBy('l_name')
            ->get(['id', 'f_name', 'l_name'])
            ->map(fn ($employee) => [
                'value' => (string) $employee->id,
                'label' => trim($employee->f_name.' '.$employee->l_name),
            ]);

        return $this->ok("{$role} workers fetched successfully.", $workers);
    }
}
