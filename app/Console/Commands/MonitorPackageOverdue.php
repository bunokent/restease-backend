<?php

namespace App\Console\Commands;

use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\PaymentInvoice;
use Carbon\Carbon;
use Illuminate\Console\Command;

class MonitorPackageOverdue extends Command
{
    protected $signature = 'packages:monitor-overdue';

    protected $description = 'Check all client packages for overdue payments and update statuses based on consecutive months overdue. Inactivates after 3 consecutive months, lapses after 6 consecutive months or re-lapse after reinstatement.';

    public function handle(): int
    {
        $now = Carbon::now()->startOfDay();
        $today = $now->toDateString();

        $this->info("Starting overdue package monitoring as of {$today}...");

        // Eager load all details with their packages, clients, and unpaid invoices.
        $details = ClientPackageDetail::with([
            'clientPackage.client',
            'clientPackage.servicePackage',
            'paymentInvoices',
        ])
            ->where('payment_status', '!=', 'fully_paid')
            ->get();

        $inactivated = 0;
        $lapsed = 0;
        $reset = 0;
        $overdueFound = 0;

        foreach ($details as $detail) {
            $package = $detail->clientPackage;
            if (! $package) {
                continue;
            }

            // Skip packages that are already terminal (transferred, used, etc.)
            $status = strtolower($package->status ?? '');
            if (! in_array($status, ['active', 'inactive', 'ready_for_use'], true)) {
                continue;
            }

            // Derive the consecutive overdue month count from the actual
            // unpaid invoices that are past due — not by adding 1 each time
            // this command runs. Backdated/seeded data therefore takes effect
            // immediately instead of only after 3–6 manual runs.
            $overdueMonths = $this->countConsecutiveOverdueMonths($detail);
            $previousMonths = (int) ($detail->consecutive_overdue_months ?? 0);

            if ($overdueMonths > 0) {
                $overdueFound++;
            } elseif ($previousMonths > 0) {
                // All overdue invoices were settled — reset the counter.
                $reset++;
            }

            if ($overdueMonths !== $previousMonths) {
                $detail->consecutive_overdue_months = $overdueMonths;
                $detail->save();
            }

            $months = $overdueMonths;

            $reinstatementUsed = (bool) ($detail->reinstatement_used ?? false);

            // --- Status transitions ---

            // 6 consecutive months → always lapsed, regardless of reinstatement history.
            if ($months >= 6 && $status !== 'lapsed') {
                if ($this->lapsePackage($package, $detail, 'Reached 6 consecutive months overdue.')) {
                    $lapsed++;
                }

                continue;
            }

            // 3 consecutive months → inactive (first lapse) or lapsed (if reinstatement already used).
            if ($months >= 3) {
                if (! $reinstatementUsed) {
                    if ($this->inactivatePackage($package, $detail)) {
                        $inactivated++;
                    }
                } else {
                    if ($this->lapsePackage($package, $detail, 'Reinstated package became overdue again for 3 consecutive months.')) {
                        $lapsed++;
                    }
                }

                continue;
            }
        }

        // Recalculate client status for all affected clients.
        $this->recalculateClientStatuses($details);

        $this->info(
            "Overdue monitoring complete. Details with overdue: {$overdueFound}, Inactivated: {$inactivated}, Lapsed: {$lapsed}, Counters reset: {$reset}."
        );

        return self::SUCCESS;
    }

    /**
     * Count the consecutive unpaid invoices that are past their due date.
     * due_date is calculated (not stored), so we compute it in PHP using the
     * same logic as PaymentInvoiceResource::calculateDueDate().
     *
     * A paid/cancelled installment breaks the streak (the count resets), so a
     * client who settled everything and later missed 3 payments is counted as
     * 3 overdue months again — matching the "consecutive" requirement.
     */
    private function countConsecutiveOverdueMonths(ClientPackageDetail $detail): int
    {
        $today = Carbon::now()->startOfDay();

        $invoices = $detail->paymentInvoices->sortBy('installment_number')->values();

        $count = 0;

        foreach ($invoices as $invoice) {
            $isUnpaid = in_array($invoice->status, ['pending', 'overdue'], true);

            if (! $isUnpaid) {
                // A settled/cancelled installment breaks the consecutive streak.
                $count = 0;

                continue;
            }

            $dueDate = $this->calculateInvoiceDueDate($invoice, $detail);
            if (! $dueDate || $dueDate >= $today) {
                // Not yet past due — remaining installments are even further out.
                break;
            }

            $count++;
        }

        return $count;
    }

    /**
     * Calculate the due date for a payment invoice based on the detail's
     * payment schedule (mirrors PaymentInvoiceResource::calculateDueDate()).
     */
    private function calculateInvoiceDueDate(PaymentInvoice $invoice, ClientPackageDetail $detail): ?Carbon
    {
        $startDate = Carbon::parse($detail->payment_start_date);
        $mode = $detail->payment_frequency;
        $installmentNumber = $invoice->installment_number;

        $dueDate = match ($mode) {
            'monthly' => $startDate->copy()->addMonths($installmentNumber),
            'quarterly' => $startDate->copy()->addMonths($installmentNumber * 3),
            'annually' => $startDate->copy()->addYears($installmentNumber),
            'one_time_payment' => $startDate->copy(),
            default => $startDate->copy(),
        };

        return $dueDate->startOfDay();
    }

    /**
     * Inactivate a package (first time reaching 3 consecutive months overdue).
     */
    private function inactivatePackage(ClientPackage $package, ClientPackageDetail $detail): bool
    {
        if ($package->status === 'inactive') {
            return false;
        }

        $package->status = 'inactive';
        $package->save();

        if (! $detail->first_inactivation_date) {
            $detail->first_inactivation_date = now();
            $detail->save();
        }

        $this->line("  → Package {$package->package_no} set to INACTIVE (3 consecutive months overdue).");

        return true;
    }

    /**
     * Lapse a package permanently (6 months overdue, or re-lapse after reinstatement).
     */
    private function lapsePackage(ClientPackage $package, ClientPackageDetail $detail, string $reason): bool
    {
        if ($package->status === 'lapsed') {
            return false;
        }

        $package->status = 'lapsed';
        $package->save();

        $detail->lapse_date = now();
        $detail->lapse_reason = $reason;
        $detail->save();

        $this->line("  → Package {$package->package_no} set to LAPSED: {$reason}");

        return true;
    }

    /**
     * Recalculate the status of all clients affected by package status changes.
     * A client stays active if at least one package is active or ready_for_use.
     * A client becomes inactive only when all packages are inactive or lapsed.
     */
    private function recalculateClientStatuses($details): void
    {
        $clientIds = $details
            ->map(fn ($d) => $d->clientPackage?->client_id)
            ->filter()
            ->unique();

        foreach ($clientIds as $clientId) {
            $client = Client::find($clientId);
            if (! $client) {
                continue;
            }

            $packages = $client->clientPackages()->get();

            if ($packages->isEmpty()) {
                continue;
            }

            $hasActive = $packages->contains(function ($p) {
                $s = strtolower($p->status ?? '');

                return $s === 'active' || $s === 'ready_for_use';
            });

            $newStatus = $hasActive ? 'active' : 'inactive';

            if ($client->status !== $newStatus) {
                $client->status = $newStatus;
                $client->save();

                $this->line("  → Client {$client->f_name} {$client->l_name} set to {$newStatus}.");
            }
        }
    }
}
