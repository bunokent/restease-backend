<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\CasketInventoryLogType;
use App\Enums\ItemInventoryLogType;
use App\Enums\ReturnResolution;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Concerns\FiltersByYearMonth;
use App\Http\Requests\Purchasing\CreateDeliveryRequest;
use App\Http\Requests\Purchasing\CreateReturnDeliveryRequest;
use App\Http\Requests\Purchasing\UpdateDeliveryRequest;
use App\Http\Requests\Purchasing\UpdateReturnDeliveryRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnItem;
use App\Models\ReturnSlip;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class DeliveryController extends ApiController
{
    use FiltersByYearMonth;

    public function index(Request $request): JsonResponse
    {
        $search = $request->query('dn-search');
        $query = Delivery::with([
            'deliveryItems.returnItems',
            'purchaseOrder',
            'originReturnSlip',
            'returnSlips',
            'rider',
            // Lets the list tell whether a net_15 delivery is already invoiced
            // (and therefore locked for editing).
            'invoice',
        ]);

        if (! empty($search)) {
            $query->whereRaw('LOWER(delivery_number) LIKE ?', [strtolower(trim($search)).'%']);
        }

        $this->applyYearMonthFilter($query, $request, 'delivered_at');

        $deliveries = $query->orderByDesc('delivered_at')->paginate(8);

        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();

        $stats = [
            'total' => Delivery::count(),

            'this_month' => Delivery::whereBetween('delivered_at', [
                $startOfMonth, $endOfMonth,
            ])->count(),

            'total_inbound' => Delivery::where('type', 'inbound')->count(),
            'total_replacement' => Delivery::where('type', 'return')->count(),
        ];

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

        $delivery = Delivery::find($id);

        if (! $delivery) {
            return $this->notFound('Delivery not found');
        }

        $delivery->load([
            'deliveryItems.purchaseItem.itemDetail.item',
            'deliveryItems.returnItems',
            'deliveryItems.replacementReturns',
            'rider',
            'invoice',
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item',
            'originReturnSlip.preparedBy',
            'originReturnSlip.delivery.purchaseOrder.supplier',
            'returnSlips' => function ($query) {
                $query->with('preparedBy')->withCount('returnItems');
            },
        ]);

        // Expose each line's computed warranty expiry so the details page can
        // render it without lazy-loading the delivery per item.
        $delivery->deliveryItems->each(function (DeliveryItem $item) use ($delivery) {
            $item->setRelation('delivery', $delivery);
            $item->setAttribute('warranty_expires_at', $item->warrantyExpiresAt());
        });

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
                $query->whereIn('status', ['pending', 'partially_delivered', 'approved'])
                    // Lines closed short no longer expect stock, so they must not
                    // be offered when recording a delivery.
                    ->where(function ($query) {
                        $query->whereNull('fulfillment_status')
                            ->orWhere('fulfillment_status', '!=', 'cancelled_remaining');
                    });
            },
            'purchaseItems.itemDetail',
            'purchaseItems.itemDetail.item',
            'supplier',
        ])->find($id);

        if ($po === null) {
            return $this->notFound('PO not found');
        }

        // How much is still deliverable: the ordered quantity less everything
        // received through *inbound* deliveries (the materialized counter).
        $po->purchaseItems->each(function ($purchaseItem) {
            $purchaseItem->remaining_quantity = max(
                (float) $purchaseItem->quantity - (float) $purchaseItem->number_of_deliveries,
                0
            );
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

        // Only inbound deliveries add to the pay-on-purchase delivered quantity;
        // return / replacement deliveries are tracked separately.
        $isInbound = ($data['type'] ?? 'inbound') === 'inbound';

        try {
            $delivery = DB::transaction(function () use ($data, $employee, $isInbound) {
                $delivery = Delivery::create([
                    'purchase_order_id' => $data['purchase_order_id'],
                    'type' => $data['type'] ?? 'inbound',
                    'delivery_source' => $data['delivery_source'],
                    'employee_id' => $data['employee_id'] ?? null,
                    'delivery_number' => $this->resolveDeliveryNumber(
                        $data['delivery_source'],
                        $data['delivery_number'] ?? null,
                        null,
                        $data['delivered_at'],
                    ),
                    'received_by' => $employee->id,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_person' => $data['delivery_person'] ?? null,
                ]);

                $purchaseOrder = PurchaseOrder::with([
                    'purchaseItems.itemDetail.item',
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

                    // A line closed short (cancelled_remaining) is settled — the
                    // shortfall returned to the request pool — so it can never
                    // receive another delivery.
                    if ($purchaseItem->fulfillment_status === 'cancelled_remaining') {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.purchase_item_id",
                            'This item was closed short and can no longer receive a delivery.'
                        );
                    }

                    $received = (float) $item['quantity'];
                    // Received so far comes from the inbound-only counter, so
                    // return/replacement deliveries never free up quantity.
                    $previouslyReceived = (float) $purchaseItem->number_of_deliveries;

                    $ordered = (float) $purchaseItem->quantity;
                    $remaining = max($ordered - $previouslyReceived, 0);

                    app(ValidateQuantity::class)->execute(
                        unit: $purchaseItem->itemDetail?->item?->unit,
                        quantity: $received,
                        field: "delivery_items.{$index}.quantity",
                    );

                    if ($received > $remaining) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'Your delivery must not exceed the remaining quantity '.$remaining.'.'
                        );
                    }

                    $deliveryItem = DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => $received,
                        'quantity_returned' => 0,
                        'warranty' => $item['warranty'],
                        'warranty_unit' => $item['warranty_unit'],
                    ]);

                    if ($isInbound) {
                        $purchaseItem->increment('number_of_deliveries', $received);
                    }

                    if ($received > 0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $received,
                            logType: ItemInventoryLogType::Delivery->value,
                            delivery: $delivery,
                            note: 'Received via delivery',
                            casketLogType: CasketInventoryLogType::Delivery,
                        );
                    }

                    $netReceivedTotal = $previouslyReceived + $received;
                    $isDelivered = $netReceivedTotal >= $ordered;

                    $purchaseItem->update([
                        'status' => $isDelivered
                            ? 'delivered'
                            : 'partially_delivered',
                        // A fully received line is settled as `complete`; the
                        // short case is set when the line is closed early.
                        'fulfillment_status' => $isDelivered ? 'complete' : $purchaseItem->fulfillment_status,
                    ]);
                }

                // The counter on each item was refreshed above, so completion is
                // judged on inbound receipts only.
                $allDelivered = $purchaseOrder->purchaseItems->every(function ($purchaseItem) {
                    return (float) $purchaseItem->number_of_deliveries >= (float) $purchaseItem->quantity;
                });

                if ($allDelivered) {
                    $purchaseOrder->update([
                        'status' => 'completed',
                        'completed_at' => $purchaseOrder->completed_at ?? now(),
                    ]);
                }

                return $delivery->load([
                    'deliveryItems.purchaseItem.itemDetail.item',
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

    public function createReturnDelivery(CreateReturnDeliveryRequest $request): JsonResponse
    {
        $data = $request->validated();

        $employee = Auth::user()?->employee;

        if (! $employee) {
            return $this->forbidden('No employee record is attached to your account.');
        }

        try {
            $delivery = DB::transaction(function () use ($data, $employee) {
                $returnSlip = ReturnSlip::with('delivery')->findOrFail($data['return_origin_id']);
                $purchaseOrderId = $returnSlip->delivery->purchase_order_id ?? null;
                if ($purchaseOrderId === null) {
                    throw new \Exception('Unable to determine purchase order for return delivery');
                }
                $delivery = Delivery::create([
                    'purchase_order_id' => $purchaseOrderId,
                    'return_origin_id' => $data['return_origin_id'],
                    'type' => 'return',
                    'delivery_source' => $data['delivery_source'],
                    'employee_id' => $data['employee_id'] ?? null,
                    'delivery_number' => $this->resolveDeliveryNumber(
                        $data['delivery_source'],
                        $data['delivery_number'] ?? null,
                        null,
                        $data['delivered_at'],
                    ),
                    'received_by' => $employee->id,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_person' => $data['delivery_person'] ?? null,
                ]);

                $this->recordReturnDeliveryLines($delivery, $data['delivery_items']);

                return $delivery->load([
                    'deliveryItems.purchaseItem.itemDetail.item',
                    'originReturnSlip',
                ]);
            });

            return $this->created('Replacement delivery created successfully.', $delivery);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create return delivery', [
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
                'payload' => $data,
            ]);

            return $this->internalServerError(
                'Something went wrong while creating the replacement delivery.'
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
            'rider',
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item',
            'purchaseOrder.purchaseItems.deliveryItems',
        ])->find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        if ($delivery->type === 'return' || $delivery->return_origin_id !== null) {
            return $this->badRequest('This is not a purchase order delivery.');
        }

        if ($locked = $this->deliveryEditBlocker($delivery)) {
            return $locked;
        }

        $delivery->purchaseOrder?->purchaseItems->each(function ($purchaseItem) use ($delivery) {
            // Net contributed by OTHER deliveries (this one will be fully reverted on update)
            $netOther = $purchaseItem->deliveryItems
                ->where('delivery_id', '!=', $delivery->id)
                ->sum(fn ($di) => (float) $di->quantity);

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

    public function updateReturnDeliveryIndex(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $delivery = Delivery::with([
            'deliveryItems.purchaseItem.itemDetail.item',
            'rider',
            'purchaseOrder.supplier',
            'originReturnSlip.preparedBy',
            'originReturnSlip.delivery.purchaseOrder.supplier',
            'originReturnSlip.returnItems.deliveryItem.purchaseItem.itemDetail.item',
            'originReturnSlip.returnItems.deliveryItems',
        ])->find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        if ($delivery->type !== 'return' && $delivery->return_origin_id === null) {
            return $this->badRequest('This is not a return slip delivery.');
        }

        return $this->ok('Data fetched successfully.', [
            'delivery' => $delivery,
            'return_slip' => $delivery->originReturnSlip,
            'purchase_order' => null,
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

        if ($delivery->type === 'return' || $delivery->return_origin_id !== null) {
            return $this->badRequest('Only purchase order deliveries can be updated.');
        }

        if ($locked = $this->deliveryEditBlocker($delivery)) {
            return $locked;
        }

        $data = $request->validated();

        $employee = Auth::user()?->employee;
        $updaterName = $employee
            ? trim($employee->f_name.' '.$employee->l_name)
            : 'Unknown user';

        try {
            $delivery = DB::transaction(function () use ($data, $delivery, $updaterName) {
                $delivery->update([
                    'delivery_source' => $data['delivery_source'],
                    'employee_id' => $data['employee_id'] ?? null,
                    'delivery_person' => $data['delivery_person'] ?? null,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_number' => $this->resolveDeliveryNumber(
                        $data['delivery_source'],
                        $data['delivery_number'] ?? null,
                        $delivery->delivery_number,
                        $data['delivered_at'],
                    ),
                ]);

                $purchaseOrder = PurchaseOrder::with([
                    'purchaseItems.itemDetail.item',
                ])->findOrFail($delivery->purchase_order_id);

                $existing = DeliveryItem::query()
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

                    if ((float) $line->quantity_returned > 0) {
                        $itemName = $purchaseOrder->purchaseItems
                            ->firstWhere('id', $piId)?->itemDetail?->item?->name ?? 'Item';

                        throw new CustomValidationException(
                            'delivery_items',
                            "{$itemName} cannot be removed because {$line->quantity_returned} unit(s) have already been returned."
                        );
                    }

                    $purchaseItem = $purchaseOrder->purchaseItems->firstWhere('id', $piId);

                    if ($purchaseItem?->itemDetail) {
                        if ((float) $line->quantity != 0.0) {
                            app(UpdateStock::class)->execute(
                                itemDetail: $purchaseItem->itemDetail,
                                stockChange: -(float) $line->quantity,
                                logType: ItemInventoryLogType::Delivery->value,
                                casketLogType: CasketInventoryLogType::Delivery,
                                delivery: $delivery,
                                note: "Removed line from {$delivery->delivery_number} by {$updaterName} (update)",
                            );
                        }

                    }

                    if ($purchaseItem) {
                        $purchaseItem->decrement('number_of_deliveries', (float) $line->quantity);
                    }

                    $affectedPurchaseItemIds[] = $piId;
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
                    $netOther = (float) DeliveryItem::query()
                        ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                        ->where('deliveries.purchase_order_id', $delivery->purchase_order_id)
                        ->where('deliveries.id', '!=', $delivery->id)
                        ->where('delivery_items.purchase_item_id', $purchaseItem->id)
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity), 0) as net')
                        ->value('net');

                    $ordered = (float) $purchaseItem->quantity;
                    $maxQty = max($ordered - $netOther, 0);

                    app(ValidateQuantity::class)->execute(
                        unit: $purchaseItem->itemDetail?->item?->unit,
                        quantity: $newQty,
                        field: "delivery_items.{$index}.quantity",
                    );

                    if ($newQty > $maxQty) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'The quantity must not exceed the remaining quantity '.$maxQty.'.'
                        );
                    }

                    $existingLine = $existing->get($purchaseItem->id);

                    if ($existingLine && $newQty < (float) $existingLine->quantity_returned) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'The quantity must not be less than the already returned quantity of '.$existingLine->quantity_returned.'.'
                        );
                    }

                    $oldQty = $existingLine ? (float) $existingLine->quantity : 0.0;
                    $qtyChanged = $oldQty !== $newQty;

                    if ($existingLine && ! $qtyChanged) {
                        continue;
                    }

                    // ── Update or create the delivery line ──
                    if ($existingLine) {
                        $existingLine->update([
                            'quantity' => $newQty,
                        ]);
                        $deliveryItem = $existingLine;
                    } else {
                        $deliveryItem = DeliveryItem::create([
                            'delivery_id' => $delivery->id,
                            'purchase_item_id' => $purchaseItem->id,
                            'quantity' => $newQty,
                            'quantity_returned' => 0,
                        ]);
                    }

                    // Apply only the delivered quantity delta to stock.
                    $deliveryDelta = $newQty - $oldQty;
                    if ($deliveryDelta != 0.0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $deliveryDelta,
                            logType: ItemInventoryLogType::Delivery->value,
                            casketLogType: CasketInventoryLogType::Delivery,
                            delivery: $delivery,
                            note: "Updated from delivery {$delivery->delivery_number} by {$updaterName}",
                        );
                    }

                    if ($deliveryDelta != 0.0) {
                        $purchaseItem->increment('number_of_deliveries', $deliveryDelta);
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
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity), 0) as net')
                        ->value('net');

                    $ordered = (float) $purchaseItem->quantity;

                    $status = 'pending';
                    if ($ordered > 0 && $netReceived >= $ordered) {
                        $status = 'delivered';
                    } elseif ($netReceived > 0) {
                        $status = 'partially_delivered';
                    }

                    $purchaseItem->update([
                        'status' => $status,
                        'fulfillment_status' => $status === 'delivered'
                            ? 'complete'
                            : $purchaseItem->fulfillment_status,
                    ]);
                }

                $allDelivered = $purchaseOrder->purchaseItems->every(function ($purchaseItem) use ($delivery) {
                    $netReceived = (float) DeliveryItem::query()
                        ->join('deliveries', 'deliveries.id', '=', 'delivery_items.delivery_id')
                        ->where('deliveries.purchase_order_id', $delivery->purchase_order_id)
                        ->where('delivery_items.purchase_item_id', $purchaseItem->id)
                        ->selectRaw('COALESCE(SUM(delivery_items.quantity), 0) as net')
                        ->value('net');

                    return $netReceived >= (float) $purchaseItem->quantity;
                });

                if ($allDelivered) {
                    $purchaseOrder->update([
                        'status' => 'completed',
                        'completed_at' => $purchaseOrder->completed_at ?? now(),
                    ]);
                } elseif ($purchaseOrder->status === 'completed') {
                    $purchaseOrder->update([
                        'status' => 'approved',
                        'completed_at' => null,
                    ]);
                }

                $purchaseOrder->load('purchaseItems.itemDetail');

                return $delivery->fresh([
                    'deliveryItems.purchaseItem.itemDetail.item',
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

    public function updateReturnDelivery(UpdateReturnDeliveryRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $delivery = Delivery::find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        if ($delivery->type !== 'return' && $delivery->return_origin_id === null) {
            return $this->badRequest('This is not a return slip delivery.');
        }

        $data = $request->validated();

        $employee = Auth::user()?->employee;
        $updaterName = $employee
            ? trim($employee->f_name.' '.$employee->l_name)
            : 'Unknown user';

        try {
            $updated = DB::transaction(function () use ($data, $delivery, $updaterName) {
                /** @var ReturnSlip $returnSlip */
                $returnSlip = ReturnSlip::with([
                    'returnItems.deliveryItem.purchaseItem.itemDetail.item',
                ])
                    ->lockForUpdate()
                    ->findOrFail($delivery->return_origin_id);

                $returnItems = $returnSlip->returnItems->keyBy('id');
                $lines = [];
                $claimed = [];

                foreach ($data['delivery_items'] as $index => $line) {
                    $returnItem = $this->guardReplacementItem(
                        $returnItems->get($line['return_item_id'] ?? ''),
                        "delivery_items.{$index}.return_item_id",
                    );

                    $quantity = (float) $line['quantity'];
                    $itemDetail = $returnItem->deliveryItem?->purchaseItem?->itemDetail;

                    $alreadyReplaced = $this->replacedQuantity($returnItem, $delivery->id)
                        + ($claimed[$returnItem->id] ?? 0.0);

                    $this->guardReturnQuantity(
                        $returnItem,
                        $itemDetail?->item?->unit,
                        $quantity,
                        $alreadyReplaced,
                        "delivery_items.{$index}.quantity",
                    );

                    $lines[] = [
                        'return_item' => $returnItem,
                        'purchase_item_id' => (int) $returnItem->deliveryItem->purchase_item_id,
                        'quantity' => $quantity,
                        'warranty' => $line['warranty'],
                        'warranty_unit' => $line['warranty_unit'],
                    ];

                    $claimed[$returnItem->id] = ($claimed[$returnItem->id] ?? 0.0) + $quantity;
                }

                $delivery->update([
                    'delivery_source' => $data['delivery_source'],
                    'employee_id' => $data['employee_id'] ?? null,
                    'delivery_person' => $data['delivery_person'] ?? null,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_number' => $this->resolveDeliveryNumber(
                        $data['delivery_source'],
                        $data['delivery_number'] ?? null,
                        $delivery->delivery_number,
                        $data['delivered_at'],
                    ),
                ]);

                $this->syncReturnDeliveryLines($delivery, $lines, $returnSlip, $updaterName);

                return $delivery->fresh([
                    'deliveryItems.purchaseItem.itemDetail.item',
                    'originReturnSlip',
                ]);
            });

            return $this->ok('Replacement delivery updated successfully.', $updated);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to update return delivery', [
                'message' => $throwable->getMessage(),
                'trace' => $throwable->getTraceAsString(),
                'payload' => $data,
            ]);

            return $this->internalServerError(
                'Something went wrong while updating the replacement delivery.'
            );
        }
    }

    /**
     * A delivery may only be edited while its order is still open. A net_15
     * delivery locks as soon as its invoice has been recorded (the invoice
     * would no longer match the delivered quantities), and a pay-on-purchase
     * delivery locks once its order has been completed.
     */
    private function deliveryEditBlocker(Delivery $delivery): ?JsonResponse
    {
        $purchaseOrder = $delivery->purchaseOrder
            ?? PurchaseOrder::find($delivery->purchase_order_id);

        if ($purchaseOrder === null) {
            return null;
        }

        if ($purchaseOrder->payment_terms === 'net_15' && $delivery->invoice()->exists()) {
            return $this->badRequest(
                'This delivery can no longer be edited because an invoice has already been recorded for it.'
            );
        }

        if ($purchaseOrder->payment_terms === 'on_purchase' && $purchaseOrder->status === 'completed') {
            return $this->badRequest(
                'This delivery can no longer be edited because its pay-on-purchase order is already completed.'
            );
        }

        return null;
    }

    /**
     * In-house deliveries get an auto-generated DEL number while supplier
     * deliveries keep the number provided by the user.
     */
    private function resolveDeliveryNumber(
        string $source,
        ?string $requested,
        ?string $existing = null,
        ?string $deliveredAt = null
    ): ?string {
        if ($source !== 'in_house') {
            return $requested ?? null;
        }

        if (! empty($requested)) {
            return $requested;
        }

        if (! empty($existing)) {
            return $existing;
        }

        return $this->generateDeliveryNumber($deliveredAt);
    }

    /**
     * Build a unique delivery number like DEL-2026-KDLSKF.
     */
    private function generateDeliveryNumber(?string $deliveredAt = null): string
    {
        $year = $deliveredAt ? Carbon::parse($deliveredAt)->format('Y') : now()->format('Y');

        do {
            $number = 'DEL-'.$year.'-'.Str::upper(Str::random(6));
        } while (Delivery::where('delivery_number', $number)->exists());

        return $number;
    }

    /**
     * Create the delivery lines for a replacement delivery, restock the
     * returned items and flag them as `replaced`.
     *
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws CustomValidationException
     */
    private function recordReturnDeliveryLines(Delivery $delivery, array $lines): void
    {
        /** @var ReturnSlip $returnSlip */
        $returnSlip = ReturnSlip::with([
            'returnItems.deliveryItem.purchaseItem.itemDetail.item',
            'returnItems.deliveryItems',
        ])
            ->lockForUpdate()
            ->findOrFail($delivery->return_origin_id);

        $returnItems = $returnSlip->returnItems->keyBy('id');
        $claimed = [];

        foreach ($lines as $index => $line) {
            $returnItem = $this->guardReplacementItem(
                $returnItems->get($line['return_item_id'] ?? ''),
                "delivery_items.{$index}.return_item_id",
            );

            $quantity = (float) $line['quantity'];
            $itemDetail = $returnItem->deliveryItem?->purchaseItem?->itemDetail;

            $alreadyReplaced = $this->replacedQuantity($returnItem)
                + ($claimed[$returnItem->id] ?? 0.0);

            $this->guardReturnQuantity(
                $returnItem,
                $itemDetail?->item?->unit,
                $quantity,
                $alreadyReplaced,
                "delivery_items.{$index}.quantity",
            );

            $deliveryItem = DeliveryItem::create([
                'delivery_id' => $delivery->id,
                'purchase_item_id' => (int) $returnItem->deliveryItem->purchase_item_id,
                'quantity' => $quantity,
                'quantity_returned' => 0,
                'warranty' => $line['warranty'],
                'warranty_unit' => $line['warranty_unit'],
            ]);

            $deliveryItem->replacementReturns()->attach($returnItem->id);
            $claimed[$returnItem->id] = ($claimed[$returnItem->id] ?? 0.0) + $quantity;

            if ($itemDetail) {
                app(UpdateStock::class)->execute(
                    itemDetail: $itemDetail,
                    stockChange: $quantity,
                    logType: ItemInventoryLogType::Delivery->value,
                    casketLogType: CasketInventoryLogType::Delivery,
                    delivery: $delivery,
                    returnSlip: $returnSlip,
                    note: "Replacement received via return slip {$returnSlip->return_number}",
                );
            }
        }

        foreach (array_keys($claimed) as $returnItemId) {
            $this->refreshReturnItemStatus($returnItems->get($returnItemId));
        }
    }

    /**
     * Sum the quantities of every replacement delivery line already linked to
     * the return item, optionally ignoring the delivery currently being edited.
     */
    private function replacedQuantity(ReturnItem $returnItem, ?string $excludeDeliveryId = null): float
    {
        return (float) $returnItem->deliveryItems()
            ->when(
                $excludeDeliveryId !== null,
                fn ($query) => $query->where('delivery_items.delivery_id', '!=', $excludeDeliveryId),
            )
            ->sum('delivery_items.quantity');
    }

    /**
     * A return item is only resolved once the replacement deliveries cover the
     * full returned quantity; otherwise it stays open for further deliveries.
     */
    private function refreshReturnItemStatus(ReturnItem $returnItem): void
    {
        $resolved = $this->replacedQuantity($returnItem) >= (float) $returnItem->quantity;

        $returnItem->update([
            'resolution_status' => $resolved ? 'resolved' : 'processing',
        ]);
    }

    /**
     * Reconcile the delivery lines with the submitted replacement items:
     * quantities are diffed against what is already stored so stock only
     * moves by the delta, and the return items stay linked to the delivery.
     *
     * @param  array<int, array{return_item: ReturnItem, purchase_item_id: int, quantity: float, warranty: mixed, warranty_unit: mixed}>  $lines
     */
    private function syncReturnDeliveryLines(
        Delivery $delivery,
        array $lines,
        ReturnSlip $returnSlip,
        string $updaterName
    ): void {
        $existing = DeliveryItem::query()
            ->where('delivery_id', $delivery->id)
            ->with('replacementReturns')
            ->get();

        $oldQuantities = $existing
            ->groupBy(fn (DeliveryItem $line) => (int) $line->purchase_item_id)
            ->map(fn ($group) => (float) $group->sum(fn (DeliveryItem $line) => (float) $line->quantity));

        $newQuantities = collect($lines)
            ->groupBy('purchase_item_id')
            ->map(fn ($group) => (float) $group->sum(fn (array $line) => $line['quantity']));

        $previouslyLinked = $existing
            ->flatMap(fn (DeliveryItem $line) => $line->replacementReturns->pluck('id'))
            ->unique();

        // Rebuild this delivery's lines so each one links to the return item(s)
        // it now fulfills.
        foreach ($existing as $line) {
            $line->replacementReturns()->detach();
            $line->delete();
        }

        foreach ($lines as $line) {
            /** @var ReturnItem $returnItem */
            $returnItem = $line['return_item'];

            $deliveryItem = DeliveryItem::create([
                'delivery_id' => $delivery->id,
                'purchase_item_id' => $line['purchase_item_id'],
                'quantity' => $line['quantity'],
                'quantity_returned' => 0,
                'warranty' => $line['warranty'],
                'warranty_unit' => $line['warranty_unit'],
            ]);

            $deliveryItem->replacementReturns()->attach($returnItem->id);
        }

        // Item details are resolved from the slip so lines that were removed
        // from the payload can still be restocked backwards.
        $itemDetails = $returnSlip->returnItems->keyBy(
            fn (ReturnItem $returnItem) => (int) $returnItem->deliveryItem?->purchase_item_id
        )->map(fn (ReturnItem $returnItem) => $returnItem->deliveryItem?->purchaseItem?->itemDetail);

        foreach ($oldQuantities->keys()->merge($newQuantities->keys())->unique() as $purchaseItemId) {
            $oldQuantity = $oldQuantities->get($purchaseItemId, 0.0);
            $newQuantity = $newQuantities->get($purchaseItemId, 0.0);
            $delta = $newQuantity - $oldQuantity;

            $itemDetail = $itemDetails->get($purchaseItemId);

            if ($delta != 0.0 && $itemDetail) {
                app(UpdateStock::class)->execute(
                    itemDetail: $itemDetail,
                    stockChange: $delta,
                    logType: ItemInventoryLogType::Delivery->value,
                    casketLogType: CasketInventoryLogType::Delivery,
                    delivery: $delivery,
                    returnSlip: $returnSlip,
                    note: "Updated return delivery {$delivery->delivery_number} by {$updaterName}",
                );
            }
        }

        $affectedIds = $previouslyLinked
            ->merge(collect($lines)->pluck('return_item.id'))
            ->unique();

        foreach ($affectedIds as $returnItemId) {
            $returnItem = ReturnItem::find($returnItemId);

            if ($returnItem) {
                $this->refreshReturnItemStatus($returnItem);
            }
        }
    }

    private function guardReplacementItem(?ReturnItem $returnItem, string $field): ReturnItem
    {
        if (! $returnItem) {
            throw new CustomValidationException(
                $field,
                'The selected item does not belong to this return slip.'
            );
        }

        if (strtolower((string) $returnItem->resolution) !== ReturnResolution::Replace->value) {
            throw new CustomValidationException(
                $field,
                'Only items resolved for a replacement can be delivered.'
            );
        }

        return $returnItem;
    }

    /**
     * @throws CustomValidationException
     */
    private function guardReturnQuantity(
        ReturnItem $returnItem,
        ?string $unit,
        float $quantity,
        float $alreadyReplaced,
        string $field
    ): void {
        app(ValidateQuantity::class)->execute(
            unit: $unit,
            quantity: $quantity,
            field: $field,
        );

        $remaining = (float) $returnItem->quantity - $alreadyReplaced;

        if ($quantity > $remaining) {
            throw new CustomValidationException(
                $field,
                'The quantity must not exceed the remaining returned quantity '.max($remaining, 0).'.'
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
        $deliveriesCount = Delivery::whereHas('deliveryItems.returnItems', function ($query) {
            $query->where('resolution_status', 'processing');
        })->count();

        return $this->ok('Deliveries with pending return item fetched successfully', $deliveriesCount);
    }
}
