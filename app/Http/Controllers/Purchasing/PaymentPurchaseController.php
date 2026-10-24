<?php

namespace App\Http\Controllers\Purchasing;

use App\Http\Controllers\ApiController;
use App\Http\Requests\Purchasing\RecordPurchasePaymentRequest;
use App\Models\PaymentPurchase;
use App\Models\PurchaseOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request as HttpRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class PaymentPurchaseController extends ApiController
{
    public function index(HttpRequest $request): JsonResponse
    {
        $paymentTerms = $request->query('payment_terms', 'on_purchase');
        if (! in_array($paymentTerms, ['on_purchase', 'credit'])) {
            $paymentTerms = 'on_purchase';
        }

        $status = $request->query('status', 'all');
        $search = $request->query('search', '');

        $query = PurchaseOrder::with([
            'supplier',
            'paymentPurchases.recordedBy',
            'purchaseItems.itemDetail.item',
        ])->where('payment_terms', $paymentTerms);

        if ($status !== 'all') {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['completed', 'paid', 'approved']);
        }

        if (! empty($search)) {
            $query->whereRaw('LOWER(po_number) LIKE ?', [strtolower($search).'%']);
        }

        $purchaseOrders = $query->latest()->paginate(10);

        foreach ($purchaseOrders as $po) {
            $paid = (float) $po->paymentPurchases->sum('amount_paid');
            if ((float) $po->remaining_balance <= 0 && (float) $po->total > 0 && $paid < (float) $po->total) {
                $expectedRemaining = max(0, (float) $po->total - $paid);
                if ($expectedRemaining > 0) {
                    $po->remaining_balance = $expectedRemaining;
                    $po->saveQuietly();
                }
            }
        }

        $stats = [
            'total' => PurchaseOrder::where('payment_terms', $paymentTerms)->count(),
            'completed' => PurchaseOrder::where('payment_terms', $paymentTerms)->where('status', 'completed')->count(),
            'paid' => PurchaseOrder::where('payment_terms', $paymentTerms)->where('status', 'paid')->count(),
            'total_remaining' => (float) PurchaseOrder::where('payment_terms', $paymentTerms)->sum('remaining_balance'),
        ];

        return $this->ok('Purchase payments fetched successfully.', [
            ...$purchaseOrders->toArray(),
            'stats' => $stats,
        ]);
    }

    public function store(RecordPurchasePaymentRequest $request, string $id): JsonResponse
    {
        $data = $request->validated();

        if (! Str::isUuid($id)) {
            return $this->badRequest('Invalid Purchase Order ID');
        }

        $purchaseOrder = PurchaseOrder::with('paymentPurchases')->find($id);

        if (! $purchaseOrder) {
            return $this->notFound('Purchase order not found');
        }

        if ($purchaseOrder->status !== 'completed') {
            return $this->badRequest('Payments can only be recorded for completed purchase orders.');
        }

        $paidSum = (float) $purchaseOrder->paymentPurchases->sum('amount_paid');
        $remainingBalance = (float) $purchaseOrder->remaining_balance;

        if ($remainingBalance <= 0 && (float) $purchaseOrder->total > 0) {
            $remainingBalance = max(0, (float) $purchaseOrder->total - $paidSum);
            $purchaseOrder->update(['remaining_balance' => $remainingBalance]);
        }

        $amountPaid = (float) $data['amount_paid'];

        if ($amountPaid > $remainingBalance) {
            return $this->badRequest('Amount paid cannot exceed remaining balance.');
        }

        try {
            DB::transaction(function () use ($purchaseOrder, $data, $amountPaid, $remainingBalance) {
                PaymentPurchase::create([
                    'purchase_order_id' => $purchaseOrder->id,
                    'amount_paid' => $amountPaid,
                    'payment_method' => $data['payment_method'],
                    'reference_number' => $data['reference_number'] ?? null,
                    'bank_name' => $data['bank_name'] ?? null,
                    'check_number' => $data['check_number'] ?? null,
                    'check_date' => $data['check_date'] ?? null,
                    'notes' => $data['notes'] ?? null,
                    'paid_at' => $data['paid_at'],
                    'recorded_by' => Auth::user()->employee->id ?? null,
                ]);

                $newRemaining = max(0, $remainingBalance - $amountPaid);
                $newStatus = $newRemaining <= 0 ? 'paid' : 'completed';

                $purchaseOrder->update([
                    'remaining_balance' => $newRemaining,
                    'status' => $newStatus,
                ]);
            });
        } catch (Throwable $e) {
            return $this->internalServerError('Failed to record payment: '.$e->getMessage());
        }

        $purchaseOrder->refresh();
        $purchaseOrder->load(['supplier', 'paymentPurchases.recordedBy', 'purchaseItems.itemDetail.item']);

        return $this->created('Payment recorded successfully.', $purchaseOrder);
    }
}
