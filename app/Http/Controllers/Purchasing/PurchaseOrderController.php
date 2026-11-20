<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\CreatePurchaseOrderDisbursement;
use App\Actions\SyncPurchaseOrderDisbursement;
use App\Actions\UpdateRequestStatus;
use App\Actions\UpdateStock;
use App\Enums\ItemInventoryLogType;
use App\Enums\ItemType;
use App\Enums\RoleName;
use App\Http\Controllers\ApiController;
use App\Http\Controllers\Concerns\FiltersByYearMonth;
use App\Http\Requests\Purchasing\ApprovePORequest;
use App\Http\Requests\Purchasing\CancelPORequest;
use App\Http\Requests\Purchasing\CancelRemainingRequest;
use App\Http\Requests\Purchasing\CreatePurchaseOrderDisbursementRequest;
use App\Http\Requests\Purchasing\DeclinePORequest;
use App\Http\Requests\Purchasing\MarkPOAsCompleteRequest;
use App\Http\Requests\Purchasing\UpdatePurchaseOrderRequest;
use App\Http\Resources\RequestResource;
use App\Http\Resources\SupplierResource;
use App\Models\CashDisbursementRequest;
use App\Models\Employee;
use App\Models\Item;
use App\Models\ItemDetail;
use App\Models\PurchaseItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderUpdate;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\Supplier;
use App\Support\Notifications\PurchaseRequestNotification;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class PurchaseOrderController extends ApiController
{
    use FiltersByYearMonth;

    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'draft');
        $search = $request->query('search', '');

        $validStatus = ['draft', 'pending', 'approved', 'declined', 'completed', 'cancelled', 'all'];
        if (! in_array($status, $validStatus)) {
            $status = 'draft';
        }

        $query = PurchaseOrder::with([
            'purchaseItems',
            'purchaseItems.requestItems',
            'purchaseItems.requestItems.request',
            'purchaseItems.itemDetail',
            'supplier',
        ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        }

        if (! empty($search)) {
            $query->whereRaw('LOWER(po_number) LIKE ?', [strtolower($search).'%']);
        }

        $this->applyYearMonthFilter($query, $request, 'created_at');

        $purchaseOrders = $query->paginate(5);

        $activeRole = Auth::user()->employee->user->active_role;
        $role = $activeRole == RoleName::PropertyCustodian->value ? 'pc' : 'admin';

        $purchaseOrders->setPath(config('app.frontend_url').'/'.$role.'/purchase-orders');

        // ── Stats ─────────────────────────────────────────────────────────
        $stats = [
            'total' => PurchaseOrder::count(),
            'pending' => PurchaseOrder::where('status', 'pending')->count(),
            'approved' => PurchaseOrder::where('status', 'approved')->count(),
            'completed' => PurchaseOrder::where('status', 'completed')->count(),
            'this_month' => PurchaseOrder::whereBetween('created_at', [
                now()->startOfMonth(), now()->endOfMonth(),
            ])->count(),
        ];
        // ──────────────────────────────────────────────────────────────────

        return $this->ok('Purchase Orders fetched successfully.', [
            ...$purchaseOrders->toArray(),
            'stats' => $stats,
        ]);
    }

    public function show(HttpRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.requestItems',
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.itemDetail.item',
            'preparedBy',
            'approvedBy',
            'declinedBy',
            // The details page lists only real inbound deliveries — replacement
            // deliveries (return_origin_id set) belong to their return slip.
            'deliveries' => fn ($query) => $query->whereNull('return_origin_id'),
            'deliveries.rider',
            'paymentPurchases' => fn ($query) => $query->orderByDesc('paid_at'),
            'paymentPurchases.recordedBy',
            'paymentPurchases.lines.purchaseItem.itemDetail.item',
            'invoices' => fn ($query) => $query->orderByDesc('issued_at'),
            'invoices.delivery',
            'invoices.paymentBatch',
            'updates.editedBy',
            'supplier'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        // Every cash disbursement raised for this order, newest first,
        // paginated (8 per page) with its full workflow trail so the details
        // page can show the lifetime of each.
        $page = max(1, (int) $request->query('page', 1));

        $disbursements = CashDisbursementRequest::with([
            'employee',
            'reviewedBy',
            'formGeneratedBy',
            'completedBy',
            'purchaseOrder',
            'updates',
            'updates.editedBy',
        ])
            ->withSum(
                ['cashReturns as pending_returns_sum' => fn ($q) => $q->where('status', 'returned')],
                'amount'
            )
            ->where('purchase_order_id', $purchaseOrder->id)
            ->latest()
            ->paginate(8, ['*'], 'page', $page);

        // Everything already committed to pay for this order — every request
        // that is not rejected or cancelled. Once this covers the order total
        // there is nothing left to fund, so the fallback request is hidden.
        $disbursedTotal = (float) $purchaseOrder->cashDisbursements()
            ->whereNotIn('status', ['rejected', 'cancelled'])
            ->sum('requested_amount');

        return $this->ok('Purchase order fetched successfully', [
            ...$purchaseOrder->toArray(),
            'cash_disbursements' => [...$disbursements->toArray()],
            'disbursed_total' => round($disbursedTotal, 2),
        ]);
    }

    /**
     * Raise an additional cash disbursement for an approved pay-on-purchase
     * order — the fallback for a price mismatch that left the released funds
     * short.
     */
    public function storeDisbursement(CreatePurchaseOrderDisbursementRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        // Raising the fallback request is the property custodian's action;
        // an administrator only views purchase orders.
        if (! Auth::user()->hasRoleName(RoleName::PropertyCustodian->value)) {
            return $this->forbidden('Only a property custodian can raise an additional disbursement.');
        }

        if ($purchaseOrder->status !== 'approved') {
            return $this->badRequest('Additional disbursements can only be raised for approved purchase orders.');
        }

        if (($purchaseOrder->payment_terms ?? null) !== 'on_purchase') {
            return $this->badRequest('Additional disbursements are only available for pay-on-purchase orders.');
        }

        // The requester may attach a supporting document (quotation, receipt…).
        $documentPath = null;
        $documentUrl = null;

        if ($request->hasFile('supporting_document')) {
            $documentPath = $request->file('supporting_document')
                ->store('cash_disbursement_documents', 'public');
            $documentUrl = Storage::disk('public')->url($documentPath);
        }

        try {
            $disbursement = DB::transaction(
                fn () => app(CreatePurchaseOrderDisbursement::class)
                    ->createAdditional($purchaseOrder, $request->validated(), $documentPath, $documentUrl)
            );

            $disbursement = $disbursement->load([
                'employee',
                'reviewedBy',
                'formGeneratedBy',
                'completedBy',
                'updates',
                'updates.editedBy',
                'purchaseOrder',
            ]);

            return $this->created(
                'Cash disbursement request submitted successfully.',
                $disbursement
            );
        } catch (Throwable $throwable) {
            Log::error('Failed to create purchase order disbursement', [
                'purchase_order_id' => $id,
                'message' => $throwable->getMessage(),
            ]);

            return $this->internalServerError(
                'Something went wrong while creating the cash disbursement.'
            );
        }
    }

    public function updateIndex(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems' => function ($query) {
                $query->whereIn('status', ['draft', 'pending']);
            },
            'purchaseItems.requestItems',
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.itemDetail.item',
            'preparedBy',
            'approvedBy',
            'declinedBy',
            'deliveries',
            'updates.editedBy',
            'supplier'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        return $this->ok('Purchase order fetched successfully', $purchaseOrder);
    }

    public function update(UpdatePurchaseOrderRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.requestItems.request',
            'purchaseItems.itemDetail.item',
            'supplier',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if (! in_array($purchaseOrder->status, ['pending', 'draft'])) {
            return $this->badRequest('Purchase order is not editable');
        }

        // Diff the review edits before the transaction mutates the order.
        $previousTerms = $purchaseOrder->payment_terms;
        $changes = $this->purchaseOrderUpdateChanges($purchaseOrder, $data);

        try {
            DB::transaction(function () use ($purchaseOrder, $data, $changes, $previousTerms) {
                $updateRequestStatus = app(UpdateRequestStatus::class);
                $affectedRequestIds = collect();
                $affectedRequestItemIds = collect();

                $existingIds = $purchaseOrder->purchaseItems->pluck('id')->all();
                $incomingIds = collect($data['purchase_items'])->pluck('id')->all();
                $removedIds = array_diff($existingIds, $incomingIds);

                $purchaseOrder->update([
                    'supplier_id' => $data['supplier_id'],
                    'sub_total' => $data['sub_total'],
                    'total' => $data['sub_total'] + $data['tax_amount'] + ($data['shipping_charge'] ?? 0),
                    'tax_percentage' => $data['tax_percentage'],
                    'tax_amount' => $data['tax_amount'],
                    'shipping_charge' => $data['shipping_charge'] ?? 0,
                    'payment_method' => $data['payment_method'],
                    'payment_terms' => $data['payment_terms'],
                    'needed_at' => $data['needed_at'] ?? null,
                ]);

                // Changing the payment terms during review re-wires the cash
                // disbursement that pays for the order. Dropping to Net 15
                // declines the pay-on-purchase request; switching back to
                // pay-on-purchase raises a fresh one for the custodian.
                // Only a submitted (pending) order carries a disbursement, so
                // draft edits are left for the submit step to handle.
                if ($purchaseOrder->status === 'pending' && $previousTerms !== $purchaseOrder->payment_terms) {
                    if ($purchaseOrder->payment_terms === 'net_15') {
                        app(SyncPurchaseOrderDisbursement::class)->decline(
                            $purchaseOrder,
                            'Payment terms changed to Net 15.'
                        );
                    } elseif ($purchaseOrder->payment_terms === 'on_purchase') {
                        app(CreatePurchaseOrderDisbursement::class)->createForReview($purchaseOrder);
                    }
                }

                // ── 1. Removed items ──
                foreach ($removedIds as $removedId) {
                    /** @var PurchaseItem $purchaseItem */
                    $purchaseItem = $purchaseOrder->purchaseItems->firstWhere('id', $removedId);
                    if (! $purchaseItem) {
                        continue;
                    }

                    // Collect request IDs BEFORE detach — after detach the pivot is gone.
                    $affectedRequestIds = $affectedRequestIds->merge(
                        $purchaseItem->requestItems->pluck('request_id')
                    );

                    // The removed line's allocations are released, so these
                    // request items are recomputed against whatever still
                    // covers them once the line is gone.
                    $affectedRequestItemIds = $affectedRequestItemIds->merge(
                        $purchaseItem->requestItems->pluck('id')
                    );

                    $purchaseItem->requestItems()->detach();
                    $purchaseItem->delete();
                }

                // ── 2. Updated / rejected items ──
                foreach ($data['purchase_items'] as $row) {
                    /** @var PurchaseItem $item */
                    $item = PurchaseItem::with('requestItems')->findOrFail($row['id']);

                    if ($row['rejected'] ?? false) {
                        $item->update([
                            'status' => 'declined',
                            'declined_reason' => $row['rejected_reason'],
                        ]);

                        $affectedRequestIds = $affectedRequestIds->merge(
                            $item->requestItems->pluck('request_id')
                        );

                        foreach ($item->requestItems as $requestItem) {
                            if ($requestItem->status === 'approved') {
                                $requestItem->update([
                                    'status' => 'declined',
                                    'declined_reason' => $row['rejected_reason'] ?? null,
                                ]);
                            }
                        }

                        continue;
                    }

                    $item->update([
                        'item_detail_id' => $row['item_detail_id'],
                        'quantity' => $row['quantity'],
                        'unit_price' => $row['unit_price'],
                        'total' => $row['total'],
                        'status' => 'pending',
                    ]);

                    // Affected requests = the ones currently linked (about to be detached
                    // if not in the new pivot) + the ones in the new pivot.
                    $affectedRequestIds = $affectedRequestIds->merge(
                        $item->requestItems->pluck('request_id')
                    );

                    $newRequestItemIds = collect($row['request_items'] ?? [])
                        ->pluck('id')
                        ->map(fn ($id) => (int) $id)
                        ->all();

                    if (! empty($newRequestItemIds)) {
                        $affectedRequestIds = $affectedRequestIds->merge(
                            RequestItem::whereIn('id', $newRequestItemIds)
                                ->pluck('request_id')
                        );
                    }

                    $pivot = collect($row['request_items'] ?? [])
                        ->mapWithKeys(fn ($ri) => [
                            (int) $ri['id'] => ['quantity' => $ri['quantity']],
                        ])
                        ->all();

                    $item->requestItems()->sync($pivot);

                    // The line's quantity may have changed, so re-derive the
                    // status of both the request items dropped from the line
                    // and the ones now allocated to it.
                    $affectedRequestItemIds = $affectedRequestItemIds
                        ->merge($item->requestItems->pluck('id'))
                        ->merge($newRequestItemIds);
                }

                // ── 3. Re-derive each affected request item from its allocations ──
                $requestItemIds = $affectedRequestItemIds
                    ->filter()
                    ->unique()
                    ->values();

                if ($requestItemIds->isNotEmpty()) {
                    RequestItem::whereIn('id', $requestItemIds)
                        ->get()
                        ->each(fn ($requestItem) => $this->syncRequestItemStatus($requestItem));
                }

                // ── 4. Recalculate parent Request status once per affected request ──
                $requestIds = $affectedRequestIds
                    ->filter()
                    ->unique()
                    ->values();

                if ($requestIds->isNotEmpty()) {
                    Request::with('requestItems')
                        ->whereIn('id', $requestIds)
                        ->get()
                        ->each(fn ($req) => $updateRequestStatus->execute($req));
                }

                // The admin's review edits become part of the PO updates
                // trail, but only once the order has been submitted (pending).
                if ($purchaseOrder->status === 'pending' && $changes !== []) {
                    PurchaseOrderUpdate::record(
                        $purchaseOrder,
                        'updated',
                        $this->updateActor(),
                        $changes
                    );
                }

                // Keep a still-pending linked disbursement's amount in step
                // with the order total the admin just edited.
                app(SyncPurchaseOrderDisbursement::class)->syncAmount($purchaseOrder);
            });
        } catch (Throwable $throwable) {
            return $this->badRequest($throwable->getMessage());
        }

        $purchaseOrder->load([
            'purchaseItems' => fn ($b) => $b->where('status', '!=', 'declined'),
            'purchaseItems.requestItems' => fn ($b) => $b
                ->with(['request.employee'])
                ->where('status', '!=', 'declined'),
            'purchaseItems.itemDetail.item',
            'supplier',
            'preparedBy',
        ]);

        return $this->ok('Purchase order updated successfully.', $purchaseOrder);
    }

    public function destroy(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        // Only a draft order can be voided. Once it has been submitted it must
        // go through the review flow (declined) instead of being removed.
        if ($purchaseOrder->status !== 'draft') {
            return $this->badRequest('Only draft purchase orders can be voided.');
        }

        try {
            DB::transaction(function () use ($purchaseOrder) {
                // Snapshot the connected request items before the lines (and
                // their pivot rows) are removed.
                $requestItems = $purchaseOrder->purchaseItems
                    ->flatMap(fn ($purchaseItem) => $purchaseItem->requestItems)
                    ->unique('id');

                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    $purchaseItem->delete();
                }

                // Put each connected request item back in line with the
                // allocations that remain after the voided order is gone.
                foreach ($requestItems as $requestItem) {
                    $this->syncRequestItemStatus($requestItem);
                }

                // Recompute the parent request status from its items.
                foreach ($requestItems->pluck('request_id')->unique() as $requestId) {
                    $request = Request::find($requestId);

                    if ($request) {
                        app(UpdateRequestStatus::class)->execute($request);
                    }
                }

                $purchaseOrder->delete();
            });
        } catch (Throwable $throwable) {
            Log::error('Failed to void purchase order', [
                'message' => $throwable->getMessage(),
                'purchase_order_id' => $purchaseOrder->id,
            ]);

            return $this->internalServerError('Something went wrong while voiding the purchase order.');
        }

        return $this->ok('Purchase order voided successfully.');
    }

    public function decline(string $id, DeclinePORequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    $purchaseItem->update([
                        'status' => 'declined',
                        'declined_reason' => $data['reason'],
                    ]);
                    foreach ($purchaseItem->requestItems as $requestItem) {
                        if ($requestItem->status === 'approved') {
                            $requestItem->update([
                                'status' => 'declined',
                                'declined_reason' => $data['reason'],
                            ]);
                        }
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($poItem) => $poItem->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    app(UpdateRequestStatus::class)->execute($req);
                }

                $purchaseOrder->update([
                    'declined_by' => Auth::user()->employee->id,
                    'status' => 'declined',
                    'declined_reason' => $data['reason'],
                ]);

                // Declining the order declines the disbursement that pays for it.
                app(SyncPurchaseOrderDisbursement::class)->decline($purchaseOrder, $data['reason']);
            });
        } catch (Throwable $throwable) {
            return $this->dump($throwable->getMessage());
        }

        return $this->ok('Purchase order declined.');
    }

    public function approve(string $id, ApprovePORequest $request): JsonResponse
    {
        $data = $request->validated();
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with(['purchaseItems', 'purchaseItems.requestItems'])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'pending') {
            return $this->badRequest('Purchase order is not in pending status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data) {
                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    if ($purchaseItem->status === 'pending') {
                        $purchaseItem->update([
                            'status' => 'approved',
                        ]);
                    }
                }

                $requestIds = $purchaseOrder->purchaseItems->flatMap(fn ($pI) => $pI->requestItems->pluck('request_id'))->unique();

                foreach ($requestIds as $requestId) {
                    $req = Request::findOrFail($requestId);

                    if ($req->requestItems()->where('status', 'pending')->doesntExist()) {
                        $req->update(['status' => 'approved']);
                    }
                }

                $alreadyPaid = (float) $purchaseOrder->paymentPurchases()->sum('amount_paid');

                $purchaseOrder->update([
                    'approved_by' => Auth::user()->employee->id,
                    'status' => 'approved',
                    'approved_at' => now(),
                    'remarks' => $data['remarks'] ?? null,
                    // Approval opens the order for payment; what can actually be
                    // paid is still capped by the recorded deliveries.
                    'remaining_balance' => max(0, (float) $purchaseOrder->total - $alreadyPaid),
                ]);

                // Approving the order approves the disbursement that pays for it.
                app(SyncPurchaseOrderDisbursement::class)->approve($purchaseOrder);
            });
        } catch (Throwable $throwable) {
            return $this->dump($throwable->getMessage());
        }

        return $this->ok('Purchase order approved successfully.');
    }

    /**
     * Close a purchase-order line early (short fulfilment).
     *
     * The delivered quantity is attributed to the requestors through the
     * `purchase_request_items` pivot; the original request allocations are left
     * intact so the request history stays truthful. The involved request items
     * reach a terminal state (so they leave the request pool) and their
     * requestors are notified to file a fresh request for any shortfall.
     */
    public function cancelRemaining(CancelRemainingRequest $request, string $id, int $itemId): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.requestItems.itemDetail.item',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        $purchaseItem = $purchaseOrder->purchaseItems->firstWhere('id', $itemId);

        if (! $purchaseItem) {
            return $this->notFound('Purchase item not found');
        }

        if (! in_array($purchaseItem->status, ['approved', 'partially_delivered'], true)) {
            return $this->badRequest('Only approved or partially delivered items can be closed short.');
        }

        if ($purchaseItem->fulfillment_status !== null) {
            return $this->badRequest('This purchase item has already been closed.');
        }

        $data = $request->validated();

        /** @var array<int, float> $attributions */
        $attributions = collect($data['items'] ?? [])
            ->mapWithKeys(fn ($row) => [(int) $row['request_item_id'] => (float) $row['quantity_received']])
            ->all();

        $ordered = (float) $purchaseItem->quantity;
        $delivered = (float) $purchaseItem->number_of_deliveries;

        $requestItems = $purchaseItem->requestItems;
        $linkedIds = $requestItems->pluck('id')->map(fn ($value) => (int) $value)->all();

        foreach (array_keys($attributions) as $requestItemId) {
            if (! in_array($requestItemId, $linkedIds, true)) {
                return $this->unprocessableEntity([
                    'errors' => ['items' => ['One of the request items does not belong to this purchase item.']],
                ]);
            }
        }

        if (array_sum($attributions) > $delivered + 1e-9) {
            return $this->unprocessableEntity([
                'errors' => ['items' => [
                    'The distributed quantity cannot exceed the delivered quantity of '
                        .rtrim(rtrim(number_format($delivered, 2), '0'), '.').'.',
                ]],
            ]);
        }

        // Fully-received lines settle as `complete`; anything less is left
        // `cancelled_remaining` (the shortfall returns to the request pool).
        $fulfillment = $delivered + 1e-9 >= $ordered ? 'complete' : 'cancelled_remaining';

        $notification = app(PurchaseRequestNotification::class);

        try {
            DB::transaction(function () use (
                $purchaseOrder,
                $purchaseItem,
                $requestItems,
                $attributions,
                $delivered,
                $fulfillment,
                $notification
            ) {
                $affectedRequestIds = collect();

                foreach ($requestItems as $requestItem) {
                    $requested = (float) $requestItem->quantity;
                    $received = $delivered > 0 ? (float) ($attributions[$requestItem->id] ?? 0.0) : 0.0;
                    $received = max(0, min($received, $requested));

                    // Record how much this allocation actually supplied.
                    $purchaseItem->requestItems()->updateExistingPivot($requestItem->id, [
                        'quantity_received' => $received,
                    ]);

                    // Notify the requestor first, then release the shortfall back
                    // to the pool. Fully supplied lines settle as `completed`;
                    // anything less goes back to `pending` so it can be
                    // re-requested.
                    $notification->notifyShortFulfilled($requestItem, $received);

                    $requestItem->update([
                        'status' => $received + 1e-9 >= $requested ? 'completed' : 'pending',
                    ]);

                    $affectedRequestIds->push($requestItem->request_id);
                }

                $purchaseItem->update(['fulfillment_status' => $fulfillment]);

                // A line no longer expects a delivery once it has been settled:
                // either it was received in full (`complete`) or the shortfall
                // was closed here (`cancelled_remaining`). Lines still sitting at
                // `approved`/`partially_delivered` without a fulfillment status
                // may yet receive stock, so the order stays open for them.
                $nothingLeftToDeliver = $purchaseOrder->purchaseItems->every(function ($item) {
                    if (in_array($item->fulfillment_status, ['complete', 'cancelled_remaining'], true)) {
                        return true;
                    }

                    // Fully-delivered lines that predate fulfillment tracking.
                    return in_array($item->status, ['delivered', 'completed'], true);
                });

                // Nothing more is expected, so settle the order. Stock was already
                // added as each delivery was recorded, so we do not touch inventory
                // here - doing so would double count the received units.

                if ($nothingLeftToDeliver && in_array($purchaseOrder->status, ['approved', 'partially_delivered'], true)) {
                    $alreadyPaid = (float) $purchaseOrder->paymentPurchases()->sum('amount_paid');
                    $initialRemaining = max(0, (float) $purchaseOrder->total - $alreadyPaid);

                    $purchaseOrder->update([
                        'status' => 'completed',
                        'completed_at' => now(),
                        'remaining_balance' => $initialRemaining,
                    ]);
                }

                Request::with('requestItems')
                    ->whereIn('id', $affectedRequestIds->filter()->unique()->values())
                    ->get()
                    ->each(fn (Request $affected) => app(UpdateRequestStatus::class)->execute($affected));
            });
        } catch (Throwable $e) {
            Log::error('Failed to close purchase item short', [
                'message' => $e->getMessage(),
                'purchase_order_id' => $id,
                'purchase_item_id' => $itemId,
            ]);

            return $this->internalServerError('Failed to close the purchase item.');
        }

        $purchaseOrder->refresh()->load([
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.itemDetail.item',
        ]);

        $message = 'Purchase item closed.';
        if ($purchaseOrder->status === 'completed') {
            $message = 'Purchase item closed and purchase order marked as completed.';
        }

        return $this->ok($message, $purchaseOrder);
    }

    /**
     * Cancel a whole purchase order that has not been delivered against yet.
     *
     * Every line is closed short (nothing was received), so all connected
     * request items return to the request pool (their full requested quantity
     * becomes orderable again) and their requestors are notified. Admins are
     * alerted that the order was cancelled. The custodian's reason is stored on
     * the order (`cancel_reason`) and shown in its details.
     */
    public function cancel(string $id, CancelPORequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.itemDetail.item',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if (! in_array($purchaseOrder->status, ['pending', 'approved'], true)) {
            return $this->badRequest('Only pending or approved purchase orders can be cancelled.');
        }

        // A purchase order can only be cancelled while nothing has been delivered.
        if ($purchaseOrder->deliveries()->exists()) {
            return $this->badRequest('This purchase order cannot be cancelled because a delivery has already been made.');
        }

        $notification = app(PurchaseRequestNotification::class);

        try {
            DB::transaction(function () use ($purchaseOrder, $notification, $data) {
                $updateRequestStatus = app(UpdateRequestStatus::class);
                $affectedRequestIds = collect();

                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    foreach ($purchaseItem->requestItems as $requestItem) {
                        // Nothing was received on this order, so release its
                        // allocation (the whole requested quantity returns to
                        // the request pool).
                        $purchaseItem->requestItems()->updateExistingPivot($requestItem->id, [
                            'quantity_received' => 0,
                        ]);

                        // Request items already settled elsewhere (delivered) or
                        // declined stay terminal - only reopen open lines.
                        if (! in_array($requestItem->status, ['pending', 'approved'], true)) {
                            continue;
                        }

                        $notification->notifyShortFulfilled($requestItem, 0.0);

                        $requestItem->update(['status' => 'pending']);

                        $affectedRequestIds->push($requestItem->request_id);
                    }

                    $purchaseItem->update(['fulfillment_status' => 'cancelled_remaining']);
                }

                // Flipping the status also fires the admin cancellation notice.
                $purchaseOrder->update([
                    'status' => 'cancelled',
                    'cancel_reason' => $data['cancel_reason'],
                ]);

                // The order no longer needs its cash - reject any still-pending
                // disbursement raised to pay for it.
                app(SyncPurchaseOrderDisbursement::class)->decline(
                    $purchaseOrder,
                    "Cancelled with purchase order {$purchaseOrder->po_number}."
                );

                Request::with('requestItems')
                    ->whereIn('id', $affectedRequestIds->filter()->unique()->values())
                    ->get()
                    ->each(fn (Request $req) => $updateRequestStatus->execute($req));
            });
        } catch (Throwable $e) {
            Log::error('Failed to cancel purchase order', [
                'message' => $e->getMessage(),
                'purchase_order_id' => $id,
            ]);

            return $this->internalServerError('Failed to cancel the purchase order.');
        }

        $purchaseOrder->refresh()->load([
            'purchaseItems.requestItems.request.employee',
            'purchaseItems.itemDetail.item',
            'supplier',
        ]);

        return $this->ok('Purchase order cancelled.', $purchaseOrder);
    }

    public function markAsCompleted(string $id, MarkPOAsCompleteRequest $request): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.itemDetail',
            'purchaseItems.requestItems',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'approved') {
            return $this->badRequest('Purchase order is not in approved status');
        }

        try {
            DB::transaction(function () use ($purchaseOrder) {
                $updateRequestStatus = app(UpdateRequestStatus::class);

                foreach ($purchaseOrder->purchaseItems as $purchaseItem) {
                    $itemDetail = $purchaseItem->itemDetail;

                    foreach ($purchaseItem->requestItems as $requestItem) {
                        $requestItem->update(['status' => 'completed']);
                    }

                    if ($itemDetail) {
                        $quantity = (float) $purchaseItem->quantity;

                        app(UpdateStock::class)->execute(
                            itemDetail: $itemDetail,
                            stockChange: $quantity,
                            logType: ItemInventoryLogType::Purchase->value,
                            purchaseOrder: $purchaseOrder,
                            note: "Received via {$purchaseOrder->po_number}",
                        );
                    }

                    $purchaseItem->update(['status' => 'completed']);
                }

                $purchaseOrder->refresh();

                $requestIds = $purchaseOrder->purchaseItems
                    ->flatMap(fn ($pi) => $pi->requestItems->pluck('request_id'))
                    ->unique()
                    ->values();

                Request::with('requestItems')
                    ->whereIn('id', $requestIds)
                    ->get()
                    ->each(fn ($req) => $updateRequestStatus->execute($req));

                $alreadyPaid = (float) $purchaseOrder->paymentPurchases()->sum('amount_paid');
                $initialRemaining = max(0, (float) $purchaseOrder->total - $alreadyPaid);

                $purchaseOrder->update([
                    'status' => 'completed',
                    'completed_at' => now(),
                    'remaining_balance' => $initialRemaining,
                ]);
            });
        } catch (Throwable $e) {
            Log::error('Mark as completed failed', [
                'po_id' => $id,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return $this->internalServerError(
                'Failed to mark purchase order as completed. Please try again.'
            );
        }

        $purchaseOrder->refresh();
        $purchaseOrder->load([
            'purchaseItems.requestItems' => fn ($b) => $b->with(['request.employee']),
            'purchaseItems.itemDetail.item',
            'supplier',
            'preparedBy',
            'approvedBy',
        ]);

        return $this->ok(
            'Purchase order marked as completed successfully.',
            $purchaseOrder
        );
    }

    public function viewReceipt(string $id)
    {
        $purchaseOrder = PurchaseOrder::findOrFail($id);

        if (! Auth::user()->hasRoleName(RoleName::Admin->value) && ! Auth::user()->hasRoleName(RoleName::PropertyCustodian->value)) {
            return $this->unauthorized();
        }

        $path = $purchaseOrder->receipt;

        if (! $path || ! Storage::disk('local')->exists($path)) {
            return $this->notFound('Receipt not found');
        }

        return response()->file(Storage::disk('local')->path($path));
    }

    public function downloadPdf(string $id)
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase order ID');
        }

        $purchaseOrder = PurchaseOrder::with([
            'purchaseItems.itemDetail.item',
            'preparedBy',
            'approvedBy',
            'supplier',
        ])->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if (! in_array($purchaseOrder->status, ['approved', 'partially_delivered', 'completed'], true)) {
            return $this->badRequest('Only approved purchase orders can be downloaded.');
        }

        $pdf = Pdf::loadView('pdfs.purchase-order', [
            'purchaseOrder' => $purchaseOrder,
        ])->setPaper('a4', 'portrait');

        return $pdf->download("{$purchaseOrder->po_number}.pdf");
    }

    public function bulkCreateIndex(HttpRequest $request): JsonResponse
    {
        $ids = $request->query('ids', '');

        if ($ids === '') {
            return $this->badRequest('No IDs provided');
        }

        $arrayIds = explode(',', $ids);

        foreach ($arrayIds as $id) {
            if (! Str::isUuid($id)) {
                return $this->badRequest('Invalid ID format');
            }
        }

        $requests = Request::with(['requestItems' => function ($builder) {
            $builder->where('status', 'pending');
        }, 'requestItems.itemDetail', 'requestItems.itemDetail.item'])->whereIn('id', $arrayIds)->get();
        // Only active suppliers may be picked when creating a purchase order.
        $suppliers = Supplier::with(['itemDetails', 'itemDetails.item'])
            ->where('status', 'active')
            ->get();

        $filteredRequest = $requests->filter(fn ($request) => $request->requestItems->isNotEmpty());

        return $this->ok('Data fetched successfully.', [
            'requests' => RequestResource::collection($filteredRequest),
            'suppliers' => SupplierResource::collection($suppliers),
        ]);
    }

    public function getApprovedPO(): JsonResponse
    {
        $po = PurchaseOrder::withCount('purchaseItems')->where('status', 'approved')->get();

        return $this->ok('Data fetched successfully.', $po);
    }

    public function getDraftPOs(HttpRequest $request): JsonResponse
    {
        $id = $request->query('id', '');

        if (empty($id) || ! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $purchaseOrders = PurchaseOrder::where('supplier_id', $id)->where('status', 'draft')->get();

        return $this->ok('Data fetched successfully.', $purchaseOrders);
    }

    public function createIndex(): JsonResponse
    {
        // Only active suppliers may be picked when creating a purchase order.
        $items = Item::with([
            'itemDetails',
            'itemDetails.suppliers' => fn ($query) => $query->where('suppliers.status', 'active'),
        ])->get();

        return $this->ok('Create PO data loaded.', $items);
    }

    public function restockIndex(): JsonResponse
    {
        // Regular inventory restocking never includes casket-type items;
        // those are handled by the dedicated casket restock endpoint.
        $items = Item::where('type', '!=', ItemType::Casket->value)
            ->whereHas('itemDetails', function ($query) {
                $query->whereColumn('stock', '<=', 'rop');
            })
            ->with([
                'itemDetails' => function ($query) {
                    $query->whereColumn('stock', '<=', 'rop');
                },
                'itemDetails.suppliers' => fn ($query) => $query->where('suppliers.status', 'active'),
            ])
            ->get();

        return $this->ok('Create PO data loaded.', $items);
    }

    public function casketRestockIndex(): JsonResponse
    {
        // Only casket-type items (created by linking a casket) are restocked here.
        // Restricting to is_purchasable caskets keeps the query cheap and excludes
        // manufactured caskets, which have no supplier.
        $items = Item::where('type', ItemType::Casket->value)
            ->whereHas('itemDetails', function ($query) {
                $query->whereColumn('stock', '<=', 'rop')
                    ->whereNotNull('casket_id')
                    ->whereHas('casket', function ($casketQuery) {
                        $casketQuery->where('is_purchasable', true);
                    });
            })
            ->with([
                'itemDetails' => function ($query) {
                    $query->whereColumn('stock', '<=', 'rop')->whereNotNull('casket_id');
                },
                'itemDetails.suppliers' => fn ($query) => $query->where('suppliers.status', 'active'),
            ])
            ->get();

        return $this->ok('Create PO data loaded.', $items);
    }

    public function markAsPending(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid ID format');
        }

        $purchaseOrder = PurchaseOrder::find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase Order not found');
        }

        $purchaseOrder->update([
            'status' => 'pending',
            'completed_at' => null,
        ]);

        // Submitting a draft order raises its linked cash disbursement.
        app(CreatePurchaseOrderDisbursement::class)->execute($purchaseOrder);

        return $this->ok('Purchase order marked as pending successfully.');
    }

    public function getStatusCount(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', '');

        $validStatus = ['pending', 'approved', 'draft', 'completed', 'declined', 'cancelled'];

        if (! in_array($status, $validStatus)) {
            return $this->badRequest('Invalid status.');
        }

        $poCount = PurchaseOrder::where('status', $status)->count();

        return $this->ok(strtoupper($status).' status fetched successfully.', $poCount);
    }

    /**
     * Re-derive a request item's status from the quantity actually allocated
     * to non-declined purchase order lines: `approved` once the full requested
     * quantity is covered, `pending` otherwise. Declined/completed items are
     * terminal decisions and are left untouched.
     */
    private function syncRequestItemStatus(RequestItem $requestItem): void
    {
        if (! in_array($requestItem->status, ['pending', 'approved'], true)) {
            return;
        }

        $orderedQuantity = (float) $requestItem->purchaseItems()
            ->where('purchase_items.status', '!=', 'declined')
            ->sum('purchase_request_items.quantity');

        $status = $orderedQuantity + 0.0001 >= (float) $requestItem->quantity
            ? 'approved'
            : 'pending';

        if ($requestItem->status !== $status) {
            $requestItem->update(['status' => $status]);
        }
    }

    // ------------------------------------------------------------------
    // Update trail
    // ------------------------------------------------------------------

    /**
     * The employee behind the signed-in user, when there is one.
     */
    private function updateActor(): ?Employee
    {
        return Auth::user()?->employee;
    }

    /**
     * Build the diff for an admin review edit of a purchase order.
     *
     * @param  array<string, mixed>  $data
     * @return array<int, array{field: string, label: string, from: ?string, to: ?string}>
     */
    private function purchaseOrderUpdateChanges(PurchaseOrder $purchaseOrder, array $data): array
    {
        $changes = [];

        $incoming = [
            'supplier_id' => $data['supplier_id'],
            'sub_total' => $data['sub_total'],
            'tax_percentage' => $data['tax_percentage'],
            'tax_amount' => $data['tax_amount'],
            'shipping_charge' => $data['shipping_charge'] ?? 0,
            'total' => (float) $data['sub_total']
                + (float) $data['tax_amount']
                + (float) ($data['shipping_charge'] ?? 0),
            'payment_method' => $data['payment_method'],
            'payment_terms' => $data['payment_terms'],
            'needed_at' => $data['needed_at'] ?? null,
        ];

        $newSupplierName = Supplier::find($data['supplier_id'])?->name;

        $poFields = [
            'supplier_id' => ['label' => 'Supplier', 'format' => 'text'],
            'sub_total' => ['label' => 'Subtotal', 'format' => 'money'],
            'tax_percentage' => ['label' => 'Tax Percentage', 'format' => 'percent'],
            'tax_amount' => ['label' => 'Tax Amount', 'format' => 'money'],
            'shipping_charge' => ['label' => 'Shipping Charge', 'format' => 'money'],
            'total' => ['label' => 'Total', 'format' => 'money'],
            'payment_method' => ['label' => 'Payment Method', 'format' => 'payment_method'],
            'payment_terms' => ['label' => 'Payment Terms', 'format' => 'payment_terms'],
            'needed_at' => ['label' => 'Needed Date', 'format' => 'date'],
        ];

        foreach ($poFields as $field => $definition) {
            $from = $field === 'supplier_id'
                ? $purchaseOrder->supplier?->name
                : $this->formatUpdateValue($purchaseOrder->getAttribute($field), $definition['format']);

            $to = $field === 'supplier_id'
                ? $newSupplierName
                : $this->formatUpdateValue($incoming[$field], $definition['format']);

            if ($from === $to) {
                continue;
            }

            $changes[] = [
                'field' => $field,
                'label' => $definition['label'],
                'from' => $from,
                'to' => $to,
            ];
        }

        $existingItems = $purchaseOrder->purchaseItems->keyBy('id');
        $incomingIds = collect($data['purchase_items'])->pluck('id')->all();

        // Items the admin removed from the order.
        foreach ($purchaseOrder->purchaseItems as $item) {
            if (in_array($item->id, $incomingIds, true)) {
                continue;
            }

            $changes[] = [
                'field' => "item.{$item->id}.removed",
                'label' => $this->purchaseItemName($item).' — Item',
                'from' => 'Included',
                'to' => 'Removed',
            ];
        }

        // Items the admin edited or declined during the review.
        foreach ($data['purchase_items'] as $row) {
            /** @var PurchaseItem|null $item */
            $item = $existingItems->get($row['id']);

            if (! $item) {
                continue;
            }

            $itemName = $this->purchaseItemName($item);

            if ((string) $row['item_detail_id'] !== (string) $item->item_detail_id) {
                $changes[] = [
                    'field' => "item.{$item->id}.item_detail_id",
                    'label' => 'Item',
                    'from' => $item->itemDetail?->item?->name ?? '—',
                    'to' => ItemDetail::with('item')->find($row['item_detail_id'])?->item?->name ?? '—',
                ];
            }

            $itemFields = [
                'quantity' => ['label' => 'Quantity', 'format' => 'quantity'],
                'unit_price' => ['label' => 'Unit Price', 'format' => 'money'],
                'total' => ['label' => 'Total', 'format' => 'money'],
            ];

            foreach ($itemFields as $field => $definition) {
                $from = $this->formatUpdateValue($item->getAttribute($field), $definition['format']);
                $to = $this->formatUpdateValue($row[$field] ?? null, $definition['format']);

                if ($from === $to) {
                    continue;
                }

                $changes[] = [
                    'field' => "item.{$item->id}.{$field}",
                    'label' => $itemName.' — '.$definition['label'],
                    'from' => $from,
                    'to' => $to,
                ];
            }

            // Per-request quantity allocations the admin adjusted.
            $incomingRequestItemIds = collect($row['request_items'] ?? [])
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            foreach ($item->requestItems as $requestItem) {
                if (in_array($requestItem->id, $incomingRequestItemIds, true)) {
                    continue;
                }

                $requestNumber = $requestItem->request?->request_number;

                $changes[] = [
                    'field' => "item.{$item->id}.request_item.{$requestItem->id}",
                    'label' => $itemName.' — '.($requestNumber ? $requestNumber.' Qty' : 'Request Qty'),
                    'from' => $this->formatUpdateValue($requestItem->pivot?->quantity, 'quantity'),
                    'to' => 'Removed',
                ];
            }

            foreach ($row['request_items'] ?? [] as $requestItemRow) {
                $requestItem = $item->requestItems->firstWhere('id', (int) $requestItemRow['id']);

                if (! $requestItem) {
                    continue;
                }

                $from = $this->formatUpdateValue($requestItem->pivot?->quantity, 'quantity');
                $to = $this->formatUpdateValue($requestItemRow['quantity'] ?? null, 'quantity');

                if ($from === $to) {
                    continue;
                }

                $requestNumber = $requestItem->request?->request_number;

                $changes[] = [
                    'field' => "item.{$item->id}.request_item.{$requestItem->id}",
                    'label' => $itemName.' — '.($requestNumber ? $requestNumber.' Qty' : 'Request Qty'),
                    'from' => $from,
                    'to' => $to,
                ];
            }
        }

        return $changes;
    }

    private function purchaseItemName(PurchaseItem $item): string
    {
        return $item->itemDetail?->item?->name ?? 'Item';
    }

    /**
     * Render a raw column value the way it reads in the timeline.
     */
    private function formatUpdateValue(mixed $value, string $format = 'text'): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if ($format === 'date') {
            try {
                return Carbon::parse((string) $value)->format('M j, Y');
            } catch (Throwable) {
                return (string) $value;
            }
        }

        return match ($format) {
            'money' => '₱'.number_format((float) $value, 2),
            'percent' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.').'%',
            'quantity' => rtrim(rtrim(number_format((float) $value, 2), '0'), '.'),
            'payment_method' => match ((string) $value) {
                'cash' => 'Cash',
                'cheque' => 'Cheque',
                'bank_transfer' => 'Bank Transfer',
                'online' => 'Online Payment',
                default => (string) $value,
            },
            'payment_terms' => match ((string) $value) {
                'on_purchase' => 'Pay on Purchase',
                'net_15' => 'Net 15',
                default => (string) $value,
            },
            default => (string) $value,
        };
    }
}
