<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\AccrueBatchMonthlyInterest;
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
            'pending' => PaymentBatch::where('status', 'pending')->count(),
            'partially_paid' => PaymentBatch::where('status', 'partially_paid')->count(),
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

        $invoices = $query->latest('issued_at')->paginate(8);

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
            'invoices' => fn ($query) => $query->orderByDesc('issued_at'),
            'invoices.delivery.purchaseOrder',
            // Lets each invoice derive its "batched"/"payment_in_progress" status.
            'invoices.paymentBatch',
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
                    'total' => 0,
                    'remaining_balance' => 0,
                    'status' => 'pending',
                    // Billing terms captured at creation. Late interest is
                    // optional, so the terms stay null when the custodian did
                    // not opt in. The accrual cursor stays empty until the
                    // first monthly charge, which lands on the interest start
                    // date.
                    'interest_start_date' => isset($data['interest_start_date'])
                        ? Carbon::parse($data['interest_start_date'])->toDateString()
                        : null,
                    'late_rate_percent' => isset($data['late_rate_percent'])
                        ? round((float) $data['late_rate_percent'], 2)
                        : null,
                    'late_interest_date' => null,
                    'late_interest_amount' => 0,
                    'created_at' => now(),
                ]);

                // Pull in matching net_15 invoices and roll up the totals.
                $this->syncInvoices($batch);

                // A batch with nothing to settle is meaningless — refuse it so
                // the custodian picks a window that actually has invoices.
                if ($batch->invoices()->doesntExist()) {
                    throw new CustomValidationException(
                        'end_date',
                        'This supplier does not have an invoice on that date.'
                    );
                }

                // The interest start date may already be in the past (the
                // period ended earlier), so apply every month of interest that
                // has come due since it started.
                app(AccrueBatchMonthlyInterest::class)->execute($batch, Carbon::today());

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

        if ($batch->status === 'paid') {
            return $this->badRequest('Fully paid payment batches can no longer be edited.');
        }

        $data = $request->validated();

        $endDate = Carbon::parse($data['end_date'])->format('Y-m-d');

        // Only the period is editable; the interest start date and rate are
        // locked when the batch is created.
        $attributes = [
            'start_date' => Carbon::parse($data['start_date'])->format('Y-m-d'),
            'end_date' => $endDate,
        ];

        try {
            DB::transaction(function () use ($batch, $attributes) {
                $batch->update($attributes);

                // Re-evaluate which net_15 invoices fall within the new window.
                $this->syncInvoices($batch);
            });

            $batch->refresh();
            $batch->load([
                'supplier',
                'invoices' => fn ($query) => $query->orderByDesc('issued_at'),
                'invoices.delivery.purchaseOrder',
                // Lets each invoice derive its "batched"/"payment_in_progress" status.
                'invoices.paymentBatch',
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

    /**
     * Attach unassigned net_15 invoices that were issued within the batch
     * window, detach those that no longer match, then recompute the totals.
     *
     * The supplier is resolved through the purchase order instead of being
     * duplicated on the invoice, and the window is based on when the invoice
     * was issued (issued_at), which mirrors its delivery's delivered_at.
     */
    private function syncInvoices(PaymentBatch $batch): void
    {
        $start = Carbon::parse($batch->start_date->toDateString())->startOfDay();
        // The window closes at the end of the cutoff date; there is no cutoff time.
        $end = Carbon::parse($batch->end_date->toDateString())->endOfDay();

        // Invoices of other suppliers never belong here.
        Invoice::where('payment_batch_id', $batch->id)
            ->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', '!=', $batch->supplier_id))
            ->update(['payment_batch_id' => null]);

        // Detach invoices issued outside the batch window.
        Invoice::where('payment_batch_id', $batch->id)
            ->where(function ($query) use ($start, $end) {
                $query->where('issued_at', '<', $start)
                    ->orWhere('issued_at', '>', $end);
            })
            ->update(['payment_batch_id' => null]);

        // Attach this supplier's unbatched, unpaid invoices issued inside the window.
        $matching = Invoice::query()
            ->whereNull('payment_batch_id')
            ->where('payment_status', '!=', 'paid')
            ->whereBetween('issued_at', [$start, $end])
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
