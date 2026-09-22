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

        $deliveries = $query->paginate(8);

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
            'deliveryItems.returnItem',
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item'])->find($id);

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

                // Load the PO once, with all deliveries + their items, so we can
                // compute net received per purchase item without extra queries.
                $purchaseOrder = PurchaseOrder::with([
                    'deliveries.deliveryItems',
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

                    $received = (float) $item['quantity'];

                    // ── Net received so far: sum (quantity - quantity_returned) ──
                    // across every delivery item on this PO for this purchase item.
                    $previouslyReceived = (float) $purchaseOrder->deliveries
                        ->flatMap->deliveryItems
                        ->where('purchase_item_id', $purchaseItem->id)
                        ->sum(fn ($di) => (float) $di->quantity - (float) $di->quantity_returned);

                    $ordered = (float) $purchaseItem->quantity;
                    $remaining = max($ordered - $previouslyReceived, 0);
                    $newReceivedTotal = $previouslyReceived + $received;

                    if ($received > $remaining) {
                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            'Your delivery must not exceed the remaining quantity '.$remaining.'.'
                        );
                    }

                    DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => $item['quantity'],
                        'quantity_returned' => 0,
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

                    // ── Status reflects NET RECEIVED ──
                    $purchaseItem->update([
                        'status' => $newReceivedTotal >= $ordered
                            ? 'delivered'
                            : 'partially_delivered',
                    ]);
                }

                return $delivery->load('deliveryItems');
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
            'purchaseOrder.supplier',
            'purchaseOrder.purchaseItems.itemDetail.item',
            'purchaseOrder.purchaseItems.deliveryItems',
        ])->find($id);

        if ($delivery === null) {
            return $this->notFound('Delivery not found');
        }

        $delivery->purchaseOrder->purchaseItems->each(function ($purchaseItem) use ($delivery) {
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
                // Update delivery metadata
                $delivery->update([
                    'delivery_person' => $data['delivery_person'],
                    'delivered_at' => $data['delivered_at'],
                    'delivery_number' => $data['delivery_number'],
                ]);

                $purchaseOrder = PurchaseOrder::with([
                    'purchaseItems.itemDetail.item',
                ])->findOrFail($delivery->purchase_order_id);

                // ── Phase 1: revert stock for EVERY existing line ──
                // Uses (quantity - quantity_returned) so a line that was
                // partially returned gets fully unwound before we re-apply.
                $existing = DeliveryItem::where('delivery_id', $delivery->id)->get();

                foreach ($existing as $line) {
                    $purchaseItem = $purchaseOrder->purchaseItems
                        ->firstWhere('id', $line->purchase_item_id);

                    if (! $purchaseItem?->itemDetail) {
                        continue;
                    }

                    $revert = (float) $line->quantity - (float) $line->quantity_returned;

                    if ($revert != 0.0) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: -$revert,
                            logType: ItemInventoryLogType::Delivery->value,
                            delivery: $delivery,
                            note: "Reverted previous entry from {$delivery->delivery_number} (update)",
                        );
                    }
                }

                // ── Phase 2: wipe old lines (return_items cascade via FK) ──
                DeliveryItem::where('delivery_id', $delivery->id)->delete();

                // ── Phase 3: insert new lines + apply stock ──
                $affectedPurchaseItemIds = [];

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

                    // Net received from every OTHER delivery (ours was just reverted).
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

                    DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => $newQty,
                        'quantity_returned' => 0,
                    ]);

                    if ($newQty > 0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $newQty,
                            logType: ItemInventoryLogType::Purchase->value,
                            delivery: $delivery,
                            note: "Updated via {$delivery->delivery_number}",
                        );
                    }
                }

                // ── Phase 4: recompute PO item statuses ──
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

                return $delivery->fresh([
                    'deliveryItems.purchaseItem.itemDetail.item',
                    'purchaseOrder',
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
}
