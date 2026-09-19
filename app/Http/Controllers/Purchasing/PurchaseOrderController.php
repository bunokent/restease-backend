<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\ItemInventoryLogType;
use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\ApprovePORequest;
use App\Http\Requests\Purchasing\DeclinePORequest;
use App\Http\Requests\Purchasing\MarkPOAsCompleteRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrder;
use App\Http\Resources\RequestResource;
use App\Http\Resources\SupplierResource;
use App\Models\Item;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class PurchaseOrderController extends ApiController
{
    public function index(): JsonResponse
    {
        $purchaseOrders = PurchaseOrder::with([
            'purchaseItems',
            'purchaseItems.requestItems',
            'purchaseItems.requestItems.request',
            'purchaseItems.itemDetail',
            'supplier',
        ])->get();

        return $this->ok('Purchase Orders fetched successfully.', $purchaseOrders);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems' => function ($builder) {
            $builder->where('status', '!=', 'declined');
        }, 'purchaseItems.requestItems' => function ($builder) {
            $builder->with(['request', 'request.employee'])->get();
        }, 'purchaseItems.itemDetail' => function ($builder) {
            return $builder->with('item');
        }, 'supplier'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        return $this->ok('Purchase order fetched successfully', $purchaseOrder);
    }

    public function update(UpdatePurchaseOrder $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                $existingIds = $purchaseOrder->purchaseItems->pluck('id')->toArray();
                $incomingIds = collect($data['purchase_items'])->pluck('id')->toArray();
                $purchaseItemsNotIncluded = array_diff($existingIds, $incomingIds);

                $activeIncomingItems = collect($data['purchase_items'])
                    ->filter(fn ($item) => ! ($item['rejected'] ?? false))
                    ->count();

                if (empty($incomingIds)) {
                    throw new \Exception('At least one purchase item must remain in the order.');
                }

                if ($activeIncomingItems === 0) {
                    throw new \Exception('At least one item must remain active. You cannot reject all items.');
                }

                $purchaseOrder->update([
                    'supplier_id' => $data['supplier_id'],
                    'sub_total' => $data['sub_total'],
                    'total' => $data['total'],
                    'tax_percentage' => $data['tax_percentage'],
                    'tax_amount' => $data['tax_amount'],
                    'mode_of_payment' => $data['mode_of_payment'],
                    'due_date' => $data['due_date'],
                ]);

                foreach ($purchaseItemsNotIncluded as $purchaseItemId) {
                    $purchaseItem = PurchaseItem::findOrFail($purchaseItemId);

                    foreach ($purchaseItem->requestItems as $requestItem) {
                        if ($requestItem->status == 'approved') {
                            $requestItem->update(['status' => 'pending']);
                        }
                    }
                    $purchaseItem->delete();
                }

                foreach ($data['purchase_items'] as $purchaseItemData) {
                    $pI = PurchaseItem::findOrFail($purchaseItemData['id']);

                    if ($purchaseItemData['rejected'] ?? false) {
                        $pI->update(['status' => 'declined']);
                        foreach ($pI->requestItems as $requestItem) {
                            if ($requestItem->status === 'approved') {
                                $requestItem->update([
                                    'status' => 'declined',
                                    'reason' => $purchaseItemData['rejected_reason'] ?? null,
                                ]);
                            }
                        }

                        continue;
                    }

                    $pI->update([
                        'quantity' => $purchaseItemData['quantity'],
                        'unit_price' => $purchaseItemData['unit_price'],
                        'total' => $purchaseItemData['total'],
                        'item_detail_id' => $purchaseItemData['item_detail_id'],
                    ]);

                    $pI->requestItems()->sync($purchaseItemData['request_item_ids']);
                }
            });
        } catch (\Throwable $throwable) {
            return $this->badRequest($throwable->getMessage());
        }

        $purchaseOrder->load([
            'purchaseItems' => function ($builder) {
                $builder->where('status', '!=', 'declined');
            },
            'purchaseItems.requestItems' => function ($builder) {
                $builder->with(['request', 'request.employee'])->where('status', '!=', 'declined');
            },
            'purchaseItems.itemDetail' => function ($builder) {
                return $builder->with('item');
            },
            'supplier',
        ]);

        return $this->ok('Purchase order updated successfully.', $purchaseOrder);
    }

    public function destroy(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if (in_array($purchaseOrder->status, ['pending', 'draft'])) {
            return $this->badRequest('Purchase order is not in pending status');
        }

        foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
            if ($purchaseItem->requestItems) {
                foreach ($purchaseItem->requestItems as $requestItem) {
                    $requestItem->update(['status' => 'pending']);

                    $requestItem->request->update(['status' => 'pending']);
                }
            }

            $purchaseItem->delete();
        }

        $purchaseOrder->delete();

        return $this->ok('Purchase order deleted successfully.');
    }

    public function decline(string $id, DeclinePORequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    foreach ($purchaseItem->requestItems as $requestItem) {
                        if ($requestItem->status === 'approved') {
                            $requestItem->update([
                                'status' => 'declined',
                                'reason' => $data['reason'],
                            ]);
                        }
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($poItem) => $poItem->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->where('status', '!=', 'declined')->doesntExist()) {
                        $req->update(['status' => 'declined']);
                    } elseif ($req->requestItems()->whereNotIn('status', ['pending', 'approved'])->doesntExist()) {
                        $req->update(['status' => 'completed']);
                    }
                }

                $purchaseOrder->update([
                    'status' => 'declined',
                    'denial_reason' => $data['reason'],
                ]);
            });
        } catch (\Throwable $throwable) {
            return $this->dump($throwable->getMessage());
        }

        return $this->ok('Purchase order declined.');
    }

    public function approve(string $id, ApprovePORequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    if ($purchaseItem->status === 'pending') {
                        $purchaseItem->update(['status' => 'approved']);
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($pI) => $pI->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->where('status', 'pending')->doesntExist()) {
                        $req->update(['status' => 'approved']);
                    }
                }

                $purchaseOrder->update([
                    'status' => 'approved',
                    'remarks' => $data['remarks'] ?? null,
                ]);
            });
        } catch (\Throwable $throwable) {
            return $this->dump($throwable->getMessage());
        }

        return $this->ok('Purchase order approved successfully.');
    }

    public function markAsCompleted(string $id, MarkPOAsCompleteRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with('purchaseItems')->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'approved') {
            return $this->badRequest('Purchase order is not in approved status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                $file = $data['receipt'];
                $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
                $path = $file->storeAs(
                    'receipts/'.now()->format('Y/m'),
                    $filename,
                    'local'
                );

                $purchaseOrder->purchaseItems()->where('status', 'approved')->update(['status' => 'completed']);

                $purchaseOrder->refresh();
                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    $itemDetail = $purchaseItem->itemDetail;
                    if ($purchaseItem->status === 'completed') {
                        foreach ($purchaseItem->requestItems as $requestItem) {
                            $requestItem->update(['status' => 'completed']);
                        }

                        $itemDetail->update([
                            'stock' => $itemDetail->stock + $purchaseItem->quantity,
                        ]);

                        $itemDetail->itemInventoryLogs()->create([
                            'item_detail_id' => $itemDetail->id,
                            'quantity_change' => $purchaseItem->quantity,
                            'purchase_order_id' => $purchaseOrder->id,
                            'type' => ItemInventoryLogType::Purchase->value,
                        ]);
                    }
                }

                $purchaseOrder->refresh();
                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($pI) => $pI->requestItems->pluck('request_id'))->unique();
                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->whereNotIn('status', ['approved', 'pending'])->doesntExist()) {
                        $req->update(['status' => 'completed']);
                    }
                }

                $purchaseOrder->update([
                    'status' => 'completed',
                    'receipt' => $path,
                ]);
            });
        } catch (\Throwable $e) {
            \Log::error('Mark as completed failed', [
                'po_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return $this->internalServerError('Failed to mark purchase order as completed. Please try again.');
        }

        $purchaseOrder->refresh();
        $purchaseOrder->load(['purchaseItems', 'purchaseItems.requestItems' => function ($builder) {
            $builder->with(['request', 'request.employee']);
        }, 'purchaseItems.itemDetail' => function ($builder) {
            return $builder->with('item');
        }, 'supplier']);

        return $this->ok('Purchase order marked as completed successfully.', $purchaseOrder);
    }

    public function viewReceipt(string $id)
    {
        $purchaseOrder = PurchaseOrder::findOrFail($id);

        if (! Auth::user()->hasRoleName(RoleName::Admin->value) && ! Auth::user()->hasRoleName(RoleName::PropertyCustodian->value)) {
            return $this->unauthorized();
        }

        $path = $purchaseOrder->receipt;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return $this->notFound('Receipt not found');
        }

        return response()->file(Storage::disk('local')->path($path));
    }

    public function bulkCreateIndex(HttpRequest $request): JsonResponse
    {
        $ids = $request->query('ids', '');

        if ($ids === '') {
            return $this->badRequest('No IDs provided');
        }

        $arrayIds = explode(',', $ids);

        foreach ($arrayIds as $id) {
            if (! Str::isUuid($id)) {
                return $this->badRequest('Invalid ID format');
            }
        }

        $requests = Request::with(['requestItems' => function ($builder) {
            $builder->where('status', 'pending');
        }, 'requestItems.itemDetail', 'requestItems.itemDetail.item'])->whereIn('id', $arrayIds)->get();
        $suppliers = Supplier::with(['itemDetails', 'itemDetails.item'])->get();

        $filteredRequest = $requests->filter(fn ($request) => $request->requestItems->isNotEmpty());

        return $this->ok('Data fetched successfully.', [
            'requests' => RequestResource::collection($filteredRequest),
            'suppliers' => SupplierResource::collection($suppliers),
        ]);
    }

    public function getApprovedPO(): JsonResponse
    {
        $po = PurchaseOrder::withCount('purchaseItems')->where('status', 'approved')->get();

        return $this->ok('Data fetched successfully.', $po);
    }

    public function getDraftPOs(HttpRequest $request): JsonResponse
    {
        $id = $request->query('id', '');

        if (empty($id) || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $purchaseOrders = PurchaseOrder::where('supplier_id', $id)->where('status', 'draft')->get();

        return $this->ok('Data fetched successfully.', $purchaseOrders);
    }

    public function createIndex(): JsonResponse
    {
        $items = Item::with(['itemDetails', 'itemDetails.suppliers'])->get();

        return $this->ok('Create PO data loaded.', $items);
    }

    public function restockIndex(): JsonResponse
    {
        $items = Item::whereHas('itemDetails', function ($query) {
            $query->whereColumn('stock', '<=', 'rop');
        })
            ->with([
                'itemDetails' => function ($query) {
                    $query->whereColumn('stock', '<=', 'rop');
                },
                'itemDetails.suppliers',
            ])
            ->get();

        return $this->ok('Create PO data loaded.', $items);
    }
}
