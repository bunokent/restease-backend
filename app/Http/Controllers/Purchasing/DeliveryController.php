<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Enums\RoleName;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateDeliveryRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\PurchaseItem;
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
            'employee',
            'deliveryItems',
            'deliveryItems.returnItem',
            'purchaseOrder']);

        if (! empty($search)) {
            $query->whereRaw('LOWER(delivery_number) LIKE ?', [strtolower(trim($search)).'%']);
        }

        $deliveries = $query->paginate(1);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';
        $deliveries->setPath(config('app.frontend_url').'/'.$role.'/deliveries');

        return $this->ok('Data fetched successfully', $deliveries);
    }

    public function createIndex(Request $request): JsonResponse
    {
        $id = $request->query('id', '');

        if ($id === '' || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid id');
        }

        $po = PurchaseOrder::with(['purchaseItems', 'purchaseItems.itemDetail', 'purchaseItems.itemDetail.item', 'supplier'])->find($id);

        if ($po === null) {
            return $this->notFound('PO not found');
        }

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
                    'employee_id' => $employee->id,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_person' => $data['delivery_person'],
                ]);

                foreach ($data['delivery_items'] as $index => $item) {
                    $purchaseItem = PurchaseItem::with('itemDetail.item')
                        ->lockForUpdate()
                        ->find($item['purchase_item_id']);

                    $alreadyDelivered = (float) DeliveryItem::where(
                        'purchase_item_id',
                        $purchaseItem->id
                    )->sum('quantity');

                    $newDeliveredTotal = $alreadyDelivered + (float) $item['quantity'];

                    if ($newDeliveredTotal > (float) $purchaseItem->quantity) {
                        $itemName = $purchaseItem->itemDetail?->item?->name ?? 'item';

                        throw new CustomValidationException(
                            "delivery_items.{$index}.quantity",
                            sprintf(
                                'Delivery exceeds remaining quantity for "%s". Ordered %s, already delivered %s, attempting to add %s.',
                                $itemName,
                                $purchaseItem->quantity,
                                $alreadyDelivered,
                                $item['quantity'],
                            )
                        );
                    }

                    $deliveryItem = DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'purchase_item_id' => $purchaseItem->id,
                        'quantity' => $item['quantity'],
                    ]);

                    $returned = (float) ($item['number_of_return'] ?? 0);
                    $received = (float) $item['quantity'] - $returned;

                    if ($received > 0 && $purchaseItem->itemDetail) {
                        app(UpdateStock::class)->execute(
                            itemDetail: $purchaseItem->itemDetail,
                            stockChange: $received,
                            logType: ItemInventoryLogType::Purchase->value,
                            po: $delivery->purchase_order,
                            note: "Received via {$delivery->delivery_number}",
                        );
                    }

                    $purchaseItem->update([
                        'status' => $newDeliveredTotal >= (float) $purchaseItem->quantity
                            ? 'delivered'
                            : 'partially_delivered',
                    ]);

                    if ($returned > 0) {
                        ReturnItem::create([
                            'delivery_item_id' => $deliveryItem->id,
                            'quantity' => $returned,
                            'reason' => $item['reason'],
                        ]);
                    }
                }

                $purchaseOrder = PurchaseOrder::with('purchaseItems')->find(
                    $data['purchase_order_id']
                );

                if ($purchaseOrder && $purchaseOrder->purchaseItems->isNotEmpty()) {
                    $allDelivered = $purchaseOrder->purchaseItems->every(
                        fn ($pi) => $pi->status === 'delivered'
                    );

                    if ($allDelivered) {
                        $purchaseOrder->update(['status' => 'completed']);
                    }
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
}
