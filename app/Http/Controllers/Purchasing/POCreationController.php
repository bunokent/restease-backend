<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\CreatePurchaseOrderDisbursement;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\BulkCreatePORequest;
use App\Http\Requests\Purchasing\CreatePORequest;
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
    public function create(CreatePORequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            $created = DB::transaction(function () use ($data) {

                $results = [];

                foreach ($data['purchase_orders'] as $poPayload) {

                    if (! empty($poPayload['id'])) {

                        $purchaseOrder = PurchaseOrder::whereKey($poPayload['id'])
                            ->lockForUpdate()
                            ->firstOrFail();

                    } else {

                        do {
                            $year = now()->format('Y');
                            $poNumber = 'PO-'.$year.'-'.strtoupper(Str::random(6));
                        } while (PurchaseOrder::where('po_number', $poNumber)->exists());

                        $purchaseOrder = PurchaseOrder::create([
                            'po_number' => $poNumber,
                            'supplier_id' => $poPayload['supplier_id'],
                            'prepared_by' => Auth::user()->employee->id,
                            'sub_total' => 0,
                            'total' => 0,
                            'tax_percentage' => $poPayload['tax_percentage'],
                            'tax_amount' => 0,
                            'shipping_charge' => $poPayload['shipping_charge'] ?? 0,
                            'payment_method' => $poPayload['payment_method'],
                            'payment_terms' => $poPayload['payment_terms'],
                            'needed_at' => $poPayload['needed_at'] ?? null,
                            'status' => $poPayload['status'] ?? 'pending',
                            'remarks' => $poPayload['remarks'] ?? null,
                        ]);
                    }

                    $mergedLines = [];

                    foreach ($poPayload['purchase_items'] as $item) {

                        $detailId = $item['item_detail_id'];

                        if (isset($mergedLines[$detailId])) {

                            $mergedLines[$detailId]['quantity'] += (float) $item['quantity'];
                            $mergedLines[$detailId]['total'] += (float) $item['total'];

                        } else {

                            $mergedLines[$detailId] = [
                                'item_detail_id' => $detailId,
                                'quantity' => (float) $item['quantity'],
                                'unit_price' => (float) $item['unit_price'],
                                'total' => (float) $item['total'],
                            ];
                        }
                    }

                    foreach ($mergedLines as $line) {

                        $existingLine = PurchaseItem::where('purchase_order_id', $purchaseOrder->id)
                            ->where('item_detail_id', $line['item_detail_id'])
                            ->lockForUpdate()
                            ->first();

                        if ($existingLine) {

                            $existingLine->quantity = (float) $existingLine->quantity
                                + (float) $line['quantity'];

                            $existingLine->total = (float) $existingLine->total
                                + (float) $line['total'];

                            // Keep the existing unit_price. Uncomment to let the
                            // newest payload price win instead.
                            // $existingLine->unit_price = $line['unit_price'];

                            $existingLine->save();

                        } else {

                            PurchaseItem::create([
                                'purchase_order_id' => $purchaseOrder->id,
                                'item_detail_id' => $line['item_detail_id'],
                                'quantity' => $line['quantity'],
                                'unit_price' => $line['unit_price'],
                                'total' => $line['total'],
                            ]);
                        }
                    }

                    $orderSubtotal = (float) $purchaseOrder->purchaseItems()->sum('total');
                    $taxPercentage = (float) $purchaseOrder->tax_percentage;
                    $taxAmount = $orderSubtotal * ($taxPercentage / 100);
                    $shippingCharge = (float) $purchaseOrder->shipping_charge;

                    $purchaseOrder->update([
                        'sub_total' => $orderSubtotal,
                        'tax_amount' => $taxAmount,
                        'total' => $orderSubtotal + $taxAmount + $shippingCharge,
                    ]);

                    // A submitted order raises the cash disbursement that pays
                    // for it; drafts are skipped inside the action.
                    app(CreatePurchaseOrderDisbursement::class)->execute($purchaseOrder);

                    $results[] = $purchaseOrder->load(
                        'supplier',
                        'purchaseItems.itemDetail.item'
                    );
                }

                return $results;
            });

        } catch (Throwable $throwable) {

            \Illuminate\Log\log($throwable->getMessage());

            return $this->dump($throwable->getMessage());
        }

        $count = count($created);

        return $this->created(
            $count.' purchase order'.($count === 1 ? '' : 's').' processed successfully.',
            [
                'purchase_orders' => $created,
            ]
        );
    }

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
                            'prepared_by' => Auth::user()->employee->id,
                            'sub_total' => $po['sub_total'],
                            'total' => $po['total'],
                            'tax_percentage' => $po['tax_percentage'],
                            'tax_amount' => $po['tax_amount'],
                            'shipping_charge' => $po['shipping_charge'] ?? 0,
                            'payment_method' => $po['payment_method'],
                            'payment_terms' => $po['payment_terms'],
                            'needed_at' => $po['needed_at'] ?? null,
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

                        // Bulk-created orders are submitted straight away, so
                        // each raises its linked cash disbursement.
                        app(CreatePurchaseOrderDisbursement::class)->execute($purchaseOrder);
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
