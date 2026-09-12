<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\CreateItemRequestRequest;
use App\Http\Requests\Requisition\UpdateRequestItemRequest;
use App\Http\Resources\ItemDetailResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\RequestItemResource;
use App\Http\Resources\RequestResource;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemDetail;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ItemRequestController extends ApiController
{
    public function index(): JsonResponse
    {
        $items = Item::all();

        return $this->ok(
            'Items fetched successfully.',
            ItemResource::collection($items)
        );
    }

    public function getItemDetails(string $itemId): JsonResponse
    {
        $details = ItemDetail::where('item_id', $itemId)->get();

        return $this->ok(
            'Item details fetched successfully.',
            ItemDetailResource::collection($details)
        );
    }

    // Get all requests of an employee
    public function getRequests(string $userId): JsonResponse
    {
        $employeeId = Employee::where('user_id', $userId)->value('id');

        $emp_role = User::where('id', $userId)->value('active_role');

        $requests = Request::with([
            'requestItems',
            'requestItems.itemDetail',
            'requestItems.itemDetail.item',
            'requestItems.requestItemUpdates',
            'requestItems.requestItemUpdates.itemDetail',
        ])
            ->where('employee_id', $employeeId)
            ->where('emp_role', $emp_role)
            ->latest()
            ->get();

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
            'requestItems',
            'requestItems.itemDetail',
            'requestItems.itemDetail.item',
            'requestItems.requestItemUpdates',
            'requestItems.requestItemUpdates.itemDetail',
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
    public function createRequest(CreateItemRequestRequest $request): JsonResponse
    {
        $data = $request->validated();

        $employee_id = Employee::where('user_id', $data['user_id'])->value('id');

        try {
            $requisition = null;

            DB::transaction(function () use ($data, $employee_id, &$requisition) {
                $requisition = Request::create([
                    'request_number' => 'REQ-'.Str::upper(Str::random(8)),
                    'employee_id' => $employee_id,
                    'emp_role' => $data['emp_role'],
                    'status' => 'pending',
                ]);

                foreach ($data['items'] as $item) {
                    $item_detail_id = $item['item_detail_id'] ?? null;

                    if ($item_detail_id === null) {
                        // Case 1: Creating both new item and detail
                        if (isset($item['item_name']) && isset($item['item_type']) && isset($item['item_unit'])) {
                            $newItem = Item::create([
                                'name' => $item['item_name'],
                                'type' => $item['item_type'],
                                'unit' => $item['item_unit'],
                            ]);

                            $item_detail = ItemDetail::create([
                                'item_id' => $newItem->id,
                                'description' => $item['item_detail_description'],
                            ]);

                            $item_detail_id = $item_detail->id;
                        }
                        // Case 2: Creating new detail for existing item
                        elseif (isset($item['item_id'])) {
                            $item_detail = ItemDetail::create([
                                'item_id' => $item['item_id'],
                                'description' => $item['item_detail_description'],
                            ]);

                            $item_detail_id = $item_detail->id;
                        }
                        // Case 3: Invalid case - should not happen with proper validation
                        else {
                            dump('Invalid item data provided.');
                        }
                    }

                    $requestItem = RequestItem::create([
                        'request_id' => $requisition->id,
                        'item_detail_id' => $item_detail_id,
                        'quantity' => $item['quantity'],
                        'status' => 'pending',
                        'reason' => $item['reason'] ?? null,
                        'needed_at' => $item['needed_at'] ?? null,
                    ]);

                    RequestItemUpdate::create([
                        'request_item_id' => $requestItem->id,
                        'edited_by' => $employee_id,
                        'item_detail_id' => $item_detail_id,
                        'quantity' => $item['quantity'],
                        'status' => 'pending',
                        'reason' => $item['reason'] ?? null,
                        'needed_at' => $item['needed_at'] ?? null,
                    ]);
                }

                $requisition->load([
                    'employee',
                    'requestItems.itemDetail',
                    'requestItems.requestItemUpdates',
                ]);
            });

            return $this->created(
                'Request created successfully.',
                new RequestResource($requisition)
            );

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // Cancel the request
    public function cancelRequest(string $requestId): JsonResponse
    {
        $request = Request::with('requestItems')->find($requestId);

        if (! $request) {
            return $this->notFound('Request not found.');
        }

        // Prevent cancellation if already approved
        if ($request->status === 'approved') {
            return $this->forbidden('Approved requests cannot be cancelled.');
        }

        try {
            DB::transaction(function () use ($request) {
                $request->update([
                    'status' => 'cancelled',
                ]);

                $request->requestItems()->update([
                    'status' => 'cancelled',
                ]);
            });
        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }

        return $this->ok('Request cancelled successfully.');
    }

    // Update a request item
    public function updateRequestItem(UpdateRequestItemRequest $request, int $requestItemId): JsonResponse
    {
        $requestItem = RequestItem::with('request')->find($requestItemId);

        if (! $requestItem) {
            return $this->notFound('Request item not found.');
        }

        if ($requestItem->request->status !== 'pending') {
            return $this->forbidden('Only pending requests can be updated.');
        }

        if ($requestItem->status !== 'pending') {
            return $this->forbidden('Only pending items can be updated.');
        }

        $data = $request->validated();
        $employeeId = $requestItem->request->employee_id;

        try {
            DB::transaction(function () use ($requestItem, $data, $employeeId) {
                // Snapshot the state BEFORE update.
                RequestItemUpdate::create([
                    'request_item_id' => $requestItem->id,
                    'edited_by' => $employeeId,
                    'item_detail_id' => $requestItem->item_detail_id,
                    'quantity' => $requestItem->quantity,
                    'status' => $requestItem->status,
                    'reason' => $requestItem->reason,
                    'needed_at' => $requestItem->needed_at,
                ]);

                $itemDetailId = $this->resolveItemDetailId($data);
                if ($itemDetailId === null) {
                    throw new \RuntimeException('Invalid item data provided.');
                }

                // Apply new state to RequestItem (which now IS the new snapshot).
                $requestItem->update([
                    'item_detail_id' => $itemDetailId,
                    'quantity' => $data['quantity'],
                    'status' => 'pending',   // edit re-opens the line
                    'reason' => $data['reason'] ?? null,
                    'needed_at' => $data['needed_at'] ?? null,
                ]);
            });

            $requestItem->refresh()->load(['itemDetail.item', 'requestItemUpdates']);

            return $this->ok('Request item updated successfully.', new RequestItemResource($requestItem));

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // Add Item to an existing request
    public function addRequestItem(UpdateRequestItemRequest $request, string $requestId): JsonResponse
    {
        $requestModel = Request::find($requestId);

        if (! $requestModel) {
            return $this->notFound('Request not found.');
        }

        if ($requestModel->status !== 'pending') {
            return $this->forbidden('Only pending requests can be updated.');
        }

        $data = $request->validated();
        $employeeId = $requestModel->employee_id;

        try {
            $newItem = null;

            DB::transaction(function () use ($requestModel, $data, $employeeId, &$newItem) {
                $itemDetailId = $this->resolveItemDetailId($data);
                if ($itemDetailId === null) {
                    throw new \RuntimeException('Invalid item data provided.');
                }

                $newItem = RequestItem::create([
                    'request_id' => $requestModel->id,
                    'item_detail_id' => $itemDetailId,
                    'quantity' => $data['quantity'],
                    'status' => 'pending',
                    'reason' => $data['reason'] ?? null,
                    'needed_at' => $data['needed_at'] ?? null,
                ]);

                // Initial audit row — matches createRequest() pattern.
                RequestItemUpdate::create([
                    'request_item_id' => $newItem->id,
                    'edited_by' => $employeeId,
                    'item_detail_id' => $itemDetailId,
                    'quantity' => $data['quantity'],
                    'status' => 'pending',
                    'reason' => $data['reason'] ?? null,
                    'needed_at' => $data['needed_at'] ?? null,
                ]);
            });

            $newItem->load(['itemDetail.item', 'requestItemUpdates']);

            return $this->created('Request item added successfully.', new RequestItemResource($newItem));

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // Cancel a request item
    public function cancelRequestItem(string $requestId, string $requestItemId): JsonResponse
    {
        $requestItem = RequestItem::with('request')
            ->where('id', $requestItemId)
            ->where('request_id', $requestId)
            ->first();

        if (! $requestItem) {
            return $this->notFound('Request item not found.');
        }

        if ($requestItem->request->status !== 'pending') {
            return $this->forbidden('Only pending requests can be updated.');
        }

        if ($requestItem->status !== 'pending') {
            return $this->forbidden('Only pending items can be cancelled.');
        }

        $employeeId = $requestItem->request->employee_id;

        try {
            DB::transaction(function () use ($requestItem, $employeeId) {
                RequestItemUpdate::create([
                    'request_item_id' => $requestItem->id,
                    'edited_by' => $employeeId,
                    'item_detail_id' => $requestItem->item_detail_id,
                    'quantity' => $requestItem->quantity,
                    'status' => $requestItem->status,   // 'pending'
                    'reason' => $requestItem->reason,
                    'needed_at' => $requestItem->needed_at,
                ]);

                $requestItem->update([
                    'status' => 'cancelled',
                    'reason' => 'Item removed from request',
                ]);
            });

            return $this->ok('Request item cancelled successfully.');

        } catch (Throwable $e) {
            return $this->dump($e->getMessage());
        }
    }

    // =============== HELPER FUNCTIONS ==================
    /**
     * Resolve the item_detail_id from a validated item payload.
     * Handles 3 cases:
     *   1. Create new Item + new ItemDetail
     *   2. Create new ItemDetail for existing Item
     *   3. Use existing item_detail_id
     *
     * @return int|null null if the payload is invalid
     */
    private function resolveItemDetailId(array $item): ?string
    {
        $item_detail_id = $item['item_detail_id'] ?? null;

        // Case 3: existing detail — return the UUID as-is (no int cast!)
        if ($item_detail_id !== null) {
            return (string) $item_detail_id;
        }

        // Case 1: new item + new detail
        if (
            isset($item['item_name'], $item['item_type'], $item['item_unit'], $item['item_detail_description'])
        ) {
            $newItem = Item::create([
                'name' => $item['item_name'],
                'type' => $item['item_type'],
                'unit' => $item['item_unit'],
            ]);

            $itemDetail = ItemDetail::create([
                'item_id' => $newItem->id,
                'description' => $item['item_detail_description'],
            ]);

            return (string) $itemDetail->id;
        }

        // Case 2: new detail for existing item
        if (isset($item['item_id'], $item['item_detail_description'])) {
            $itemDetail = ItemDetail::create([
                'item_id' => $item['item_id'],
                'description' => $item['item_detail_description'],
            ]);

            return (string) $itemDetail->id;
        }

        return null;
    }
}
