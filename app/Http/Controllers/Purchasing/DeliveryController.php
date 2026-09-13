<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreateDeliveryRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\PurchaseOrder;
use App\Models\ReturnItem;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class DeliveryController extends ApiController
{
    public function index(): JsonResponse
    {
        $deliveries = Delivery::with(['employee', 'deliveryItems', 'deliveryItems.returnItem'])->get();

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

        try {
            DB::transaction(function () use ($data) {
                $file = $data['proof_of_delivery'];
                $filename = Str::uuid().'.'.$file->getClientOriginalExtension();
                $proofOfDelivery = $file->storeAs(
                    'proof-of-deliveries/'.now()->format('Y/m'),
                    $filename,
                    'local'
                );

                $delivery = Delivery::create([
                    'purchase_order_id' => $data['purchase_order_id'],
                    'employee_id' => Auth::user()->employee->id,
                    'delivered_at' => $data['delivered_at'],
                    'delivery_person' => $data['delivery_person'],
                    'proof_of_delivery' => $proofOfDelivery,
                ]);

                foreach ($data['delivery_items'] as $item) {
                    $deliveryItem = DeliveryItem::create([
                        'delivery_id' => $delivery->id,
                        'item_detail_id' => $item['item_detail_id'],
                        'quantity' => $item['quantity'],
                    ]);

                    if ($item['number_of_return'] > 0) {
                        ReturnItem::create([
                            'delivery_item_id' => $deliveryItem->id,
                            'quantity' => $item['number_of_return'],
                        ]);
                    }
                }
            });
        } catch (Throwable $throwable) {
            logs($throwable->getMessage());

            return $this->internalServerError('Something went wrong');
        }

        return $this->created('Data fetched successfully.');
    }
}
