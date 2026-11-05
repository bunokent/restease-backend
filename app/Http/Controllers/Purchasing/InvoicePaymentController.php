<?php

namespace App\Http\Controllers\Purchasing;

use App\Actions\RecomputePaymentBatchTotals;
use App\Actions\RecomputePurchaseOrderCreditTotals;
use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordInvoicePaymentRequest;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\PaymentBatch;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class InvoicePaymentController extends ApiController
{
    /**
     * Record a payment against a credit invoice.
     */
    public function store(RecordInvoicePaymentRequest $request, string $invoiceId): JsonResponse
    {
        if (! Str::isUuid($invoiceId)) {
            return $this->badRequest('Invalid invoice ID');
        }

        $invoice = Invoice::find($invoiceId);

        if (! $invoice) {
            return $this->notFound('Invoice not found');
        }

        if ($invoice->payment_status === 'paid') {
            return $this->badRequest('Cannot record payment on an already paid invoice.');
        }

        $data = $request->validated();

        $amountPaid = (float) $data['amount_paid'];

        // Validate payment doesn't exceed what's due
        if ($amountPaid > (float) $invoice->remaining_balance) {
            return $this->badRequest('Payment amount exceeds the remaining balance.');
        }

        $receiptPath = null;
        $receiptUrl = null;
        $receiptFileName = null;

        if ($request->hasFile('receipt_file')) {
            $receiptPath = $request->file('receipt_file')->store('invoice_receipts', 'public');
            $receiptUrl = Storage::disk('public')->url($receiptPath);
            $receiptFileName = $request->file('receipt_file')->getClientOriginalName();
        }

        try {
            DB::transaction(function () use ($invoice, $data, $amountPaid, $receiptPath, $receiptUrl, $receiptFileName) {
                InvoicePayment::create([
                    'invoice_id' => $invoice->id,
                    'recorded_by' => Auth::user()->employee?->id,
                    'amount_paid' => $amountPaid,
                    'reference_number' => $data['reference_number'] ?? null,
                    'receipt_file' => $receiptPath,
                    'receipt_url' => $receiptUrl,
                    'receipt_file_name' => $receiptFileName,
                    'notes' => $data['notes'] ?? null,
                    'paid_at' => $data['paid_at'],
                ]);

                // Update the invoice's remaining balance and status
                $newRemaining = max(0, (float) $invoice->remaining_balance - $amountPaid);

                $invoice->update([
                    'remaining_balance' => $newRemaining,
                    'payment_status' => $newRemaining <= 0 ? 'paid' : 'ongoing',
                    'paid_at' => $newRemaining <= 0 ? now() : $invoice->paid_at,
                ]);

                // Recompute batch totals
                if ($invoice->payment_batch_id) {
                    $batch = PaymentBatch::find($invoice->payment_batch_id);
                    if ($batch) {
                        app(RecomputePaymentBatchTotals::class)->execute($batch);
                    }
                }

                // Recompute purchase order totals
                if ($invoice->purchaseOrder) {
                    app(RecomputePurchaseOrderCreditTotals::class)->execute($invoice->purchaseOrder);
                }
            });

            $invoice->load(['delivery.purchaseOrder.supplier', 'paymentBatch']);

            return $this->created('Payment recorded successfully.', $invoice);
        } catch (Throwable $e) {
            if ($receiptPath) {
                Storage::disk('public')->delete($receiptPath);
            }

            Log::error('Failed to record invoice payment', [
                'invoice_id' => $invoiceId,
                'message' => $e->getMessage(),
            ]);

            return $this->internalServerError('Failed to record the payment.');
        }
    }

    /**
     * Get all payments recorded against an invoice.
     */
    public function index(string $invoiceId): JsonResponse
    {
        if (! Str::isUuid($invoiceId)) {
            return $this->badRequest('Invalid invoice ID');
        }

        $invoice = Invoice::find($invoiceId);

        if (! $invoice) {
            return $this->notFound('Invoice not found');
        }

        $payments = InvoicePayment::where('invoice_id', $invoiceId)
            ->with('recordedBy')
            ->orderBy('created_at', 'desc')
            ->get();

        return $this->ok('Payments retrieved successfully.', $payments);
    }
}
