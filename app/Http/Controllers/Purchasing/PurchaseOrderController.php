<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\ApprovePORequest;
use App\Http\Requests\Purchasing\DeclinePORequest;
use App\Http\Requests\Purchasing\MarkPOAsCompleteRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrder;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
                        $requestItem->update([
                            'status' => 'declined',
                            'reason' => $data['reason'],
                        ]);
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($poItem) => $poItem->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->where('status', '!=', 'declined')->doesntExist()) {
                        $req->update(['status' => 'declined']);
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
                    foreach ($purchaseItem->requestItems as $requestItem) {
                        $requestItem->update([
                            'status' => 'approved',
                        ]);
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($pI) => $pI->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->where('status', '!=', 'approved')->doesntExist()) {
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

        $purchaseOrder = PurchaseOrder::find($id);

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

        if (! auth()->user()->employee->hasRoleName(RoleName::Admin->value) && ! auth()->user()->employee->hasRoleName(RoleName::PropertyCustodian->value)) {
            return $this->unauthorized();
        }

        $path = $purchaseOrder->receipt;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return $this->notFound('Receipt not found');
        }

        return response()->file(Storage::disk('local')->path($path));
    }
}
