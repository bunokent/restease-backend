<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Controllers\ApiController;
use App\Http\Requests\RequisitionRequests\AddRequestItemRequest;
use App\Http\Requests\RequisitionRequests\CreateRequestRequest;
use App\Http\Requests\RequisitionRequests\UpdateRequestItemRequest;
use App\Http\Requests\RequisitionRequests\UpdateRequestItemStatusRequest;
use App\Http\Resources\Requisition\RequestItemUpdateResource;
use App\Http\Resources\Requisition\RequestResource;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class RequestController extends ApiController
{
    // Get all requests of an employee
    public function getRequests(string $employeeId): JsonResponse
    {
        $requests = Request::with([
            'employee',
            'requestItems.item',
            'requestItems.requestItemUpdates',
        ])
            ->where('employee_id', $employeeId)
            ->latest()
            ->get();

        if ($requests->isEmpty()) {
            return $this->notFound('No requests found.');
        }

        return $this->ok(
            'Requests fetched successfully.',
            RequestResource::collection($requests)
        );
    }

    // Get one request with all its items and history
    public function getRequest(string $requestId): JsonResponse
    {
        $request = Request::with([
            'employee',
            'requestItems.item',
            'requestItems.requestItemUpdates',
        ])->find($requestId);

        if (! $request) {
            return $this->notFound('Request not found.');
        }

        return $this->ok(
            'Request fetched successfully.',
            new RequestResource($request)
        );
    }

    // Create a new request
    public function createRequest(CreateRequestRequest $request): JsonResponse
    {
        $data = $request->validated();

        DB::beginTransaction();

        try {

            $requisition = Request::create([
                'request_number' => 'REQ-'.Str::upper(Str::random(8)),
                'employee_id' => $data['employee_id'],
                'status' => $data['status'],
            ]);

            foreach ($data['items'] as $item) {

                $requestItem = RequestItem::create([
                    'request_id' => $requisition->id,
                    'item_id' => $item['item_id'],
                    'quantity' => $item['quantity'],
                    'status' => $item['status'],
                    'reason' => $item['reason'],
                    'needed_at' => $item['needed_at'],
                ]);

                RequestItemUpdate::create([
                    'request_item_id' => $requestItem->id,
                    'employee_id' => $data['employee_id'],
                    'item_id' => $item['item_id'],
                    'quantity' => $item['quantity'],
                    'status' => $item['status'],
                    'reason' => $item['reason'],
                    'needed_at' => $item['needed_at'],
                ]);
            }

            DB::commit();

            $requisition->load([
                'employee',
                'requestItems.item',
                'requestItems.requestItemUpdates',
            ]);

            return $this->created(
                'Request created successfully.',
                new RequestResource($requisition)
            );

        } catch (Throwable $e) {

            DB::rollBack();

            return $this->dump($e->getMessage());
        }
    }

    // Cancel the request
    public function cancelRequest(string $requestId): JsonResponse
    {
        $request = Request::find($requestId);

        if (! $request) {
            return $this->notFound('Request not found.');
        }

        $request->update(['status' => 'cancelled']);

        return $this->ok('Request cancelled successfully.');
    }

    // Add another item to an existing request
    public function addRequestItem(AddRequestItemRequest $request, string $requestId): JsonResponse
    {
        $requisition = Request::find($requestId);

        if (! $requisition) {
            return $this->notFound('Request not found.');
        }

        $data = $request->validated();

        DB::beginTransaction();

        try {

            $item = RequestItem::create([
                'request_id' => $requisition->id,
                'item_id' => $data['item_id'],
                'quantity' => $data['quantity'],
                'status' => $data['status'],
                'reason' => $data['reason'],
                'needed_at' => $data['needed_at'],
            ]);

            RequestItemUpdate::create([
                'request_item_id' => $item->id,
                'employee_id' => $requisition->employee_id,
                'item_id' => $data['item_id'],
                'quantity' => $data['quantity'],
                'status' => $data['status'],
                'reason' => $data['reason'],
                'needed_at' => $data['needed_at'],
            ]);

            DB::commit();

            return $this->created('Item added successfully.');

        } catch (Throwable $e) {

            DB::rollBack();

            return $this->dump($e->getMessage());
        }
    }

    // Update a request item
    public function updateRequestItem(UpdateRequestItemRequest $request, int $requestItemId): JsonResponse
    {
        $requestItem = RequestItem::with('request')->find($requestItemId);

        if (! $requestItem) {
            return $this->notFound('Request item not found.');
        }

        $data = $request->validated();

        DB::beginTransaction();

        try {

            $requestItem->update([
                'item_id' => $data['item_id'],
                'quantity' => $data['quantity'],
                'reason' => $data['reason'],
                'needed_at' => $data['needed_at'],
                'status' => $data['status'],
            ]);

            RequestItemUpdate::create([
                'request_item_id' => $requestItem->id,
                'employee_id' => $requestItem->request->employee_id,
                'item_id' => $data['item_id'],
                'quantity' => $data['quantity'],
                'status' => $data['status'],
                'reason' => $data['reason'],
                'needed_at' => $data['needed_at'],
            ]);

            DB::commit();

            return $this->ok('Request item updated successfully.');

        } catch (Throwable $e) {

            DB::rollBack();

            return $this->serverError($e->getMessage());
        }
    }

    // Remove a request item
    public function cancelRequestItem(int $requestItemId): JsonResponse
    {
        $item = RequestItem::find($requestItemId);

        if (! $item) {
            return $this->notFound('Request item not found.');
        }

        $item->update(['status' => 'cancelled']);

        return $this->ok('Request item cancelled successfully.');
    }

    // Approve or reject a request item
    public function updateRequestItemStatus(UpdateRequestItemStatusRequest $request, int $requestItemId): JsonResponse
    {
        $requestItem = RequestItem::with('request')->find($requestItemId);

        if (! $requestItem) {
            return $this->notFound('Request item not found.');
        }

        $data = $request->validated();

        DB::beginTransaction();

        try {

            $requestItem->update([
                'status' => $data['status'],
            ]);

            RequestItemUpdate::create([
                'request_item_id' => $requestItem->id,
                'employee_id' => $requestItem->request->employee_id,
                'item_id' => $requestItem->item_id,
                'quantity' => $requestItem->quantity,
                'status' => $data['status'],
                'reason' => $requestItem->reason,
                'needed_at' => $requestItem->needed_at,
            ]);

            DB::commit();

            return $this->ok('Request item status updated successfully.');

        } catch (Throwable $e) {

            DB::rollBack();

            return $this->serverError($e->getMessage());
        }
    }

    // Get the update history of a request item
    public function getRequestItemUpdates(int $requestItemId): JsonResponse
    {
        $updates = RequestItemUpdate::where('request_item_id', $requestItemId)
            ->latest()
            ->get();

        if ($updates->isEmpty()) {
            return $this->notFound('No updates found.');
        }

        return $this->ok(
            'Request item updates fetched successfully.',
            RequestItemUpdateResource::collection($updates)
        );
    }
}
