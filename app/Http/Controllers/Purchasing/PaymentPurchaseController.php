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
        $status = $request->query('status', 'all');
        $search = $request->query('search', '');
        $year = $request->query('year', 'all');
        $month = $request->query('month', 'all');
        $paymentTerms = $request->query('payment_terms', 'all');

        $query = PurchaseOrder::with([
            'supplier',
            'paymentPurchases.recordedBy',
            'purchaseItems.itemDetail.item',
        ]);

        if ($status !== 'all') {
            $query->where('status', $status);
        } else {
            $query->whereIn('status', ['completed', 'paid']);
        }

        if ($paymentTerms !== 'all' && ! empty($paymentTerms)) {
            $query->where('payment_terms', $paymentTerms);
        }

        if (! empty($search)) {
            $query->whereRaw('LOWER(po_number) LIKE ?', [strtolower($search).'%']);
        }

        if ($year !== 'all' && ! empty($year)) {
            $query->whereYear('completed_at', $year);
        }

        if ($month !== 'all' && ! empty($month)) {
            $monthMap = [
                'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
                'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
                'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
            ];
            $monthNum = $monthMap[strtolower(trim($month))] ?? (is_numeric($month) ? (int) $month : null);
            if ($monthNum) {
                $query->whereMonth('completed_at', $monthNum);
            }
        }

        $purchaseOrders = $query->latest()->paginate(8);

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

        $statsScoped = function () use ($paymentTerms) {
            $builder = PurchaseOrder::query();

            if ($paymentTerms !== 'all' && ! empty($paymentTerms)) {
                $builder->where('payment_terms', $paymentTerms);
            }

            return $builder;
        };

        $stats = [
            'total' => $statsScoped()->count(),
            'completed' => $statsScoped()->where('status', 'completed')->count(),
            'paid' => $statsScoped()->where('status', 'paid')->count(),
            'total_remaining' => (float) $statsScoped()->where('status', 'completed')->sum('remaining_balance'),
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
