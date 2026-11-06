<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputePaymentBatchTotals;
use App\Exceptions\CustomValidationException;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\CreatePaymentBatchRequest;
use App\Http\Requests\Purchasing\UpdatePaymentBatchRequest;
use App\Models\Invoice;
use App\Models\PaymentBatch;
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

        $query = PaymentBatch::with('supplier')->withCount('invoices');

        if ($status !== 'all' && ! empty($status)) {
            $query->where('status', $status);
        }

        if (! empty($search)) {
            $term = strtolower($search);
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(code) LIKE ?', [$term.'%'])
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
            // Invoices that are not yet part of any batch.
            'unbatched_invoices' => Invoice::whereNull('payment_batch_id')->count(),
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

        $query = Invoice::with([
            'delivery.purchaseOrder',
            'purchaseOrder.supplier',
        ])->whereNull('payment_batch_id');

        if (! empty($search)) {
            $term = strtolower($search).'%';
            $query->where(function ($inner) use ($term) {
                $inner->whereRaw('LOWER(invoice_number) LIKE ?', [$term])
                    ->orWhereHas('purchaseOrder.supplier', fn ($supplier) => $supplier->whereRaw('LOWER(name) LIKE ?', [$term]))
                    ->orWhereHas('purchaseOrder', fn ($po) => $po->whereRaw('LOWER(po_number) LIKE ?', [$term]));
            });
        }

        $invoices = $query->latest('created_at')->paginate(8);

        return $this->ok('Unbatched invoices fetched successfully.', [
            ...$invoices->toArray(),
        ]);
    }

    public function show(string $id): JsonResponse
    {
        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid payment batch ID');
        }

        $batch = PaymentBatch::with([
            'supplier',
            'invoices' => fn ($query) => $query->orderByDesc('created_at'),
            'invoices.delivery.purchaseOrder',
            'paymentPurchases' => fn ($query) => $query->orderByDesc('paid_at'),
            'paymentPurchases.recordedBy',
        ])
            ->withCount('invoices')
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
                    // Billing terms captured at creation; the accrual cursor
                    // starts on the due date.
                    'due_date' => Carbon::parse($data['due_date'])->toDateString(),
                    'late_rate_percent' => round((float) $data['late_rate_percent'], 2),
                    'late_interest_date' => Carbon::parse($data['due_date'])->toDateString(),
                    'late_interest_amount' => 0,
                    'created_at' => now(),
                ]);

                // Pull in matching net_15 invoices and roll up the totals.
                $this->syncInvoices($batch);

                return $batch;
            });

            $batch->refresh();
            $batch->load('supplier');
            $batch->loadCount('invoices');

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

        $endDate = Carbon::parse($data['end_date'])->format('Y-m-d');

        // Terms may be revised alongside the period. Fall back to the current
        // values when they are not supplied.
        $dueDate = ! empty($data['due_date'])
            ? Carbon::parse($data['due_date'])->format('Y-m-d')
            : $batch->due_date?->format('Y-m-d');

        $rate = array_key_exists('late_rate_percent', $data) && $data['late_rate_percent'] !== null
            ? round((float) $data['late_rate_percent'], 2)
            : $batch->late_rate_percent;

        $attributes = [
            'start_date' => Carbon::parse($data['start_date'])->format('Y-m-d'),
            'end_date' => $endDate,
            'cutoff_time' => $data['cutoff_time'] ?? $batch->cutoff_time,
            'due_date' => $dueDate,
            'late_rate_percent' => $rate,
        ];

        // Move the accrual cursor with the new due date while nothing has been
        // charged yet; once interest has started we leave it alone.
        if ($dueDate && ! $batch->late_interest_applied_at) {
            $attributes['late_interest_date'] = $dueDate;
        }

        try {
            DB::transaction(function () use ($batch, $attributes) {
                $batch->update($attributes);

                // Re-evaluate which net_15 invoices fall within the new window.
                $this->syncInvoices($batch);
            });

            $batch->refresh();
            $batch->load([
                'supplier',
                'invoices' => fn ($query) => $query->orderByDesc('created_at'),
                'invoices.delivery.purchaseOrder',
            ]);
            $batch->loadCount('invoices');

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
            'invoices' => fn ($query) => $query->orderByDesc('created_at'),
            'invoices.delivery.purchaseOrder',
        ]);
        $batch->loadCount('invoices');

        return $this->ok('Payment batch marked as closed.', $batch);
    }

    /**
     * Attach unassigned net_15 invoices that were issued within the batch
     * window, detach those that no longer match, then recompute the totals.
     *
     * The supplier is resolved through the purchase order instead of being
     * duplicated on the invoice, and the window is based on when the invoice
     * was issued (created_at) — not when the goods were delivered.
     */
    private function syncInvoices(PaymentBatch $batch): void
    {
        $start = Carbon::parse($batch->start_date->toDateString())->startOfDay();
        $end = Carbon::parse(
            $batch->end_date->toDateString().' '.($batch->cutoff_time ?: '23:59:59')
        );

        // Invoices of other suppliers never belong here.
        Invoice::where('payment_batch_id', $batch->id)
            ->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', '!=', $batch->supplier_id))
            ->update(['payment_batch_id' => null]);

        // Detach invoices issued outside the batch window.
        Invoice::where('payment_batch_id', $batch->id)
            ->where(function ($query) use ($start, $end) {
                $query->where('created_at', '<', $start)
                    ->orWhere('created_at', '>', $end);
            })
            ->update(['payment_batch_id' => null]);

        // Attach this supplier's unbatched, unpaid invoices issued inside the window.
        $matching = Invoice::query()
            ->whereNull('payment_batch_id')
            ->where('payment_status', '!=', 'paid')
            ->whereBetween('created_at', [$start, $end])
            ->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', $batch->supplier_id))
            ->pluck('id');

        if ($matching->isNotEmpty()) {
            Invoice::whereIn('id', $matching)->update(['payment_batch_id' => $batch->id]);
        }

        app(RecomputePaymentBatchTotals::class)->execute($batch);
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
                ->where('code', $code)
                ->exists()
        );

        return $code;
    }
}
