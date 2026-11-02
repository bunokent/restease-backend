<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputeCreditOrderTotals;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreatePaymentBatchRequest;
use App\Http\Requests\Purchasing\UpdatePaymentBatchRequest;
use App\Models\PaymentBatch;
use App\Models\PurchaseOrder;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class PaymentBatchController extends ApiController
{
    public function index(HttpRequest $request): JsonResponse
    {
        $status = $request->query('status', 'all');
        $search = $request->query('search', '');

        $query = PaymentBatch::with('supplier')->withCount('purchaseOrders');

        if ($status !== 'all' && ! empty($status)) {
            $query->where('status', $status);
        }

        if (! empty($search)) {
            $term = strtolower($search);
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(cycle_code) LIKE ?', [$term.'%'])
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->whereRaw('LOWER(name) LIKE ?', [$term.'%']));
            });
        }

        $batches = $query->latest('created_at')->paginate(8);

        // ── Stats ─────────────────────────────────────────────────────────
        $stats = [
            'total' => PaymentBatch::count(),
            'open' => PaymentBatch::where('status', 'open')->count(),
            'closed' => PaymentBatch::where('status', 'closed')->count(),
            'paid' => PaymentBatch::where('status', 'paid')->count(),
            'total_remaining' => (float) PaymentBatch::sum('remaining_balance'),
            // Credit orders that are not yet part of any batch.
            'unbatched_credit_orders' => PurchaseOrder::where('payment_terms', 'credit')
                ->whereNull('payment_cycle_id')
                ->count(),
        ];
        // ──────────────────────────────────────────────────────────────────

        return $this->ok('Payment batches fetched successfully.', [
            ...$batches->toArray(),
            'stats' => $stats,
        ]);
    }

    public function unbatched(HttpRequest $request): JsonResponse
    {
        $search = $request->query('search', '');

        $query = PurchaseOrder::with('supplier')
            ->where('payment_terms', 'credit')
            ->whereNull('payment_cycle_id');

        if (! empty($search)) {
            $term = strtolower($search).'%';
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(po_number) LIKE ?', [$term])
                    ->orWhereHas('supplier', fn ($supplier) => $supplier->whereRaw('LOWER(name) LIKE ?', [$term]));
            });
        }

        $orders = $query->latest('created_at')->paginate(8);

        return $this->ok('Unbatched credit orders fetched successfully.', [
            ...$orders->toArray(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment batch ID');
        }

        $batch = PaymentBatch::with([
            'supplier',
            'purchaseOrders' => fn ($query) => $query->orderByDesc('created_at'),
            'paymentPurchases' => fn ($query) => $query->orderByDesc('paid_at'),
            'paymentPurchases.recordedBy',
        ])
            ->withCount('purchaseOrders')
            ->find($id);

        if (! $batch) {
            return $this->notFound('Payment batch not found');
        }

        return $this->ok('Payment batch fetched successfully.', $batch);
    }

    public function create(CreatePaymentBatchRequest $request): JsonResponse
    {
        $data = $request->validated();

        $startDate = Carbon::parse($data['start_date'])->format('Y-m-d');
        $endDate = Carbon::parse($data['end_date'])->format('Y-m-d');

        try {
            $batch = DB::transaction(function () use ($data, $startDate, $endDate) {
                $batch = PaymentBatch::create([
                    'supplier_id' => $data['supplier_id'],
                    'code' => $this->generateBatchCode($data['supplier_id'], $startDate),
                    'start_date' => $startDate,
                    'end_date' => $endDate,
                    'cutoff_time' => $data['cutoff_time'] ?? '12:00:00',
                    'total' => 0,
                    'remaining_balance' => 0,
                    'status' => 'open',
                    'created_at' => now(),
                ]);

                // Pull in matching credit orders and roll up the totals.
                $this->syncPurchaseOrders($batch);

                return $batch;
            });

            $batch->refresh();
            $batch->load('supplier');

            return $this->created('Payment batch created successfully.', $batch);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [$exception->getField() => [$exception->getErrorMessage()]],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to create payment batch', [
                'message' => $throwable->getMessage(),
                'payload' => $data,
            ]);

            return $this->internalServerError('Something went wrong while creating the payment batch.');
        }
    }

    public function update(UpdatePaymentBatchRequest $request, string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment batch ID');
        }

        $batch = PaymentBatch::find($id);

        if (! $batch) {
            return $this->notFound('Payment batch not found');
        }

        if ($batch->status !== 'open') {
            return $this->badRequest('Only open payment batches can be edited.');
        }

        $data = $request->validated();

        try {
            DB::transaction(function () use ($batch, $data) {
                $batch->update([
                    'start_date' => Carbon::parse($data['start_date'])->format('Y-m-d'),
                    'end_date' => Carbon::parse($data['end_date'])->format('Y-m-d'),
                    'cutoff_time' => $data['cutoff_time'] ?? $batch->cutoff_time,
                ]);

                // Re-evaluate which credit orders fall within the new window.
                $this->syncPurchaseOrders($batch);
            });

            $batch->refresh();
            $batch->load([
                'supplier',
                'purchaseOrders' => fn ($query) => $query->orderByDesc('created_at'),
            ]);
            $batch->loadCount('purchaseOrders');

            return $this->ok('Payment batch updated successfully.', $batch);
        } catch (CustomValidationException $exception) {
            return $this->unprocessableEntity([
                'errors' => [$exception->getField() => [$exception->getErrorMessage()]],
            ]);
        } catch (Throwable $throwable) {
            Log::error('Failed to update payment batch', [
                'message' => $throwable->getMessage(),
                'payload' => $data,
            ]);

            return $this->internalServerError('Something went wrong while updating the payment batch.');
        }
    }

    public function markAsClosed(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment batch ID');
        }

        $batch = PaymentBatch::find($id);

        if (! $batch) {
            return $this->notFound('Payment batch not found');
        }

        if ($batch->status !== 'open') {
            return $this->badRequest('Only open payment batches can be closed.');
        }

        $batch->update(['status' => 'closed']);

        $batch->refresh();
        $batch->load([
            'supplier',
            'purchaseOrders' => fn ($query) => $query->orderByDesc('created_at'),
        ]);
        $batch->loadCount('purchaseOrders');

        return $this->ok('Payment batch marked as closed.', $batch);
    }

    /**
     * Attach unassigned credit orders that fall within the batch window,
     * detach those that no longer match, then recompute the totals.
     */
    private function syncPurchaseOrders(PaymentBatch $batch): void
    {
        $startDate = $batch->start_date->toDateString();
        $endDate = $batch->end_date->toDateString();

        // Detach orders that no longer belong in this window.
        PurchaseOrder::where('payment_cycle_id', $batch->id)
            ->where(function ($query) use ($startDate, $endDate) {
                $query->where('payment_terms', '!=', 'credit')
                    ->orWhereDate('created_at', '<', $startDate)
                    ->orWhereDate('created_at', '>', $endDate);
            })
            ->update(['payment_cycle_id' => null]);

        // Attach newly matching, unassigned credit orders.
        $matching = PurchaseOrder::where('supplier_id', $batch->supplier_id)
            ->where('payment_terms', 'credit')
            ->whereNull('payment_cycle_id')
            ->whereDate('created_at', '>=', $startDate)
            ->whereDate('created_at', '<=', $endDate)
            ->pluck('id');

        if ($matching->isNotEmpty()) {
            PurchaseOrder::whereIn('id', $matching)
                ->update(['payment_cycle_id' => $batch->id]);
        }

        $attached = PurchaseOrder::where('payment_cycle_id', $batch->id)->get();

        // Credit orders are billed for what was actually received, so re-price
        // each one from its delivered quantity before rolling the totals up.
        $recompute = app(RecomputeCreditOrderTotals::class);

        foreach ($attached as $order) {
            $recompute->execute($order);
        }

        $attached = PurchaseOrder::where('payment_cycle_id', $batch->id)->get();

        $batch->update([
            'total' => $attached->sum('total'),
            'remaining_balance' => $attached->sum('remaining_balance'),
        ]);
    }

    /**
     * Build a unique code like BAT-2026-KDLSKF.
     */
    private function generateBatchCode(string $supplierId, string $startDate): string
    {
        $year = Carbon::parse($startDate)->format('Y');

        do {
            $code = 'BAT-'.$year.'-'.Str::upper(Str::random(6));
        } while (
            PaymentBatch::where('supplier_id', $supplierId)
                ->where('cycle_code', $code)
                ->exists()
        );

        return $code;
    }
}
