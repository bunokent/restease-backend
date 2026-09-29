<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateDeliveryRequest;
use App\Http\Requests\Purchasing\UpdateDeliveryRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DeliveryController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $search = $request->query('dn-search');
        $query = Delivery::with([
            'deliveryItems.returnItem',
            'purchaseOrder',
        ]);

        if (! empty($search)) {
            $query->whereRaw('LOWER(delivery_number) LIKE ?', [strtolower(trim($search)).'%']);
        }

        $deliveries = $query->orderByDesc('delivered_at')->paginate(8);

        // ── Stats ─────────────────────────────────────────────────────────
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();

        $stats = [
            'total' => Delivery::count(),

            'this_month' => Delivery::whereBetween('delivered_at', [
                $startOfMonth, $endOfMonth,
            ])->count(),

            'total_returned_qty' => (int) DB::table('return_items')
                ->sum('quantity'),

            'returns_this_month' => (int) DB::table('return_items')
                ->join('delivery_items', 'delivery_items.id', '=', 'return_items.delivery_item_id')
                ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                ->whereBetween('deliveries.delivered_at', [$startOfMonth, $endOfMonth])
                ->sum('return_items.quantity'),
        ];
        // ──────────────────────────────────────────────────────────────────

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';
        $deliveries->setPath(config('app.frontend_url').'/'.$role.'/deliveries');

        return $this->ok('Data fetched successfully', [
            ...$deliveries->toArray(),
            'stats' => $stats,
        ]);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID');
        }

        $delivery = Delivery::with([
            'deliveryItems.returnItem.replacementDelivery',
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item',
        ])->find($id);

        if (! $delivery) {
            return $this->notFound('Delivery not found');
        }

        return $this->ok('Data fetched successfully', $delivery);
    }

    public function createIndex(Request $request): JsonResponse
    {
        $id = $request->query('id', '');

        if ($id === '' || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $po = PurchaseOrder::with([
            'purchaseItems' => function ($query) {
                $query->whereIn('status', ['pending', 'partially_delivered', 'approved']);
            },
            'purchaseItems.itemDetail',
            'purchaseItems.itemDetail.item',
            'purchaseItems.deliveryItems',
            'supplier',
        ])->find($id);

        if ($po === null) {
            return $this->notFound('PO not found');
        }

        $po->purchaseItems->each(function ($purchaseItem) {
            $netReceived = $purchaseItem->deliveryItems->sum(
                fn ($di) => (float) $di->quantity - (float) $di->quantity_returned
            );

            $purchaseItem->remaining_quantity = max(
                (float) $purchaseItem->quantity - $netReceived,
                0
            );

            $purchaseItem->unsetRelation('deliveryItems');
        });

        return $this->ok('Data fetched successfully.', $po);
    }

    public function create(CreateDeliveryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is attached to your account.');
        }

        try {
            $delivery = DB::transaction(function () use ($data, $employee) {
                $delivery = Delivery::create([
                    'purchase_order_id' => $data['purchase_order_id'],
                    'delivery_number' => $data['delivery_number'],
                    'received_by' => $employee->id,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_person' => $data['delivery_person'],
                ]);

                $purchaseOrder = PurchaseOrder::with([
                    'deliveries.deliveryItems',
                    'purchaseItems.itemDetail.item',
                    'purchaseItems.deliveryItems',
                ])->findOrFail($data['purchase_order_id']);

                foreach ($data['delivery_items'] as $index => $item) {
                    $purchaseItem = $purchaseOrder->purchaseItems
                        ->firstWhere('id', $item['purchase_item_id']);

                    if (! $purchaseItem) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.purchase_item_id",
                            'The selected item does not belong to this purchase order.'
                        );
                    }

                    $received = (float) $item['quantity'];
                    $returnQty = (float) ($item['number_of_return'] ?? 0);

                    $previouslyReceived = (float) $purchaseOrder->deliveries
                        ->flatMap->deliveryItems
                        ->where('purchase_item_id', $purchaseItem->id)
                        ->sum(fn ($di) => (float) $di->quantity - (float) $di->quantity_returned);

                    $ordered = (float) $purchaseItem->quantity;
                    $remaining = max($ordered - $previouslyReceived, 0);

                    if ($received > $remaining) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'Your delivery must not exceed the remaining quantity '.$remaining.'.'
                        );
                    }

                    if ($returnQty > $received) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.number_of_return",
                            'The return quantity cannot exceed the delivered quantity.'
                        );
                    }

                    $deliveryItem = DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => $received,
                        'quantity_returned' => $returnQty,
                    ]);

                    if ($received > 0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $received,
                            logType: ItemInventoryLogType::Delivery->value,
                            delivery: $delivery,
                            note: 'Received via delivery',
                        );
                    }

                    if ($returnQty > 0) {
                        ReturnItem::create([
                            'delivery_item_id' => $deliveryItem->id,
                            'replacement_delivery_id' => $item['replacement_delivery_id'] ?? null,
                            'quantity' => $returnQty,
                            'reason' => $item['reason'],
                            'resolution' => $item['resolution'] ?? null,
                            'receipt_number' => $item['receipt_number'] ?? null,
                            'refunded_amount' => $item['refunded_amount'] ?? null,
                            'returned_at' => $item['returned_at'] ?? now(),
                        ]);

                        if ($purchaseItem->itemDetail) {
                            app(UpdateStock::class)->execute(
                                itemDetail: $purchaseItem->itemDetail,
                                stockChange: -$returnQty,
                                logType: ItemInventoryLogType::Return->value,
                                delivery: $delivery,
                                note: 'Returned via '.$delivery->delivery_number,
                            );
                        }
                    }

                    $netReceivedTotal = $previouslyReceived + ($received - $returnQty);

                    $purchaseItem->update([
                        'status' => $netReceivedTotal >= $ordered
                            ? 'delivered'
                            : 'partially_delivered',
                    ]);
                }

                $purchaseOrder->load('purchaseItems.deliveryItems');
                $allDelivered = $purchaseOrder->purchaseItems->every(function ($purchaseItem) {
                    $netReceived = $purchaseItem->deliveryItems->sum(
                        fn ($deliveryItem) => (float) $deliveryItem->quantity
                            - (float) $deliveryItem->quantity_returned
                    );

                    return $netReceived >= (float) $purchaseItem->quantity;
                });

                if ($allDelivered) {
                    $purchaseOrder->update(['status' => 'completed']);
                }

                return $delivery->load([
                    'deliveryItems.purchaseItem.itemDetail.item',
                    'deliveryItems.returnItem.replacementDelivery',
                    'purchaseOrder',
                ]);
            });

            return $this->created('Delivery created successfully.', $delivery);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create delivery', [
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
                'payload' => $data,
            ]);

            return $this->internalServerError(
                'Something went wrong while creating the delivery.'
            );
        }
    }

    public function updateIndex(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $delivery = Delivery::with([
            'deliveryItems.purchaseItem.itemDetail.item',
            'deliveryItems.returnItem.replacementDelivery',
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item',
            'purchaseOrder.purchaseItems.deliveryItems',
        ])->find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        $delivery->purchaseOrder->purchaseItems->each(function ($purchaseItem) use ($delivery) {
            // Net contributed by OTHER deliveries (this one will be fully reverted on update)
            $netOther = $purchaseItem->deliveryItems
                ->where('delivery_id', '!=', $delivery->id)
                ->sum(fn ($di) => (float) $di->quantity - (float) $di->quantity_returned);

            $purchaseItem->remaining_quantity = max(
                (float) $purchaseItem->quantity - $netOther,
                0
            );

            $purchaseItem->unsetRelation('deliveryItems');
        });

        return $this->ok('Data fetched successfully.', [
            'delivery' => $delivery,
            'purchase_order' => $delivery->purchaseOrder,
        ]);
    }

    public function update(UpdateDeliveryRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $delivery = Delivery::find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        $data = $request->validated();

        try {
            $delivery = DB::transaction(function () use ($data, $delivery) {
                $delivery->update([
                    'delivery_person' => $data['delivery_person'],
                    'delivered_at' => $data['delivered_at'],
                    'delivery_number' => $data['delivery_number'],
                ]);

                $purchaseOrder = PurchaseOrder::with([
                    'purchaseItems.itemDetail.item',
                ])->findOrFail($delivery->purchase_order_id);

                $existing = DeliveryItem::with('returnItem')
                    ->where('delivery_id', $delivery->id)
                    ->get()
                    ->keyBy('purchase_item_id');

                $incoming = collect($data['delivery_items'])
                    ->keyBy('purchase_item_id');

                $affectedPurchaseItemIds = [];

                foreach ($existing as $piId => $line) {
                    if ($incoming->has($piId)) {
                        continue;
                    }

                    $purchaseItem = $purchaseOrder->purchaseItems->firstWhere('id', $piId);

                    if ($purchaseItem?->itemDetail) {
                        if ((float) $line->quantity != 0.0) {
                            app(UpdateStock::class)->execute(
                                itemDetail: $purchaseItem->itemDetail,
                                stockChange: -(float) $line->quantity,
                                logType: ItemInventoryLogType::Delivery->value,
                                delivery: $delivery,
                                note: "Removed line from {$delivery->delivery_number} (update)",
                            );
                        }

                        if ((float) $line->quantity_returned != 0.0) {
                            app(UpdateStock::class)->execute(
                                itemDetail: $purchaseItem->itemDetail,
                                stockChange: (float) $line->quantity_returned,
                                logType: ItemInventoryLogType::Return->value,
                                delivery: $delivery,
                                note: "Removed return from {$delivery->delivery_number} (update)",
                            );
                        }
                    }

                    $affectedPurchaseItemIds[] = $piId;
                    $line->returnItem?->delete();
                    $line->delete();
                }

                foreach ($data['delivery_items'] as $index => $item) {
                    $purchaseItem = $purchaseOrder->purchaseItems
                        ->firstWhere('id', $item['purchase_item_id']);

                    if (! $purchaseItem) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.purchase_item_id",
                            'The selected item does not belong to this purchase order.'
                        );
                    }

                    $affectedPurchaseItemIds[] = $purchaseItem->id;

                    $newQty = (float) $item['quantity'];
                    $newReturnQty = (float) ($item['number_of_return'] ?? 0);

                    $netOther = (float) DeliveryItem::query()
                        ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                        ->where('deliveries.purchase_order_id', $delivery->purchase_order_id)
                        ->where('deliveries.id', '!=', $delivery->id)
                        ->where('delivery_items.purchase_item_id', $purchaseItem->id)
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity - delivery_items.quantity_returned), 0) as net')
                        ->value('net');

                    $ordered = (float) $purchaseItem->quantity;
                    $maxQty = max($ordered - $netOther, 0);

                    if ($newQty > $maxQty) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'The quantity must not exceed the remaining quantity '.$maxQty.'.'
                        );
                    }

                    if ($newReturnQty > $newQty) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.number_of_return",
                            'The return quantity cannot exceed the delivered quantity.'
                        );
                    }

                    $existingLine = $existing->get($purchaseItem->id);

                    $oldQty = $existingLine ? (float) $existingLine->quantity : 0.0;
                    $oldReturnQty = $existingLine ? (float) $existingLine->quantity_returned : 0.0;

                    $qtyChanged = $oldQty !== $newQty;
                    $returnQtyChanged = $oldReturnQty !== $newReturnQty;

                    if ($existingLine && ! $qtyChanged && ! $returnQtyChanged) {
                        if ($newReturnQty > 0) {
                            $existingLine->returnItem()->updateOrCreate(
                                ['delivery_item_id' => $existingLine->id],
                                [
                                    'replacement_delivery_id' => $item['replacement_delivery_id'] ?? null,
                                    'quantity' => $newReturnQty,
                                    'reason' => $item['reason'],
                                    'resolution' => $item['resolution'] ?? null,
                                    'receipt_number' => $item['receipt_number'] ?? null,
                                    'refunded_amount' => $item['refunded_amount'] ?? null,
                                    'returned_at' => $item['returned_at'] ?? now(),
                                ]
                            );
                        } elseif ($existingLine->returnItem) {
                            $existingLine->returnItem->delete();
                        }

                        continue;
                    }

                    // ── Update or create the delivery line ──
                    if ($existingLine) {
                        $existingLine->update([
                            'quantity' => $newQty,
                            'quantity_returned' => $newReturnQty,
                        ]);
                        $deliveryItem = $existingLine;
                    } else {
                        $deliveryItem = DeliveryItem::create([
                            'delivery_id' => $delivery->id,
                            'purchase_item_id' => $purchaseItem->id,
                            'quantity' => $newQty,
                            'quantity_returned' => $newReturnQty,
                        ]);
                    }

                    // Apply only the delivered quantity delta to stock.
                    $deliveryDelta = $newQty - $oldQty;
                    if ($deliveryDelta != 0.0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $deliveryDelta,
                            logType: ItemInventoryLogType::Delivery->value,
                            delivery: $delivery,
                            note: "Updated from delivery {$delivery->delivery_number}",
                        );
                    }

                    // Apply only the return quantity delta to stock.
                    $returnDelta = $newReturnQty - $oldReturnQty;
                    if ($returnDelta != 0.0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: -$returnDelta,
                            logType: ItemInventoryLogType::Return->value,
                            delivery: $delivery,
                            note: "Return updated from delivery {$delivery->delivery_number}",
                        );
                    }

                    if ($newReturnQty > 0) {
                        $deliveryItem->returnItem()->updateOrCreate(
                            ['delivery_item_id' => $deliveryItem->id],
                            [
                                'replacement_delivery_id' => $item['replacement_delivery_id'] ?? null,
                                'quantity' => $newReturnQty,
                                'reason' => $item['reason'],
                                'resolution' => $item['resolution'] ?? null,
                                'receipt_number' => $item['receipt_number'] ?? null,
                                'refunded_amount' => $item['refunded_amount'] ?? null,
                                'returned_at' => $item['returned_at'] ?? now(),
                            ]
                        );

                    } elseif ($deliveryItem->returnItem) {
                        $deliveryItem->returnItem->delete();
                    }
                }

                foreach (array_unique($affectedPurchaseItemIds) as $piId) {
                    $purchaseItem = $purchaseOrder->purchaseItems->firstWhere('id', $piId);
                    if (! $purchaseItem) {
                        continue;
                    }

                    $netReceived = (float) DeliveryItem::query()
                        ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                        ->where('deliveries.purchase_order_id', $delivery->purchase_order_id)
                        ->where('delivery_items.purchase_item_id', $piId)
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity - delivery_items.quantity_returned), 0) as net')
                        ->value('net');

                    $ordered = (float) $purchaseItem->quantity;

                    $status = 'pending';
                    if ($ordered > 0 && $netReceived >= $ordered) {
                        $status = 'delivered';
                    } elseif ($netReceived > 0) {
                        $status = 'partially_delivered';
                    }

                    $purchaseItem->update(['status' => $status]);
                }

                $allDelivered = $purchaseOrder->purchaseItems->every(function ($purchaseItem) use ($delivery) {
                    $netReceived = (float) DeliveryItem::query()
                        ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                        ->where('deliveries.purchase_order_id', $delivery->purchase_order_id)
                        ->where('delivery_items.purchase_item_id', $purchaseItem->id)
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity - delivery_items.quantity_returned), 0) as net')
                        ->value('net');

                    return $netReceived >= (float) $purchaseItem->quantity;
                });

                if ($allDelivered) {
                    $purchaseOrder->update(['status' => 'completed']);
                } elseif ($purchaseOrder->status === 'completed') {
                    $purchaseOrder->update(['status' => 'approved']);
                }

                $purchaseOrder->load('purchaseItems.itemDetail');

                return $delivery->fresh([
                    'deliveryItems.purchaseItem.itemDetail.item',
                    'deliveryItems.returnItem.replacementDelivery',
                    'purchaseOrder.purchaseItems.itemDetail.item',
                ]);
            });

            return $this->ok('Delivery updated successfully.', $delivery);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to update delivery', [
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
                'payload' => $data,
            ]);

            return $this->internalServerError(
                'Something went wrong while updating the delivery.'
            );
        }
    }

    public function getDeliveriesId(Request $request): JsonResponse
    {
        $poId = $request->query('purchase-order-id', '');

        if (! Str::isUuid($poId)) {
            return $this->badRequest('Invalid po id');
        }

        $deliveries = Delivery::where('purchase_order_id', $poId)->get();

        return $this->ok('Delivery Id fetched successfully', $deliveries);
    }

    public function getPendingDeliveryReturnsCount(): JsonResponse
    {
        $deliveriesCount = Delivery::whereHas('deliveryItems.returnItem', function ($query) {
            $query->where('resolution', 'pending');
        })->count();

        return $this->ok('Deliveries with pending return item fetched successfully', $deliveriesCount);
    }
}
