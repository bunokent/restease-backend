<?php

namespace App\Http\Controllers\Requisition;

use App\Actions\GenerateItemNumber;
use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Requisition\CreateItemRequestRequest;
use App\Http\Requests\Requisition\UpdateRequestItemRequest;
use App\Http\Resources\ItemDetailResource;
use App\Http\Resources\ItemResource;
use App\Http\Resources\Manufacturing\DashboardCasketRequest;
use App\Http\Resources\RequestItemResource;
use App\Http\Resources\RequestResource;
use App\Models\CasketRequest;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemDetail;
use App\Models\ManufacturedCasket;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    // Get the job orders assigned to an employee by their active role
    public function getJobOrders(string $userId): JsonResponse
    {
        $user = User::with('employee')->find($userId);

        if (! $user) {
            return $this->notFound('User not found.');
        }

        [$assignmentColumn, $requiredStatus] = match ($user->active_role) {
            RoleName::Carpenter->value => ['created_by', ManufacturedCasket::STATUS_CARPENTER_ACCEPTED],
            RoleName::Painter->value => ['painted_by', ManufacturedCasket::STATUS_PAINTER_ACCEPTED],
            RoleName::Designer->value => ['designed_by', ManufacturedCasket::STATUS_DESIGNER_ACCEPTED],
            default => [null, null],
        };

        if ($assignmentColumn === null || $requiredStatus === null) {
            return $this->forbidden('Only carpenters, painters, and designers can view job orders.');
        }

        $employeeId = $user->employee?->id;

        if (! $employeeId) {
            return $this->ok('Job orders fetched successfully.', []);
        }

        $jobs = CasketRequest::with([
            'casket',
            'manufacturedCasket.carpenter',
            'manufacturedCasket.painter',
            'manufacturedCasket.designer',
        ])
            ->whereHas('manufacturedCasket', fn ($query) => $query
                ->where($assignmentColumn, $employeeId)
                ->where('status', $requiredStatus)
            )
            ->orderBy('deadline')
            ->orderByDesc('id')
            ->get();

        return $this->ok(
            'Job orders fetched successfully.',
            DashboardCasketRequest::collection($jobs)->resolve()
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
            'requestItems.casketRequest.casket',
            'requestItems.casketRequest.manufacturedCasket',
            'requestItems.requestItemUpdates',
            'requestItems.requestItemUpdates.itemDetail',
            'transports.rider',
            'transports.dispatcher',
            'transports.items',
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
            'requestItems.casketRequest.casket',
            'requestItems.casketRequest.manufacturedCasket',
            'requestItems.requestItemUpdates',
            'requestItems.requestItemUpdates.itemDetail.item',
            'transports.rider',
            'transports.dispatcher',
            'transports.items',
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

            DB::transaction(function () use ($data, $employee_id, &$requisition, $request) {
                $requisition = Request::create([
                    'request_number' => 'REQ-'.Str::upper(Str::random(8)),
                    'employee_id' => $employee_id,
                    'emp_role' => $data['emp_role'],
                    'status' => 'pending',
                ]);

                foreach ($data['items'] as $index => $item) {
                    $item_detail_id = $item['item_detail_id'] ?? null;

                    // Image uploaded by the requestor for a new item detail they are creating.
                    $imagePath = null;
                    if ($request->hasFile("items.$index.image")) {
                        $imagePath = $request->file("items.$index.image")
                            ->store('request_items', 'public');
                    }

                    if ($item_detail_id === null) {
                        // Case 1: Creating both new item and detail.
                        // Requesters only ever create standard, non-wake
                        // items; inventory manages those flags afterwards.
                        if (isset($item['item_name'], $item['item_unit'], $item['item_detail_description'])) {
                            $newItem = Item::create([
                                'name' => $item['item_name'],
                                'type' => ItemType::Standard->value,
                                'unit' => $item['item_unit'],
                                'is_wake_item' => false,
                            ]);

                            $item_detail = ItemDetail::create([
                                'item_id' => $newItem->id,
                                'item_number' => app(GenerateItemNumber::class)->execute(),
                                'description' => $item['item_detail_description'],
                                'image' => $imagePath,
                            ]);

                            $item_detail_id = $item_detail->id;
                        }
                        // Case 2: Creating new detail for existing item
                        elseif (isset($item['item_id'])) {
                            $item_detail = ItemDetail::create([
                                'item_id' => $item['item_id'],
                                'item_number' => app(GenerateItemNumber::class)->execute(),
                                'description' => $item['item_detail_description'],
                                'image' => $imagePath,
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
                        'casket_request_id' => $this->isManufacturingRequester($data['emp_role'])
                            ? ($item['casket_request_id'] ?? null)
                            : null,
                        'quantity' => $item['quantity'],
                        'status' => 'pending',
                        'reason' => $item['reason'] ?? null,
                        'needed_at' => $item['needed_at'],
                        'image_path' => $imagePath,
                        'image_url' => $imagePath
                            ? Storage::disk('public')->url($imagePath)
                            : null,
                    ]);

                    RequestItemUpdate::create([
                        'request_item_id' => $requestItem->id,
                        'edited_by' => $employee_id,
                        'item_detail_id' => $item_detail_id,
                        'quantity' => $item['quantity'],
                        'status' => 'pending',
                        'reason' => $item['reason'] ?? null,
                        'needed_at' => $item['needed_at'],
                        'image_path' => $imagePath,
                        'image_url' => $imagePath
                            ? Storage::disk('public')->url($imagePath)
                            : null,
                    ]);
                }

                $requisition->load([
                    'employee',
                    'requestItems.itemDetail',
                    'requestItems.casketRequest.casket',
                    'requestItems.casketRequest.manufacturedCasket',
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

        $data = $request->validated();
        $employeeId = $requestItem->request->employee_id;
        $canLinkJobOrder = $this->isManufacturingRequester($requestItem->request->emp_role);

        if (array_key_exists('casket_request_id', $data) && ! $canLinkJobOrder) {
            return $this->forbidden(
                'Only carpenter, painter, and designer requests can be linked to a job order.'
            );
        }

        try {
            DB::transaction(function () use ($request, $requestItem, $data, $employeeId, $canLinkJobOrder) {
                // ---- Snapshot BEFORE update ----
                RequestItemUpdate::create([
                    'request_item_id' => $requestItem->id,
                    'edited_by' => $employeeId,
                    'item_detail_id' => $requestItem->item_detail_id,
                    'quantity' => $requestItem->quantity,
                    'status' => $requestItem->status,
                    'reason' => $requestItem->reason,
                    'needed_at' => $requestItem->needed_at,
                    'image_path' => $requestItem->image_path,
                    'image_url' => $requestItem->image_url,
                ]);

                // ---- Resolve item detail ----
                $itemDetailId = $this->resolveItemDetailId($data);
                if ($itemDetailId === null) {
                    // Throw instead of dump() so the transaction rolls back
                    throw new \RuntimeException('Invalid item data provided.');
                }

                // ---- Resolve image handling ----
                $newImagePath = $this->resolveImageUpdate($request, $requestItem);

                // ---- Apply new state ----
                $newState = [
                    'item_detail_id' => $itemDetailId,
                    'quantity' => $data['quantity'],
                    'status' => 'pending',
                    'reason' => $data['reason'] ?? null,
                    'needed_at' => $data['needed_at'],
                    'image_path' => $newImagePath,
                    'image_url' => $newImagePath
                         ? Storage::disk('public')->url($newImagePath)
                         : null,
                ];

                if ($canLinkJobOrder && array_key_exists('casket_request_id', $data)) {
                    $newState['casket_request_id'] = $data['casket_request_id'];
                }

                $requestItem->update($newState);
            });

            $requestItem->refresh()->load([
                'itemDetail.item',
                'casketRequest.casket',
                'casketRequest.manufacturedCasket',
                'requestItemUpdates',
            ]);

            return $this->ok(
                'Request item updated successfully.',
                new RequestItemResource($requestItem)
            );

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
        $canLinkJobOrder = $this->isManufacturingRequester($requestModel->emp_role);

        if (array_key_exists('casket_request_id', $data) && ! $canLinkJobOrder) {
            return $this->forbidden(
                'Only carpenter, painter, and designer requests can be linked to a job order.'
            );
        }

        try {
            $newItem = null;

            DB::transaction(function () use ($requestModel, $data, $employeeId, $canLinkJobOrder, &$newItem) {
                $itemDetailId = $this->resolveItemDetailId($data);
                if ($itemDetailId === null) {
                    throw new \RuntimeException('Invalid item data provided.');
                }

                $newItem = RequestItem::create([
                    'request_id' => $requestModel->id,
                    'item_detail_id' => $itemDetailId,
                    'casket_request_id' => $canLinkJobOrder
                        ? ($data['casket_request_id'] ?? null)
                        : null,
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

            $newItem->load([
                'itemDetail.item',
                'casketRequest.casket',
                'casketRequest.manufacturedCasket',
                'requestItemUpdates',
            ]);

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
     * Job-order links are only available to the manufacturing roles that own
     * a casket job order.
     */
    private function isManufacturingRequester(?string $role): bool
    {
        return in_array($role, [
            RoleName::Carpenter->value,
            RoleName::Painter->value,
            RoleName::Designer->value,
        ], true);
    }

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

        // Case 1: new item + new detail. Requesters always create standard,
        // non-wake items; inventory manages those flags afterwards.
        if (
            isset($item['item_name'], $item['item_unit'], $item['item_detail_description'])
        ) {
            $newItem = Item::create([
                'name' => $item['item_name'],
                'type' => ItemType::Standard->value,
                'unit' => $item['item_unit'],
                'is_wake_item' => false,
            ]);

            $itemDetail = ItemDetail::create([
                'item_id' => $newItem->id,
                'item_number' => app(GenerateItemNumber::class)->execute(),
                'description' => $item['item_detail_description'],
            ]);

            return (string) $itemDetail->id;
        }

        // Case 2: new detail for existing item
        if (isset($item['item_id'], $item['item_detail_description'])) {
            $itemDetail = ItemDetail::create([
                'item_id' => $item['item_id'],
                'item_number' => app(GenerateItemNumber::class)->execute(),
                'description' => $item['item_detail_description'],
            ]);

            return (string) $itemDetail->id;
        }

        return null;
    }

    /**
     * Decide the new image_path for the item.
     *
     * Rules:
     *  - New file uploaded  → delete old, store new, return new path
     *  - remove_image=true  → delete old, return null
     *  - Nothing sent       → keep existing path unchanged
     */
    private function resolveImageUpdate($request, RequestItem $requestItem): ?string
    {
        // 1) New file uploaded
        if ($request->hasFile('image')) {
            // Delete old file if any
            if ($requestItem->image_path) {
                Storage::disk('public')->delete($requestItem->image_path);
            }

            return $request->file('image')->store('request_items', 'public');
        }

        // 2) Explicit removal requested
        if ($request->boolean('remove_image')) {
            if ($requestItem->image_path) {
                Storage::disk('public')->delete($requestItem->image_path);
            }

            return null;
        }

        // 3) No image change → keep existing
        return $requestItem->image_path;
    }
}
