<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PreRegistrationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $isVisitor = $this->applicant_type === 'visitor';

        return [
            'id' => $this->id,
            'applicant_type' => $this->applicant_type,
            'applicant_name' => $isVisitor
                ? trim($this->f_name.' '.($this->m_name ? $this->m_name.' ' : '').$this->l_name)
                : ($this->relationLoaded('client') && $this->client
                    ? trim($this->client->f_name.' '.$this->client->l_name)
                    : null),
            'client_id' => $this->client_id,
            'service_package_id' => $this->service_package_id,
            'payment_frequency' => $this->payment_frequency,
            'installment_term' => $this->installment_term,
            'status' => $this->status,
            'remarks' => $this->remarks,
            'rejection_reason' => $this->rejection_reason,
            'cancellation_reason' => $this->cancellation_reason,
            'reviewed_at' => $this->reviewed_at ? Carbon::parse($this->reviewed_at)->format('F j, Y h:i A') : null,
            'cancelled_at' => $this->cancelled_at ? Carbon::parse($this->cancelled_at)->format('F j, Y h:i A') : null,
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),

            // Visitor details — null for client pre-orders.
            'f_name' => $this->f_name,
            'l_name' => $this->l_name,
            'm_name' => $this->m_name,
            'sex' => $this->sex,
            'dob' => $this->dob ? Carbon::parse($this->dob)->format('F j, Y') : null,
            'address' => $this->address,
            'contact_number' => $this->contact_number,
            'email' => $this->email,
            'civil_status' => $this->civil_status,

            'beneficiary' => $this->when($this->beneficiary_name, fn () => [
                'name' => $this->beneficiary_name,
                'beneficiary_birthdate' => $this->beneficiary_birthdate,
                'beneficiary_relationship' => $this->beneficiary_relationship,
            ]),

            // Relationships
            'service_package' => $this->whenLoaded('servicePackage', fn () => new ServicePackageResource($this->servicePackage)),
            'client' => $this->whenLoaded('client', fn () => new ClientResource($this->client)),
            'client_package' => $this->whenLoaded('clientPackage', fn () => new ClientPackageResource($this->clientPackage)),

            // The invoice paid when this pre-registration was approved. Exposed
            // separately so the review dialog can show the recorded payment
            // method details without digging through the whole package tree.
            'initial_payment' => $this->whenLoaded('clientPackage', function () {
                if (! $this->clientPackage
                    || ! $this->clientPackage->relationLoaded('clientPackageDetails')) {
                    return null;
                }

                $detail = $this->clientPackage->clientPackageDetails->first();
                if (! $detail || ! $detail->relationLoaded('paymentInvoices')) {
                    return null;
                }

                $invoice = $detail->paymentInvoices->firstWhere('status', 'paid')
                    ?? $detail->paymentInvoices->first();

                return $invoice ? new PaymentInvoiceResource($invoice) : null;
            }),
        ];
    }
}
