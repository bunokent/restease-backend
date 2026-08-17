<?php

namespace App\Http\Controllers\Requisition;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\AddRequestItemRequest;
use App\Http\Requests\Requisition\CreateRequestRequest;
use App\Http\Requests\Requisition\UpdateRequestItemRequest;
use App\Http\Requests\Requisition\UpdateRequestRequest;
use App\Http\Resources\ItemDetailResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\Requisition\RequestItemUpdateResource;
use App\Http\Resources\Requisition\RequestResource;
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

    public function getItems()
    {
        try {
            $items = Item::orderBy('name')->get();

            return response()->json([
                'data' => $items,
            ]);
        } catch (Throwable $e) {
            return response()->json([
                'message' => 'Failed to fetch items',
                'error' => $e->getMessage(),
            ], 500);
        }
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

    public function update(UpdateRequestRequest $request, string $id)
    {
        try {
            $validated = $request->validated();

            // Find the request
            $requestModel = Request::findOrFail($id);

            // Check if request is pending
            if ($requestModel->status !== 'pending') {
                return $this->dump('Only pending requests can be updated.');
            }

            $updatedRequest = null;

            DB::transaction(function () use ($validated, $requestModel, &$updatedRequest) {
                // Get employee_id from the request
                $employee_id = $requestModel->employee_id;

                // Get existing request items
                $existingItems = RequestItem::where('request_id', $requestModel->id)
                    ->orderBy('id')
                    ->get();

                // Create a map of existing items by their ID for easy lookup
                $existingItemsMap = $existingItems->keyBy('id');

                // Track which existing items are being kept/updated
                $processedItemIds = [];

                // Process each item from the request
                foreach ($validated['items'] as $index => $item) {
                    $item_detail_id = $item['item_detail_id'] ?? null;
                    $quantity = $item['quantity'];
                    $reason = $item['reason'] ?? null;
                    $needed_at = $item['needed_at'] ?? null;

                    // ✅ Get request_item_id from validated data
                    $request_item_id = $item['request_item_id'] ?? null;

                    // Case 1: Creating both new item and detail
                    if ($item_detail_id === null && isset($item['item_name']) && isset($item['item_type']) && isset($item['item_unit'])) {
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
                    elseif ($item_detail_id === null && isset($item['item_id'])) {
                        $item_detail = ItemDetail::create([
                            'item_id' => $item['item_id'],
                            'description' => $item['item_detail_description'],
                        ]);

                        $item_detail_id = $item_detail->id;
                    }
                    // Case 3: Invalid case - should not happen with proper validation
                    elseif ($item_detail_id === null) {
                        dump('Invalid item data provided.');

                        continue;
                    }

                    // Convert request_item_id to integer for comparison
                    $request_item_id_int = $request_item_id ? (int) $request_item_id : null;

                    // Check if this is an existing item (has request_item_id)
                    if ($request_item_id_int && $existingItemsMap->has($request_item_id_int)) {
                        // UPDATE EXISTING ITEM
                        $existingItem = $existingItemsMap->get($request_item_id_int);

                        // ALWAYS create an update record with OLD values before updating
                        RequestItemUpdate::create([
                            'request_item_id' => $existingItem->id,
                            'edited_by' => $employee_id,
                            'item_detail_id' => $existingItem->item_detail_id,
                            'quantity' => $existingItem->quantity,
                            'status' => $existingItem->status,
                            'reason' => $existingItem->reason,
                            'needed_at' => $existingItem->needed_at,
                        ]);

                        // Update the existing request item with NEW values
                        $existingItem->update([
                            'item_detail_id' => $item_detail_id,
                            'quantity' => $quantity,
                            'status' => 'pending',
                            'reason' => $reason,
                            'needed_at' => $needed_at,
                        ]);

                        $processedItemIds[] = $existingItem->id;
                    } else {
                        // ADD NEW ITEM
                        $requestItem = RequestItem::create([
                            'request_id' => $requestModel->id,
                            'item_detail_id' => $item_detail_id,
                            'quantity' => $quantity,
                            'status' => 'pending',
                            'reason' => $reason,
                            'needed_at' => $needed_at,
                        ]);

                        // Create initial update record for new items
                        RequestItemUpdate::create([
                            'request_item_id' => $requestItem->id,
                            'edited_by' => $employee_id,
                            'item_detail_id' => $item_detail_id,
                            'quantity' => $quantity,
                            'status' => 'pending',
                            'reason' => $reason,
                            'needed_at' => $needed_at,
                        ]);

                        $processedItemIds[] = $requestItem->id;
                    }
                }

                // MARK ITEMS FOR CANCELLATION (instead of deleting)
                $itemsToCancel = $existingItems->whereNotIn('id', $processedItemIds);

                foreach ($itemsToCancel as $itemToCancel) {
                    // ✅ UPDATE: Create update record with OLD values before cancelling
                    RequestItemUpdate::create([
                        'request_item_id' => $itemToCancel->id,
                        'edited_by' => $employee_id,
                        'item_detail_id' => $itemToCancel->item_detail_id,
                        'quantity' => $itemToCancel->quantity,
                        'status' => $itemToCancel->status, // Store the old status
                        'reason' => $itemToCancel->reason,
                        'needed_at' => $itemToCancel->needed_at,
                    ]);

                    // ✅ UPDATE: Update the request item status to 'cancelled' instead of deleting
                    $itemToCancel->update([
                        'status' => 'cancelled',
                        'reason' => 'Item removed from request',
                        // Keep the same quantity, item_detail_id, etc.
                    ]);

                    // ✅ ADDED: Create another update record showing the cancellation
                    RequestItemUpdate::create([
                        'request_item_id' => $itemToCancel->id,
                        'edited_by' => $employee_id,
                        'item_detail_id' => $itemToCancel->item_detail_id,
                        'quantity' => $itemToCancel->quantity,
                        'status' => 'cancelled',
                        'reason' => 'Item removed from request',
                        'needed_at' => $itemToCancel->needed_at,
                    ]);
                }

                // Load the updated request with relations
                $updatedRequest = Request::with([
                    'employee',
                    'requestItems.itemDetail',
                    'requestItems.requestItemUpdates',
                ])->find($requestModel->id);
            });

            return $this->ok(
                'Request updated successfully.',
                new RequestResource($updatedRequest)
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

    // Add another item to an existing request
    public function addRequestItem(AddRequestItemRequest $request, string $requestId): JsonResponse
    {
        $requisition = Request::find($requestId);

        if (! $requisition) {
            return $this->notFound('Request not found.');
        }

        $data = $request->validated();

        try {

            DB::Transaction(function () use ($data, $requisition) {
                $item = RequestItem::create([
                    'request_id' => $requisition->id,
                    'item_detail_id' => $data['item_id'],
                    'quantity' => $data['quantity'],
                    'status' => $data['status'],
                    'reason' => $data['reason'],
                    'needed_at' => $data['needed_at'],
                ]);

                RequestItemUpdate::create([
                    'request_item_id' => $item->id,
                    'employee_id' => $requisition->employee_id,
                    'item_detail_id' => $data['item_detail_id'],
                    'quantity' => $data['quantity'],
                    'status' => $data['status'],
                    'reason' => $data['reason'],
                    'needed_at' => $data['needed_at'],
                ]);
            });

            return $this->created('Item added successfully.');

        } catch (Throwable $e) {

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

        try {

            DB::Transaction(function () use ($requestItem, $data) {
                $requestItem->update([
                    'item_detail_id' => $data['item_detail_id'],
                    'quantity' => $data['quantity'],
                    'reason' => $data['reason'],
                    'needed_at' => $data['needed_at'],
                    'status' => $data['status'],
                ]);

                RequestItemUpdate::create([
                    'request_item_id' => $requestItem->id,
                    'employee_id' => $requestItem->request->employee_id,
                    'item_detail_id' => $data['item_detail_id'],
                    'quantity' => $data['quantity'],
                    'status' => $data['status'],
                    'reason' => $data['reason'],
                    'needed_at' => $data['needed_at'],
                ]);
            });

            return $this->ok('Request item updated successfully.');

        } catch (Throwable $e) {

            return $this->dump($e->getMessage());
        }
    }

    // Cancel a request item
    public function cancelRequestItem(string $requestId, string $requestItemId): JsonResponse
    {
        $item = RequestItem::where('item_id', $requestItemId)
            ->where('request_id', $requestId)
            ->first();

        if (! $item) {
            return $this->notFound('Request item not found.');
        }

        if ($item->status === 'approved') {
            return $this->forbidden('Request item is already approved.');
        }

        $item->update([
            'status' => 'cancelled',
        ]);

        return $this->ok('Request item cancelled successfully.');
    }

    // Get the update history of a request item
    public function getRequestItemUpdates(string $requestId): JsonResponse
    {
        $requestItems = RequestItem::where('request_id', $requestId);

        $updates = RequestItemUpdate::where('request_item_id', $requestItems->id);

        if (! $updates) {
            return $this->notFound('No updates found.');
        }

        return $this->ok(
            'Request item updates fetched successfully.',
            RequestItemUpdateResource::collection($updates)
        );
    }
}
