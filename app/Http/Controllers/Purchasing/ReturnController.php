<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateReturnRequest;
use App\Models\Delivery;
use App\Models\ReturnItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class ReturnController extends ApiController
{
    //    public function createIndex(string $id): JsonResponse
    //    {
    //        if (! Str::isUuid($id)) {
    //            return $this->badRequest('Invalid id');
    //        }
    //
    //        $delivery = Delivery::with('deliveryItems')->find($id);
    //        if (! $delivery) {
    //            return $this->notFound('Delivery not found');
    //        }
    //
    //        return $this->ok('Delivery details fetched successfully.', $delivery);
    //    }
    //
    //    public function create(CreateReturnRequest $request): JsonResponse
    //    {
    //        $data = $request->validated();
    //
    //        $employee = Auth::user()?->employee;
    //
    //        if (! $employee) {
    //            return $this->forbidden('No employee record is attached to your account.');
    //        }
    //
    //        try {
    //            $returnItems = DB::transaction(function () use ($data) {
    //                // Load the delivery once, with items + their purchase-item chain,
    //                // so we can validate ownership and deduct stock without extra queries.
    //                $delivery = Delivery::with([
    //                    'deliveryItems.purchaseItem.itemDetail.item',
    //                ])->findOrFail($data['delivery_id']);
    //
    //                $created = collect();
    //
    //                foreach ($data['return_items'] as $index => $item) {
    //                    $deliveryItem = $delivery->deliveryItems
    //                        ->firstWhere('id', $item['delivery_item_id']);
    //
    //                    if (! $deliveryItem) {
    //                        throw new CustomValidationException(
    //                            "return_items.{$index}.delivery_item_id",
    //                            'The selected item does not belong to this delivery.'
    //                        );
    //                    }
    //
    //                    $qty = (float) $item['quantity'];
    //
    //                    // How much of this delivery item can still be returned.
    //                    $returnable = (float) $deliveryItem->quantity
    //                        - (float) $deliveryItem->quantity_returned;
    //
    //                    if ($qty > $returnable) {
    //                        throw new CustomValidationException(
    //                            "return_items.{$index}.quantity",
    //                            "You can only return up to {$returnable} of this item."
    //                        );
    //                    }
    //
    //                    $resolution = $item['resolution'] ?? null;
    //
    //                    $returnItem = ReturnItem::create([
    //                        'delivery_item_id' => $deliveryItem->id,
    //                        'quantity' => $item['quantity'],
    //                        'reason' => $item['reason'],
    //                        'resolution' => $resolution,
    //                        // Only persist these when they make sense for the resolution.
    //                        'receipt_number' => $resolution === 'refunded'
    //                            ? ($item['receipt_number'] ?? null)
    //                            : null,
    //                        'refund_amount' => $resolution === 'refunded'
    //                            ? ($item['refund_amount'] ?? null)
    //                            : null,
    //                        'delivery_replacement_id' => $resolution === 'replaced'
    //                            ? ($item['delivery_replacement_id'] ?? null)
    //                            : null,
    //                    ]);
    //
    //                    // Bump cumulative returned qty so future returns are capped correctly.
    //                    $deliveryItem->increment('quantity_returned', $qty);
    //
    //                    // ── Deduct stock ──
    //                    $purchaseItem = $deliveryItem->purchaseItem;
    //
    //                    if ($qty > 0 && $purchaseItem?->itemDetail) {
    //                        app(UpdateStock::class)->execute(
    //                            itemDetail: $purchaseItem->itemDetail,
    //                            stockChange: -$qty,
    //                            logType: ItemInventoryLogType::Return->value,
    //                            delivery: $delivery,
    //                            note: "Returned {$qty} from {$delivery->delivery_number} ({$item['reason']})",
    //                        );
    //                    }
    //
    //                    $created->push($returnItem);
    //                }
    //
    //                return $created;
    //            });
    //
    //            return $this->created('Return created successfully.', $returnItems);
    //        } catch (CustomValidationException $exception) {
    //            return $this->unprocessableEntity([
    //                'errors' => [
    //                    $exception->getField() => [$exception->getErrorMessage()],
    //                ],
    //            ]);
    //        } catch (Throwable $throwable) {
    //            Log::error('Failed to create return', [
    //                'message' => $throwable->getMessage(),
    //                'trace' => $throwable->getTraceAsString(),
    //                'payload' => $data,
    //            ]);
    //
    //            return $this->internalServerError(
    //                'Something went wrong while creating the return.'
    //            );
    //        }
    //    }
}
