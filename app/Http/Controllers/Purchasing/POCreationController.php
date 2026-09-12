<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\BulkCreatePORequest;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class POCreationController extends ApiController
{
    public function bulkCreate(BulkCreatePORequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($data) {
                if (! empty($data['purchase_orders'])) {

                    foreach ($data['purchase_orders'] as $po) {
                        do {
                            $year = now()->format('Y');
                            $poNumber = 'PO-'.$year.'-'.strtoupper(Str::random(6));
                        } while (PurchaseOrder::where('po_number', $poNumber)->exists());

                        $purchaseOrder = PurchaseOrder::create([
                            'po_number' => $poNumber,
                            'supplier_id' => $po['supplier_id'],
                            'sub_total' => $po['sub_total'],
                            'total' => $po['total'],
                            'tax_percentage' => $po['tax_percentage'],
                            'tax_amount' => $po['tax_amount'],
                            'mode_of_payment' => $po['mode_of_payment'],
                            'due_date' => $po['due_date'] ?? null,
                        ]);

                        foreach ($po['purchase_items'] as $purchaseItem) {
                            $purchaseItemModel = PurchaseItem::create([
                                'purchase_order_id' => $purchaseOrder->id,
                                'item_detail_id' => $purchaseItem['item_detail_id'],
                                'quantity' => $purchaseItem['quantity'],
                                'unit_price' => $purchaseItem['unit_price'],
                                'total' => $purchaseItem['total'],
                            ]);

                            foreach ($purchaseItem['request_item_ids'] as $requestItemId) {
                                $requestItem = RequestItem::findOrFail($requestItemId);
                                $request = $requestItem->request;

                                $requestItem->purchaseItems()->attach($purchaseItemModel->id);

                                if ($requestItem->item_detail_id === $purchaseItem['item_detail_id']) {
                                    $requestItem->update(['status' => 'approved']);

                                    if ($request->requestItems()->where('status', 'pending')->doesntExist()) {
                                        $request->update(['status' => 'approved']);
                                    }

                                    continue;
                                }

                                RequestItemUpdate::create([
                                    'request_item_id' => $requestItem->id,
                                    'item_detail_id' => $requestItem->item_detail_id,
                                    'quantity' => $requestItem->quantity,
                                    'status' => $requestItem->status,
                                    'reason' => $requestItem->reason,
                                    'created_at' => $requestItem->created_at,
                                    'edited_by' => $requestItem->edited_by,
                                ]);

                                $requestItem->update([
                                    'edited_by' => Auth::user()->employee->id,
                                    'item_detail_id' => $purchaseItem['item_detail_id'],
                                    'status' => 'approved',
                                    'created_at' => now(),
                                ]);

                                $request = $requestItem->request;

                                if ($request->requestItems()->where('status', 'pending')->doesntExist()) {
                                    $request->update(['status' => 'approved']);
                                }
                            }
                        }
                    }
                }

                if (! empty($data['rejected_items'])) {
                    foreach ($data['rejected_items'] as $rejectedItem) {
                        $requestItem = RequestItem::findOrFail($rejectedItem['request_item_id']);
                        $request = $requestItem->request;

                        $requestItem->update([
                            'status' => 'declined',
                            'reason' => $rejectedItem['reason'],
                        ]);

                        if ($request->requestItems()->where('status', '!=', 'declined')->doesntExist()) {
                            $request->update(['status' => 'declined']);
                        } elseif ($request->requestItems()->whereIn('status', ['completed', 'pending'])->doesntExist()) {
                            $request->update(['status' => 'approved']);
                        } elseif ($request->requestItems()->whereIn('status', ['pending', 'approved'])->doesntExist()) {
                            $request->update(['status' => 'completed']);
                        }
                    }
                }
            });
        } catch (Throwable $throwable) {
            \Illuminate\Log\log($throwable->getMessage());

            return $this->dump($throwable->getMessage());
        }

        $poCount = count($data['purchase_orders'] ?? []);
        $rejectedCount = count($data['rejected_items'] ?? []);

        $message = '';

        if ($poCount > 0 || $rejectedCount > 0) {
            $message = $poCount.' purchase order(s) created. '.$rejectedCount.' rejected item(s).';
        }

        if (empty($message)) {
            return $this->ok('No purchase orders or rejected items were processed.');
        }

        return $this->created($message);
    }
}
