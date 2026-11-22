<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientPackageDetailResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'installment_term' => $this->installment_term,
            'total_amount' => number_format($this->total_amount, 2),
            'payment_amount' => $this->payment_amount ? number_format($this->payment_amount, 2) : null,
            'payment_frequency' => $this->payment_frequency,
            'payment_status' => $this->payment_status,
            'service_status' => $this->service_status,

            // Reinstatement / overdue tracking
            'reinstatement_used' => $this->reinstatement_used,
            'consecutive_overdue_months' => $this->consecutive_overdue_months,
            'first_inactivation_date' => $this->first_inactivation_date ? Carbon::parse($this->first_inactivation_date)->format('F j, Y h:i A') : null,
            'reinstatement_date' => $this->reinstatement_date ? Carbon::parse($this->reinstatement_date)->format('F j, Y h:i A') : null,
            'lapse_date' => $this->lapse_date ? Carbon::parse($this->lapse_date)->format('F j, Y h:i A') : null,
            'lapse_reason' => $this->lapse_reason,

            // Dates
            'service_start_date' => $this->service_start_date ? Carbon::parse($this->service_start_date)->format('F j, Y') : null,
            'service_end_date' => $this->service_end_date ? Carbon::parse($this->service_end_date)->format('F j, Y') : null,
            'payment_start_date' => Carbon::parse($this->payment_start_date)->format('F j, Y'),
            'payment_end_date' => Carbon::parse($this->payment_end_date)->format('F j, Y'),
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),

            // Calculated fields
            'remaining_balance' => $this->calculateRemainingBalance(),
            'total_paid' => $this->calculateTotalPaid(),
            'payment_progress' => $this->calculatePaymentProgress(),

            // Relationships
            'client_package' => new ClientPackageResource(
                $this->whenLoaded('clientPackage', function () {
                    return $this->clientPackage->load('servicePackage.inclusions');
                })
            ),
            'beneficiary' => new BeneficiaryResource(
                $this->whenLoaded('beneficiary', function () {
                    return $this->beneficiary;
                })
            ),
            'payment_invoices' => PaymentInvoiceResource::collection(
                $this->whenLoaded('paymentInvoices')
            ),
            'consolidated_payment_invoices' => ConsolidatedPaymentInvoiceResource::collection(
                $this->whenLoaded('consolidatedPaymentInvoices')
            ),
        ];
    }

    /**
     * Calculate remaining balance.
     */
    private function calculateRemainingBalance(): float
    {
        $totalPaid = $this->paymentInvoices ? $this->paymentInvoices->sum('amount_paid') : 0;

        return max(0, $this->total_amount - $totalPaid);
    }

    /**
     * Calculate total paid amount.
     */
    private function calculateTotalPaid(): float
    {
        return $this->paymentInvoices ? $this->paymentInvoices->sum('amount_paid') : 0;
    }

    /**
     * Calculate payment progress percentage.
     */
    private function calculatePaymentProgress(): float
    {
        if ($this->total_amount == 0) {
            return 0;
        }
        $totalPaid = $this->calculateTotalPaid();

        return round(($totalPaid / $this->total_amount) * 100, 2);
    }
}
