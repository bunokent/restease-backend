<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\UpdatePurchaseOrder;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PurchaseOrderController extends ApiController
{
    public function index(): JsonResponse
    {
        $purchaseOrders = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems' => function ($builder) {
            $builder->with('request');
        }, 'purchaseItems.itemDetail'])->get();

        return $this->ok('Purchase Orders fetched successfully.', $purchaseOrders);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems' => function ($builder) {
            $builder->with(['request', 'request.employee']);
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
                $purchaseOrder->update([
                    'supplier_id' => $data['supplier_id'],
                    'sub_total' => $data['sub_total'],
                    'total' => $data['total'],
                    'tax_percentage' => $data['tax_percentage'],
                    'tax_amount' => $data['tax_amount'],
                    'mode_of_payment' => $data['mode_of_payment'],
                    'due_date' => $data['due_date'],
                ]);

                $existingIds = $purchaseOrder->purchaseItems->pluck('id')->toArray();
                $incomingIds = collect($data['purchase_items'])->pluck('id')->toArray();
                $purchaseItemsNotIncluded = array_diff($existingIds, $incomingIds);

                foreach ($purchaseItemsNotIncluded as $purchaseItemId) {
                    $purchaseItem = PurchaseItem::findOrFail($purchaseItemId);

                    foreach ($purchaseItem->requestItems as $requestItem) {
                        $requestItem->update(['status' => 'pending']);
                    }
                    $purchaseItem->delete();
                }

                foreach ($data['purchase_items'] as $purchaseItem) {
                    $pI = PurchaseItem::findOrFail($purchaseItem['id']);

                    if ($purchaseItem['rejected'] ?? false) {
                        foreach ($pI->requestItems as $requestItem) {
                            $requestItem->update([
                                'status' => 'declined',
                                'reason' => $purchaseItem['rejected_reason'] ?? null,
                            ]);
                        }

                        $pI->delete();

                        continue;
                    }

                    $pI->update([
                        'quantity' => $purchaseItem['quantity'],
                        'unit_price' => $purchaseItem['unit_price'],
                        'total' => $purchaseItem['total'],
                        'item_detail_id' => $purchaseItem['item_detail_id'],
                    ]);

                    $pI->requestItems()->sync($purchaseItem['request_item_ids']);
                }
            });
        } catch (\Throwable $throwable) {
            return $this->dump($throwable->getMessage());
        }

        $purchaseOrder->load(['purchaseItems', 'purchaseItems.requestItems' => function ($builder) {
            $builder->with(['request', 'request.employee']);
        }, 'purchaseItems.itemDetail' => function ($builder) {
            return $builder->with('item');
        }, 'supplier']);

        return $this->ok('Purchase order updated successfully.', $purchaseOrder->refresh());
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

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
            foreach ($purchaseItem->requestItems as $requestItem) {
                $requestItem->update(['status' => 'pending']);

                $requestItem->request->update(['status' => 'pending']);
            }

            $purchaseItem->delete();
        }

        $purchaseOrder->delete();

        return $this->ok('Purchase order deleted successfully.');
    }
}
