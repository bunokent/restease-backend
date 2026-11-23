<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\PaymentInvoice;
use App\Models\ServicePackage;
use Carbon\Carbon;
use Illuminate\Support\Str;

/**
 * Creates the sold package, its payment terms, optional beneficiary and the
 * full invoice schedule. Callers then record the initial payment through
 * ProcessClientPackagePayment (one month for monthly, full price for one-time).
 *
 * Callers are responsible for wrapping this in a DB transaction.
 */
class CreateClientPackage
{
    /**
     * @param  array{service_package_id: int, payment_frequency: string, installment_term?: int|null}  $terms
     * @param  array{name: string, beneficiary_birthdate: string, beneficiary_relationship: string}|null  $beneficiary
     */
    public function execute(Client $client, array $terms, ?array $beneficiary = null): ClientPackage
    {
        /** @var ServicePackage $servicePackage */
        $servicePackage = ServicePackage::findOrFail($terms['service_package_id']);

        $clientPackage = ClientPackage::create([
            'client_id' => $client->id,
            'service_package_id' => $servicePackage->id,
            'includes_cremation' => $servicePackage->includes_cremation,
            'quantity' => 1,
            'status' => 'active',
        ]);

        $frequency = $terms['payment_frequency'];
        $installmentTerm = $terms['installment_term'] ?? null;
        // Apply the one-time payment special discount when paying in full.
        $totalAmount = $servicePackage->effectivePrice($frequency);
        $paymentStartDate = now()->toDateString();

        $detail = ClientPackageDetail::create([
            'client_package_id' => $clientPackage->id,
            'installment_term' => $frequency === 'monthly' ? $installmentTerm : null,
            'total_amount' => $totalAmount,
            'payment_amount' => $this->amountPerPayment($totalAmount, $frequency, $installmentTerm),
            'payment_frequency' => $frequency,
            'payment_status' => 'pending',
            'service_status' => 'pending',
            'payment_start_date' => $paymentStartDate,
            'payment_end_date' => $this->paymentEndDate($paymentStartDate, $frequency, $installmentTerm),
        ]);

        if ($beneficiary !== null) {
            Beneficiary::create([
                'client_package_detail_id' => $detail->id,
                'name' => $beneficiary['name'],
                'beneficiary_birthdate' => $beneficiary['beneficiary_birthdate'],
                'beneficiary_relationship' => $beneficiary['beneficiary_relationship'],
            ]);
        }

        $this->generateInvoices($detail, $totalAmount, $frequency, $installmentTerm);

        return $clientPackage->load([
            'servicePackage',
            'clientPackageDetails.beneficiary',
            'clientPackageDetails.paymentInvoices',
        ]);
    }

    private function installments(string $frequency, ?int $term): int
    {
        return $frequency === 'monthly' ? max(1, (int) $term) * 12 : 1;
    }

    private function amountPerPayment(float $total, string $frequency, ?int $term): float
    {
        return round($total / $this->installments($frequency, $term), 2);
    }

    private function paymentEndDate(string $startDate, string $frequency, ?int $term): string
    {
        if ($frequency !== 'monthly') {
            return $startDate;
        }

        return Carbon::parse($startDate)->addMonths($this->installments($frequency, $term))->toDateString();
    }

    private function generateInvoices(
        ClientPackageDetail $detail,
        float $total,
        string $frequency,
        ?int $term
    ): void {
        $count = $this->installments($frequency, $term);
        $perInvoice = round($total / $count, 2);
        $startDate = Carbon::parse($detail->payment_start_date);
        $allocated = 0.0;

        for ($i = 1; $i <= $count; $i++) {
            $isLast = $i === $count;
            $due = $isLast ? round($total - $allocated, 2) : $perInvoice;
            $allocated += $due;

            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => 'INV-'.now()->format('Ymd').'-'.strtoupper(Str::random(6)),
                'installment_number' => $i,
                'amount_due' => $due,
                'amount_paid' => 0,
                'status' => 'pending',
                'payment_method' => 'cash',
                'notes' => $frequency === 'one_time_payment'
                    ? 'Full payment — one-time.'
                    : "Installment {$i} of {$count} — due ".$startDate->copy()->addMonths($i - 1)->toDateString(),
            ]);
        }
    }
}
