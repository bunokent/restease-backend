<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\ItemInventoryLogType;
use App\Enums\ReturnResolution;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateReturnSlipRequest;
use App\Http\Requests\Purchasing\UpdateReturnSlipRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\ReturnItem;
use App\Models\ReturnSlip;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ReturnSlipController extends ApiController
{
    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $query = ReturnSlip::with(['delivery.purchaseOrder.supplier', 'returnItems']);

        if ($search !== '') {
            $query->where('return_number', 'like', $search.'%');
        }

        $slips = $query->latest('returned_at')->paginate(8);
        $start = now()->startOfMonth();

        return $this->ok('Return slips fetched successfully.', [
            ...$slips->toArray(),
            'stats' => [
                'total' => ReturnSlip::count(),
                'this_month' => ReturnSlip::where('returned_at', '>=', $start)->count(),
                'total_refunded_items' => ReturnItem::where('resolution', ReturnResolution::Refund->value)->sum('quantity'),
                'total_replaced_items' => ReturnItem::where('resolution', ReturnResolution::Replace->value)->sum('quantity'),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $slip = ReturnSlip::with([
            'delivery.purchaseOrder.supplier',
            'delivery.deliveryItems.purchaseItem.itemDetail.item',
            'returnItems.deliveryItem.purchaseItem.itemDetail.item',
            'returnItems.replacementDelivery',
            'preparedBy',
        ])->find($id);

        return $slip
            ? $this->ok('Return slip fetched successfully.', $slip)
            : $this->notFound('Return slip not found.');
    }

    public function create(CreateReturnSlipRequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $slip = DB::transaction(function () use ($data) {
                /** @var Delivery $delivery */
                $delivery = Delivery::with('deliveryItems.purchaseItem.itemDetail.item')
                    ->lockForUpdate()
                    ->findOrFail($data['delivery_id']);

                // ── Validate against the materialized quantity_returned ──
                foreach ($data['return_items'] as $index => $item) {
                    $deliveryItem = $delivery->deliveryItems
                        ->firstWhere('id', $item['delivery_item_id']);

                    if (! $deliveryItem) {
                        throw new CustomValidationException(
                            "return_items.{$index}.delivery_item_id",
                            'The item does not belong to this delivery.'
                        );
                    }

                    $remaining = (float) $deliveryItem->quantity
                        - (float) $deliveryItem->quantity_returned;

                    app(ValidateQuantity::class)->execute(
                        unit: $deliveryItem->purchaseItem?->itemDetail?->item?->unit,
                        quantity: (float) $item['quantity'],
                        field: "return_items.{$index}.quantity",
                    );

                    if ((float) $item['quantity'] > $remaining) {
                        throw new CustomValidationException(
                            "return_items.{$index}.quantity",
                            'The return quantity exceeds the remaining delivered quantity.'
                        );
                    }
                }

                $slip = ReturnSlip::create([
                    'delivery_id' => $delivery->id,
                    'prepared_by_id' => Auth::user()->employee->id,
                    'return_number' => $this->nextReturnNumber(),
                    'note' => $data['note'] ?? null,
                    'returned_at' => $data['returned_at'],
                ]);

                foreach ($data['return_items'] as $item) {
                    $returnItem = $slip->returnItems()->create([
                        'delivery_item_id' => $item['delivery_item_id'],
                        'quantity' => $item['quantity'],
                        'reason' => $item['reason'],
                        'resolution' => $item['resolution'],
                        'resolution_status' => $item['resolution'],
                    ]);

                    $returnItem->setRelation('returnSlip', $slip);

                    // Keep the materialized counter in lock-step.
                    $delivery->deliveryItems
                        ->firstWhere('id', $item['delivery_item_id'])
                        ?->increment('quantity_returned', (float) $item['quantity']);

                    $this->applyReturnStock($returnItem, -((float) $item['quantity']));
                }

                return $slip->load([
                    'delivery.purchaseOrder.supplier',
                    'returnItems.deliveryItem.purchaseItem.itemDetail.item',
                ]);
            });

            return $this->created('Return slip created successfully.', $slip);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return $this->internalServerError('Failed to create return slip.');
        }
    }

    public function update(UpdateReturnSlipRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        $slip = ReturnSlip::with('returnItems')->find($id);

        if (! $slip) {
            return $this->notFound('Return slip not found.');
        }

        try {
            $slip = DB::transaction(function () use ($data, $slip) {
                /** @var Delivery $delivery */
                $delivery = Delivery::with('deliveryItems.purchaseItem.itemDetail.item')
                    ->lockForUpdate()
                    ->findOrFail($slip->delivery_id);

                $old = $slip->returnItems->keyBy('delivery_item_id');
                $incoming = collect($data['return_items'])->keyBy('delivery_item_id');

                foreach ($data['return_items'] as $index => $item) {
                    $deliveryItem = $delivery->deliveryItems
                        ->firstWhere('id', $item['delivery_item_id']);

                    if (! $deliveryItem) {
                        throw new CustomValidationException(
                            "return_items.{$index}.delivery_item_id",
                            'The item does not belong to this return delivery.'
                        );
                    }

                    $currentQuantity = (float) ($old->get($item['delivery_item_id'])?->quantity ?? 0);
                    $otherReturned = (float) $deliveryItem->quantity_returned - $currentQuantity;
                    $remaining = (float) $deliveryItem->quantity - $otherReturned;

                    app(ValidateQuantity::class)->execute(
                        unit: $deliveryItem->purchaseItem?->itemDetail?->item?->unit,
                        quantity: (float) $item['quantity'],
                        field: "return_items.{$index}.quantity",
                    );

                    if ((float) $item['quantity'] > $remaining) {
                        throw new CustomValidationException(
                            "return_items.{$index}.quantity",
                            'The return quantity exceeds the remaining delivered quantity.'
                        );
                    }
                }

                // ── Delete lines that were removed from the payload ──
                foreach ($old as $deliveryItemId => $oldItem) {
                    if (! $incoming->has($deliveryItemId)) {
                        $oldItem->setRelation('returnSlip', $slip);

                        $this->applyReturnStock(
                            $oldItem,
                            (float) $oldItem->quantity,
                            isUpdate: true
                        );

                        $delivery->deliveryItems
                            ->firstWhere('id', $deliveryItemId)
                            ?->decrement('quantity_returned', (float) $oldItem->quantity);

                        $oldItem->delete();
                    }
                }

                // ── Update existing lines / create new ones ──
                foreach ($data['return_items'] as $item) {
                    $existing = $old->get($item['delivery_item_id']);
                    $oldQuantity = (float) ($existing?->quantity ?? 0);
                    $delta = (float) $item['quantity'] - $oldQuantity;

                    $deliveryItem = $delivery->deliveryItems
                        ->firstWhere('id', $item['delivery_item_id']);

                    if ($existing) {
                        $existing->update([
                            'quantity' => $item['quantity'],
                            'reason' => $item['reason'],
                            'resolution' => $item['resolution'],
                            'resolution_status' => $item['resolution'],
                        ]);

                        $existing->setRelation('returnSlip', $slip);

                        if ($delta != 0.0) {
                            $deliveryItem?->increment('quantity_returned', $delta);

                            $this->applyReturnStock(
                                $existing,
                                -$delta,
                                isUpdate: true
                            );
                        }
                    } else {
                        $created = $slip->returnItems()->create([
                            'delivery_item_id' => $item['delivery_item_id'],
                            'quantity' => $item['quantity'],
                            'reason' => $item['reason'],
                            'resolution' => $item['resolution'],
                            'resolution_status' => $item['resolution'],
                        ]);

                        $created->setRelation('returnSlip', $slip);

                        $deliveryItem?->increment(
                            'quantity_returned',
                            (float) $item['quantity']
                        );

                        $this->applyReturnStock(
                            $created,
                            -((float) $item['quantity']),
                            isUpdate: true
                        );
                    }
                }

                $slip->update([
                    'note' => $data['note'] ?? null,
                    'returned_at' => $data['returned_at'],
                ]);

                return $slip->fresh([
                    'delivery.purchaseOrder.supplier',
                    'returnItems.deliveryItem.purchaseItem.itemDetail.item',
                ]);
            });

            return $this->ok('Return slip updated successfully.', $slip);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $e) {
            report($e);

            return $this->internalServerError('Failed to update return slip.');
        }
    }

    public function createIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'delivery_number' => ['required', 'string'],
        ]);

        $delivery = Delivery::with([
            'purchaseOrder.supplier',
            'deliveryItems.purchaseItem.itemDetail.item',
        ])->where('delivery_number', $validated['delivery_number'])->first();

        if (! $delivery) {
            return $this->notFound('Delivery not found.');
        }

        // Drop anything that's already been fully returned.
        // `quantity_returned` is a real column, so the frontend can compute
        // the remaining quantity itself — no attribute stamping needed.
        $delivery->setRelation(
            'deliveryItems',
            $delivery->deliveryItems
                ->filter(fn (DeliveryItem $item) => (float) $item->quantity - (float) $item->quantity_returned > 0
                )
                ->values()
        );

        return $this->ok('Return slip create data fetched successfully.', $delivery);
    }

    public function updateIndex(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid return slip id');
        }

        $slip = ReturnSlip::with([
            'delivery.purchaseOrder.supplier',
            'returnItems.deliveryItem.purchaseItem.itemDetail.item',
        ])->find($id);

        if (! $slip) {
            return $this->notFound('Return slip not found.');
        }

        return $this->ok('Return slip update data fetched successfully.', $slip);
    }

    private function nextReturnNumber(): string
    {
        do {
            $number = 'RN-'.now()->year.'-'.Str::upper(Str::random(8));
        } while (ReturnSlip::where('return_number', $number)->exists());

        return $number;
    }

    /**
     * @throws Throwable
     */
    private function applyReturnStock(
        ReturnItem $returnItem,
        float $change,
        bool $isUpdate = false
    ): void {
        $returnItem->loadMissing('deliveryItem.purchaseItem.itemDetail');

        if (! $returnItem->relationLoaded('returnSlip')) {
            $returnItem->loadMissing('returnSlip');
        }

        $itemDetail = $returnItem->deliveryItem?->purchaseItem?->itemDetail;

        if ($itemDetail) {
            $returnNumber = $returnItem->returnSlip?->return_number;

            $note = $isUpdate
                ? "Updated from return slip {$returnNumber}"
                : "Return slip {$returnNumber}";

            app(UpdateStock::class)->execute(
                itemDetail: $itemDetail,
                stockChange: $change,
                logType: ItemInventoryLogType::Return->value,
                returnSlip: $returnItem->returnSlip,
                note: $note,
            );
        }
    }
}
