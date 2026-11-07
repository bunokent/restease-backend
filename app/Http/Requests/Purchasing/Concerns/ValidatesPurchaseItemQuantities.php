<?php

namespace App\Http\Requests\Purchasing\Concerns;

use App\Actions\ValidateQuantity;
use App\Exceptions\CustomValidationException;
use App\Models\ItemDetail;
use Illuminate\Support\Collection;

trait ValidatesPurchaseItemQuantities
{
    /**
     * Nested variant: purchase items live under
     * `purchase_orders.*.purchase_items.*` (the create / bulk / convert flows).
     */
    protected function validatePurchaseItemQuantities($validator): void
    {
        $purchaseOrders = (array) $this->input('purchase_orders', []);

        $detailIds = collect($purchaseOrders)
            ->filter(fn ($po) => is_array($po))
            ->flatMap(fn ($po) => collect($po['purchase_items'] ?? [])->pluck('item_detail_id'))
            ->filter()
            ->unique()
            ->values();

        if ($detailIds->isEmpty()) {
            return;
        }

        $units = $this->purchaseItemUnits($detailIds);
        $validateQuantity = app(ValidateQuantity::class);

        foreach ($purchaseOrders as $poIndex => $po) {
            if (! is_array($po)) {
                continue;
            }

            foreach ($po['purchase_items'] ?? [] as $itemIndex => $item) {
                if (! is_array($item)) {
                    continue;
                }

                $this->assertQuantity(
                    $validator,
                    $validateQuantity,
                    $units,
                    $item,
                    "purchase_orders.$poIndex.purchase_items.$itemIndex.quantity"
                );
            }
        }
    }

    /**
     * Flat variant: purchase items live under `purchase_items.*` (the admin
     * review update).
     */
    protected function validateFlatPurchaseItemQuantities($validator, string $key = 'purchase_items'): void
    {
        $items = (array) $this->input($key, []);

        $detailIds = collect($items)
            ->filter(fn ($item) => is_array($item))
            ->pluck('item_detail_id')
            ->filter()
            ->unique()
            ->values();

        if ($detailIds->isEmpty()) {
            return;
        }

        $units = $this->purchaseItemUnits($detailIds);
        $validateQuantity = app(ValidateQuantity::class);

        foreach ($items as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $this->assertQuantity(
                $validator,
                $validateQuantity,
                $units,
                $item,
                "$key.$index.quantity"
            );
        }
    }

    /**
     * Resolve `item_detail_id => unit` for the given details.
     *
     * @param  Collection<int, mixed>  $detailIds
     */
    private function purchaseItemUnits(Collection $detailIds): Collection
    {
        return ItemDetail::with('item')
            ->whereIn('id', $detailIds)
            ->get()
            ->mapWithKeys(fn (ItemDetail $detail) => [$detail->id => $detail->item?->unit]);
    }

    /**
     * Reuse the shared {@see ValidateQuantity} action so a fractional quantity
     * (say 1.5 pieces) is rejected with the unit's message.
     */
    private function assertQuantity(
        $validator,
        ValidateQuantity $validateQuantity,
        Collection $units,
        array $item,
        string $field
    ): void {
        // A rejected line is not ordered, so its quantity is irrelevant.
        if (! empty($item['rejected'])) {
            return;
        }

        try {
            $validateQuantity->execute(
                $units[$item['item_detail_id'] ?? null] ?? null,
                (float) ($item['quantity'] ?? 0),
                $field,
                'ordered'
            );
        } catch (CustomValidationException $exception) {
            $validator->errors()->add(
                $exception->getField(),
                $exception->getErrorMessage()
            );
        }
    }
}
