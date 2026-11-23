<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Client;
use App\Models\ClientPackageDetail;
use App\Models\PaymentInvoice;

/**
 * Records the initial payment for a newly sold package.
 *
 * Monthly plans pay one installment; one-time plans pay the full amount.
 * Callers are responsible for wrapping this in a DB transaction.
 */
class ProcessClientPackagePayment
{
    /**
     * @param  array{payment_method?: string|null, account_name?: string|null, reference_number?: string|null, bank_name?: string|null, card_type?: string|null, check_number?: string|null, check_date?: string|null, notes?: string|null}  $payment
     * @return array{amount: float, invoices: array<int, PaymentInvoice>, remaining: float, applied_amounts: array<int, float>}
     */
    public function execute(ClientPackageDetail $detail, array $payment = []): array
    {
        $amount = $this->initialPaymentAmount($detail);

        if ($amount <= 0) {
            return [
                'amount' => 0.0,
                'invoices' => [],
                'remaining' => $amount,
                'applied_amounts' => [],
            ];
        }

        $result = $this->apply($detail, $amount, $payment);
        $this->updateStatus($detail);

        return array_merge(['amount' => $amount], $result);
    }

    /**
     * Apply a payment across a detail's outstanding invoices in schedule order.
     *
     * @param  array{payment_method?: string|null, account_name?: string|null, reference_number?: string|null, bank_name?: string|null, card_type?: string|null, check_number?: string|null, check_date?: string|null, notes?: string|null}  $payment
     * @return array{invoices: array<int, PaymentInvoice>, remaining: float, applied_amounts: array<int, float>}
     */
    public function apply(ClientPackageDetail $detail, float $amount, array $payment): array
    {
        $invoices = PaymentInvoice::where('client_package_detail_id', $detail->id)
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('installment_number')
            ->lockForUpdate()
            ->get();

        $remaining = $amount;
        $applied = [];
        $appliedAmounts = [];
        $paymentMethod = $this->paymentMethod($payment['payment_method'] ?? null);

        foreach ($invoices as $invoice) {
            if ($remaining <= 0) {
                break;
            }

            $stillDue = (float) $invoice->amount_due - (float) $invoice->amount_paid;
            if ($stillDue <= 0) {
                continue;
            }

            $apply = min($remaining, $stillDue);

            $invoice->amount_paid = (float) $invoice->amount_paid + $apply;
            $invoice->payment_method = $paymentMethod;

            // Cash has no method-specific details. For other methods only
            // overwrite when the caller supplied the key, so partial-payment
            // callers do not accidentally wipe previously recorded details.
            foreach ([
                'account_name',
                'reference_number',
                'bank_name',
                'card_type',
                'check_number',
                'check_date',
            ] as $field) {
                if ($paymentMethod === 'cash') {
                    $invoice->{$field} = null;
                } elseif (array_key_exists($field, $payment)) {
                    $invoice->{$field} = $payment[$field];
                }
            }

            $invoice->notes = $payment['notes'] ?? $invoice->notes;

            if ($invoice->amount_paid >= $invoice->amount_due) {
                $invoice->status = 'paid';
                $invoice->paid_at = now();
            }

            $invoice->save();
            $applied[] = $invoice;
            $appliedAmounts[$invoice->id] = round($apply, 2);
            $remaining -= $apply;
        }

        return [
            'invoices' => $applied,
            'remaining' => round($remaining, 2),
            'applied_amounts' => $appliedAmounts,
        ];
    }

    /**
     * Recalculate the detail's payment status and the parent package status.
     */
    public function updateStatus(ClientPackageDetail $detail): void
    {
        $totalPaid = $detail->paymentInvoices()->sum('amount_paid');
        $totalDue = $detail->total_amount;

        $detail->payment_status = match (true) {
            $totalPaid >= $totalDue => 'fully_paid',
            $totalPaid > 0 => 'partial',
            default => 'pending',
        };
        $detail->save();

        if ($detail->payment_status === 'fully_paid') {
            $package = $detail->clientPackage;

            if ($package && $package->status === 'active') {
                $package->status = 'ready_for_use';
                $package->save();

                $this->recalculateClientStatus($package->client_id);
            }
        }
    }

    /**
     * Active if at least one package is active or ready_for_use.
     */
    public function recalculateClientStatus(string $clientId): void
    {
        $client = Client::find($clientId);

        if (! $client) {
            return;
        }

        $packages = $client->clientPackages()->get();
        if ($packages->isEmpty()) {
            return;
        }

        $hasActive = $packages->contains(function ($package) {
            $status = strtolower($package->status ?? '');

            return $status === 'active' || $status === 'ready_for_use';
        });

        $newStatus = $hasActive ? 'active' : 'inactive';

        if ($client->status !== $newStatus) {
            $client->status = $newStatus;
            $client->save();
        }
    }

    /**
     * Full price for one-time payment, one month's installment for monthly.
     */
    private function initialPaymentAmount(ClientPackageDetail $detail): float
    {
        if ($detail->payment_frequency === 'one_time_payment') {
            return round((float) $detail->total_amount, 2);
        }

        return round((float) ($detail->payment_amount ?? $detail->total_amount), 2);
    }

    private function paymentMethod(?string $method): string
    {
        return match ($method) {
            'credit_card' => 'card',
            null, '' => 'cash',
            default => $method,
        };
    }
}
