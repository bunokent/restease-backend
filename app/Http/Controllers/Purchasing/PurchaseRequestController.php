<?php

namespace App\Http\Controllers\Purchasing;

use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\ConvertToPORequest;
use App\Http\Resources\RequestResource;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use App\Models\Supplier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PurchaseRequestController extends ApiController
{
    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'pending');

        $validStatus = ['all', 'pending', 'declined', 'approved', 'completed'];

        if (! in_array($status, $validStatus)) {
            $status = 'pending';
        }

        $requests = Request::with('employee')
            ->where('requests.status', $status)
            ->withCount('requestItems')
            ->withMin('requestItems as earliest_needed_at', 'needed_at')
            ->orderBy('earliest_needed_at')
            ->paginate(8);

        $activeRole = Auth::user()->active_role;

        if ($activeRole == RoleName::PropertyCustodian->value) {
            $role = 'pc';
        } elseif ($activeRole == RoleName::Admin->value) {
            $role = 'admin';
        } else {
            return $this->forbidden();
        }

        $requests->setPath(config('app.frontend_url').'/'.$role.'/puchase-requests');

        return $this->ok('Purchase Orders fetched successfully.', $requests);
    }

    public function show(string $id): JsonResponse
    {
        if (Str::isUuid($id)) {
            $this->badRequest('Invalid ID format');
        }

        $request = Request::with(['employee', 'requestItems', 'requestItems.itemDetail' => function ($builder) {
            $builder->with('item');
        }])->find($id);

        return $this->ok('Purchase Order fetched successfully.', new RequestResource($request));
    }

    public function getPendingRequests(): JsonResponse
    {
        $requests = Request::with(['employee'])->withCount('requestItems')->where('status', 'pending')->get();

        return $this->ok('Purchase Requests fetched successfully.', $requests);
    }

    public function countPendingRequests(): JsonResponse
    {
        $numOfPendingRequest = Request::where('status', 'pending')->count();

        return $this->ok('Purchase Requests fetched successfully.', $numOfPendingRequest);
    }

    //    public function convertToPOIndex(HttpRequest $request): JsonResponse
    //    {
    //        $id = $request->query('id', '');
    //
    //        if (empty($id) || ! Str::isUuid($id)) {
    //            return $this->badRequest('Invalid ID format');
    //        }
    //
    //        $req = Request::with(['requestItems' => function ($builder) {
    //            $builder->where('status', 'pending');
    //        }, 'requestItems.itemDetail', 'requestItems.itemDetail.item'])->find($id);
    //
    //        $suppliers = Supplier::with(['itemDetails', 'itemDetails.item'])->get();
    //
    //        return $this->ok('Data fetched successfully.', [
    //            'request' => $req,
    //            'suppliers' => $suppliers,
    //        ]);
    //    }

    public function convertToPOIndex(HttpRequest $request): JsonResponse
    {
        $id = $request->query('id', '');

        if (empty($id) || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $req = Request::with([
            'requestItems' => function ($builder) {
                $builder
                    ->where('status', 'pending')
                    ->withSum(
                        ['purchaseItems as consumed_quantity_sum' => function ($q) {
                            $q->whereHas('purchaseOrder', fn ($po) => $po->where('status', '!=', 'declined')
                            );
                        }],
                        'purchase_request_items.quantity'
                    );
            },
            'requestItems.itemDetail',
            'requestItems.itemDetail.item',
        ])->find($id);

        if (! $req) {
            return $this->notFound('Request not found');
        }

        // Fold consumed/remaining into each request item explicitly.
        $req->requestItems->each(function ($ri) {
            $consumed = (float) ($ri->consumed_quantity_sum ?? 0);
            $remaining = max(0, (float) $ri->quantity - $consumed);

            // Remove the withSum helper column so it doesn't leak into the payload.
            unset($ri->consumed_quantity_sum);

            $ri->setAttribute('consumed_quantity', $consumed);
            $ri->setAttribute('remaining_quantity', $remaining);
        });

        $suppliers = Supplier::with(['itemDetails', 'itemDetails.item'])->get();

        return $this->ok('Data fetched successfully.', [
            'request' => $req,
            'suppliers' => $suppliers,
        ]);
    }

    public function convertToPO(ConvertToPORequest $request): JsonResponse
    {
        $data = $request->validated();

        try {
            DB::transaction(function () use ($data) {

                /*
                 * CREATE / UPDATE PURCHASE ORDERS
                 */
                if (! empty($data['purchase_orders'])) {

                    foreach ($data['purchase_orders'] as $po) {

                        /*
                         * Attach to an existing PO, or create a new one.
                         * This check must be PER-PO, not on the outer array.
                         */
                        if (! empty($po['id'])) {

                            $purchaseOrder = PurchaseOrder::findOrFail($po['id']);

                        } else {

                            do {
                                $year = now()->format('Y');
                                $poNumber = 'PO-'.$year.'-'.strtoupper(Str::random(6));
                            } while (PurchaseOrder::where('po_number', $poNumber)->exists());

                            $purchaseOrder = PurchaseOrder::create([
                                'po_number' => $poNumber,
                                'supplier_id' => $po['supplier_id'],
                                'sub_total' => 0,
                                'total' => 0,
                                'tax_percentage' => $po['tax_percentage'],
                                'tax_amount' => 0,
                                'mode_of_payment' => $po['mode_of_payment'],
                                'due_date' => $po['due_date'] ?? null,
                                'status' => $po['status'] ?? 'pending',
                            ]);
                        }

                        foreach ($po['purchase_items'] as $purchaseItem) {

                            /*
                             * MERGE RULE
                             * ----------
                             * A PO line is uniquely identified by
                             * (purchase_order_id, item_detail_id).
                             *
                             * Whether this PO is brand-new or an existing one we
                             * are attaching to, we look up the line by that pair:
                             *
                             *   - found     → merge: add the incoming qty/total
                             *                 into the existing row
                             *   - not found → create a fresh row seeded from
                             *                 the payload
                             *
                             * This is what folds "attach another request item
                             * with the same detail onto the same PO" into one
                             * line instead of duplicating it.
                             */
                            $existingLine = PurchaseItem::where('purchase_order_id', $purchaseOrder->id)
                                ->where('item_detail_id', $purchaseItem['item_detail_id'])
                                ->lockForUpdate()
                                ->first();

                            if ($existingLine) {

                                // ── MERGE into the existing line ──
                                $existingLine->quantity = (float) $existingLine->quantity
                                    + (float) $purchaseItem['quantity'];

                                $existingLine->total = (float) $existingLine->total
                                    + (float) $purchaseItem['total'];

                                // Keep the original unit_price. Uncomment the next
                                // line if the newest payload price should win.
                                // $existingLine->unit_price = $purchaseItem['unit_price'];

                                $existingLine->save();

                                $purchaseItemModel = $existingLine;

                            } else {

                                // ── CREATE a fresh line ──
                                $purchaseItemModel = PurchaseItem::create([
                                    'purchase_order_id' => $purchaseOrder->id,
                                    'item_detail_id' => $purchaseItem['item_detail_id'],
                                    'quantity' => $purchaseItem['quantity'],
                                    'unit_price' => $purchaseItem['unit_price'],
                                    'total' => $purchaseItem['total'],
                                ]);
                            }

                            /*
                             * The payload sends ONE request_item_id per line —
                             * not an array. Fetch the single request item.
                             */
                            $requestItemId = $purchaseItem['request_item_id'];
                            $requestItem = RequestItem::findOrFail($requestItemId);
                            $requestModel = $requestItem->request;

                            /*
                             * Pivot attach. Each conversion writes its own pivot
                             * row so a later "buy the remaining qty" against the
                             * SAME PO line still records its own audit entry —
                             * which is why the pivot has NO unique key.
                             *
                             * The purchase_request_items table requires quantity
                             * (NOT NULL, no default).
                             */
                            $requestItem->purchaseItems()->attach(
                                $purchaseItemModel->id,
                                ['quantity' => $purchaseItem['quantity']]
                            );

                            /*
                             * Preserve the original behavior where changing the
                             * selected item detail creates a RequestItemUpdate.
                             */
                            if ($requestItem->item_detail_id !== $purchaseItem['item_detail_id']) {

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
                                    'created_at' => now(),
                                ]);
                            }

                            /*
                             * Sum the pivot quantity across ALL POs / conversions
                             * for this request item. Column must be qualified —
                             * otherwise the join to purchase_items makes it
                             * ambiguous.
                             */
                            $orderedQuantity = $requestItem
                                ->purchaseItems()
                                ->sum('purchase_request_items.quantity');

                            $requestedQuantity = $requestItem->quantity;

                            /*
                             * Fully ordered → approved. Partially ordered → stays
                             * pending so it can still be picked up by a future PO.
                             */
                            if ($orderedQuantity >= $requestedQuantity) {
                                $requestItem->update(['status' => 'approved']);
                            } else {
                                $requestItem->update(['status' => 'pending']);
                            }

                            $this->updateRequestStatus($requestModel);
                        }

                        /*
                         * Recompute PO totals from ALL items (existing + newly
                         * added). Needed because when attaching, the payload
                         * only carries the delta.
                         */
                        $orderSubtotal = (float) $purchaseOrder->purchaseItems()->sum('total');
                        $taxPercentage = (float) $purchaseOrder->tax_percentage;
                        $taxAmount = $orderSubtotal * ($taxPercentage / 100);

                        $purchaseOrder->update([
                            'sub_total' => $orderSubtotal,
                            'tax_amount' => $taxAmount,
                            'total' => $orderSubtotal + $taxAmount,
                        ]);
                    }
                }

                /*
                 * REJECTED ITEMS
                 */
                if (! empty($data['rejected_items'])) {

                    foreach ($data['rejected_items'] as $rejectedItem) {

                        $requestItem = RequestItem::findOrFail(
                            $rejectedItem['request_item_id']
                        );

                        $requestModel = $requestItem->request;

                        $requestItem->update([
                            'status' => 'declined',
                            'reason' => $rejectedItem['reason'],
                        ]);

                        $this->updateRequestStatus($requestModel);
                    }
                }
            });

        } catch (Throwable $throwable) {

            \Illuminate\Log\log($throwable->getMessage());

            return $this->dump($throwable->getMessage());
        }

        $poCount = count($data['purchase_orders'] ?? []);
        $rejectedCount = count($data['rejected_items'] ?? []);

        if ($poCount === 0 && $rejectedCount === 0) {
            return $this->ok(
                'No purchase orders or rejected items were processed.'
            );
        }

        $message =
            $poCount.' purchase order(s) created. '.
            $rejectedCount.' rejected item(s).';

        return $this->created($message);
    }

    /**
     * Update the parent Purchase Request status
     * based on the current state of its RequestItems.
     */
    private function updateRequestStatus($request): void
    {
        $items = $request->requestItems;

        if ($items->isEmpty()) {
            return;
        }

        /*
         * If every item is declined,
         * the entire request is declined.
         */
        if ($items->every(fn ($item) => $item->status === 'declined')) {

            $request->update([
                'status' => 'declined',
            ]);

            return;
        }

        /*
         * If any item is still pending,
         * the request is still open for purchasing.
         *
         * This is important because one request can
         * generate multiple Purchase Orders.
         */
        if ($items->contains(
            fn ($item) => $item->status === 'pending'
        )) {

            $request->update([
                'status' => 'pending',
            ]);

            return;
        }

        /*
         * If every non-declined item has been fully ordered,
         * the request is approved.
         */
        if ($items->every(
            fn ($item) => in_array($item->status, ['approved', 'declined'])
        )) {

            $request->update([
                'status' => 'approved',
            ]);
        }
    }
}
