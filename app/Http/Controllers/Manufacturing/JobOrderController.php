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
use App\Models\ManufacturedCasket;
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

        return response()->json(['message' => "{$quantity} job order(s) created successfully.", 'count' => $quantity], 201);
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
            ->latest()
            ->paginate(15);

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
}
