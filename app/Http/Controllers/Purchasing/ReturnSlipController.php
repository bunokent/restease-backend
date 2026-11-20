<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Actions\ValidateQuantity;
use App\Enums\CasketInventoryLogType;
use App\Enums\ItemInventoryLogType;
use App\Enums\ReturnResolution;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Concerns\FiltersByYearMonth;
use App\Http\Requests\Purchasing\CreateRefundRequest;
use App\Http\Requests\Purchasing\CreateReturnSlipRequest;
use App\Http\Requests\Purchasing\UpdateRefundRequest;
use App\Http\Requests\Purchasing\UpdateReturnSlipRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\ReturnItem;
use App\Models\ReturnSlip;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ReturnSlipController extends ApiController
{
    use FiltersByYearMonth;

    public function index(Request $request): JsonResponse
    {
        $search = trim((string) $request->query('search', ''));
        $query = ReturnSlip::with([
            'delivery.purchaseOrder.supplier',
            'returnItems.deliveryItems.delivery',
        ]);

        if ($search !== '') {
            $query->where('return_number', 'like', $search.'%');
        }

        $this->applyYearMonthFilter($query, $request, 'returned_at');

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
            'returnItems.deliveryItems.delivery',
            'preparedBy',
        ])->find($id);

        return $slip
            ? $this->ok('Return slip fetched successfully.', $slip)
            : $this->notFound('Return slip not found.');
    }

    public function downloadPdf(string $id)
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid return slip id');
        }

        $returnSlip = ReturnSlip::with([
            'delivery.purchaseOrder.supplier',
            'returnItems.deliveryItem.purchaseItem.itemDetail.item',
            'preparedBy',
        ])->find($id);

        if (! $returnSlip) {
            return $this->notFound('Return slip not found.');
        }

        $pdf = Pdf::loadView('pdfs.return-slip', [
            'returnSlip' => $returnSlip,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$returnSlip->return_number}.pdf");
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

                // Let each line compute its warranty expiry without lazy-loading.
                $delivery->deliveryItems->each(
                    fn (DeliveryItem $item) => $item->setRelation('delivery', $delivery)
                );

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

                    if (! $deliveryItem->isUnderWarranty()) {
                        throw new CustomValidationException(
                            "return_items.{$index}.delivery_item_id",
                            'The warranty on this item has expired and it can no longer be returned.'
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
                        'resolution_status' => 'processing',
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

                    if ((float) $item['quantity'] < $currentQuantity) {
                        throw new CustomValidationException(
                            "return_items.{$index}.quantity",
                            'The returned quantity must not be less than the already recorded quantity of '.$currentQuantity.'.'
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
                            'resolution_status' => 'processing',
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

    public function createRefund(CreateRefundRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        $slip = ReturnSlip::with('returnItems')->find($id);

        if (! $slip) {
            return $this->notFound('Return slip not found.');
        }

        $receipt = $this->storeReceipt($request);

        try {
            $refunded = DB::transaction(function () use ($data, $slip, $receipt) {
                return $this->applyRefund($slip, $data, isUpdate: false, receipt: $receipt);
            });

            return $this->ok('Refund recorded successfully.', $refunded);
        } catch (CustomValidationException $exception) {
            $this->deleteReceipt($receipt);

            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $e) {
            $this->deleteReceipt($receipt);
            report($e);

            return $this->internalServerError('Failed to record refund.');
        }
    }

    public function updateRefund(UpdateRefundRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();
        $slip = ReturnSlip::with('returnItems')->find($id);

        if (! $slip) {
            return $this->notFound('Return slip not found.');
        }

        $receipt = $this->storeReceipt($request);

        try {
            $refunded = DB::transaction(function () use ($data, $slip, $receipt) {
                return $this->applyRefund($slip, $data, isUpdate: true, receipt: $receipt);
            });

            return $this->ok('Refund updated successfully.', $refunded);
        } catch (CustomValidationException $exception) {
            $this->deleteReceipt($receipt);

            return $this->unprocessableEntity([
                'errors' => [
                    $exception->getField() => [$exception->getErrorMessage()],
                ],
            ]);
        } catch (Throwable $e) {
            $this->deleteReceipt($receipt);
            report($e);

            return $this->internalServerError('Failed to update refund.');
        }
    }

    /**
     * Number of return slips that still have items awaiting resolution.
     */
    public function processingCount(): JsonResponse
    {
        $count = ReturnSlip::whereHas(
            'returnItems',
            fn ($query) => $query->where('resolution_status', 'processing')
        )->count();

        return $this->ok('Processing return count fetched successfully.', $count);
    }

    /**
     * Validate and persist the refunded items. When creating, each item must
     * still be pending a refund; when updating, each item must already have
     * been refunded.
     *
     * @param  array{receipt_number: string, refund_items: array<int, array{return_item_id: string, refunded_amount: float|null}>}  $data
     * @param  array{path: string, url: string, name: string}|null  $receipt
     *
     * @throws CustomValidationException
     */
    private function applyRefund(
        ReturnSlip $slip,
        array $data,
        bool $isUpdate,
        ?array $receipt = null
    ): ReturnSlip {
        $ids = collect($data['refund_items'])->pluck('return_item_id');

        $items = $slip->returnItems()
            ->whereIn('id', $ids)
            ->get()
            ->keyBy('id');

        if ($items->count() !== $ids->unique()->count()) {
            throw new CustomValidationException(
                'refund_items',
                'One or more selected items do not belong to this return slip.'
            );
        }

        foreach ($data['refund_items'] as $item) {
            /** @var ReturnItem $returnItem */
            $returnItem = $items->get($item['return_item_id']);

            if (strtolower((string) $returnItem->resolution) !== ReturnResolution::Refund->value) {
                throw new CustomValidationException(
                    'refund_items',
                    'Only items resolved for a refund can be refunded.'
                );
            }

            $isRefunded = $returnItem->refunded_at !== null
                || strtolower((string) $returnItem->resolution_status) === 'resolved';

            if (! $isUpdate && $isRefunded) {
                throw new CustomValidationException(
                    'refund_items',
                    'One or more selected items are already refunded.'
                );
            }

            if ($isUpdate && ! $isRefunded) {
                throw new CustomValidationException(
                    'refund_items',
                    'One or more selected items have not been refunded yet.'
                );
            }

            $returnItem->update([
                'refunded_amount' => $item['refunded_amount'],
                'receipt_number' => $data['receipt_number'],
                'receipt_file' => $receipt['path'] ?? $returnItem->receipt_file,
                'receipt_url' => $receipt['url'] ?? $returnItem->receipt_url,
                'receipt_file_name' => $receipt['name'] ?? $returnItem->receipt_file_name,
                // The chosen refund date (if any) is stored on `refunded_at`; it
                // otherwise stays the existing value on edit or defaults to now.
                'refunded_at' => $data['refunded_at']
                    ?? ($isUpdate ? $returnItem->refunded_at : now()),
                'resolution_status' => 'resolved',
            ]);
        }

        return $slip->fresh([
            'delivery.purchaseOrder.supplier',
            'returnItems.deliveryItem.purchaseItem.itemDetail.item',
            'returnItems.deliveryItems.delivery',
            'preparedBy',
        ]);
    }

    /**
     * Store the uploaded refund receipt, if any.
     *
     * @return array{path: string, url: string, name: string}|null
     */
    private function storeReceipt(Request $request): ?array
    {
        if (! $request->hasFile('receipt_file')) {
            return null;
        }

        $file = $request->file('receipt_file');
        $path = $file->store('refund_receipts', 'public');

        return [
            'path' => $path,
            'url' => Storage::disk('public')->url($path),
            'name' => $file->getClientOriginalName(),
        ];
    }

    /**
     * @param  array{path: string, url: string, name: string}|null  $receipt
     */
    private function deleteReceipt(?array $receipt): void
    {
        if ($receipt && ! empty($receipt['path'])) {
            Storage::disk('public')->delete($receipt['path']);
        }
    }

    public function createIndex(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'delivery_id' => ['nullable', 'uuid', 'exists:deliveries,id'],
            'delivery_number' => ['nullable', 'string', 'required_without:delivery_id'],
        ]);

        $delivery = Delivery::with([
            'purchaseOrder.supplier',
            'originReturnSlip.delivery.purchaseOrder.supplier',
            'originReturnSlip.delivery.originReturnSlip.delivery.purchaseOrder.supplier',
            'deliveryItems.purchaseItem.itemDetail.item',
        ])
            ->when(
                ! empty($validated['delivery_id']),
                fn ($query) => $query->whereKey($validated['delivery_id']),
                fn ($query) => $query->where('delivery_number', $validated['delivery_number'] ?? null),
            )
            ->first();

        if (! $delivery) {
            return $this->notFound('Delivery not found.');
        }

        // Let each line compute its warranty expiry without lazy-loading.
        $delivery->deliveryItems->each(
            fn (DeliveryItem $item) => $item->setRelation('delivery', $delivery)
        );

        // Drop anything that's already been fully returned.
        // `quantity_returned` is a real column, so the frontend can compute
        // the remaining quantity itself — no attribute stamping needed.
        // Items whose warranty has already expired can no longer be returned,
        // so they are hidden from the create form as well.
        $delivery->setRelation(
            'deliveryItems',
            $delivery->deliveryItems
                ->filter(fn (DeliveryItem $item) => (float) $item->quantity - (float) $item->quantity_returned > 0
                    && $item->isUnderWarranty()
                )
                ->values()
                ->each(function (DeliveryItem $item) {
                    // Expose the computed expiry so the form can show it.
                    $item->setAttribute('warranty_expires_at', $item->warrantyExpiresAt());
                })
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
            'delivery.originReturnSlip.delivery.purchaseOrder.supplier',
            'delivery.originReturnSlip.delivery.originReturnSlip.delivery.purchaseOrder.supplier',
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
                casketLogType: CasketInventoryLogType::Return,
                returnSlip: $returnItem->returnSlip,
                note: $note,
            );
        }
    }
}
