<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConsolidatedPaymentInvoiceResource extends JsonResource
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
            'inv_number' => $this->inv_number,
            'installment_count' => $this->installment_count,
            'installment_numbers' => $this->whenLoaded(
                'paymentInvoices',
                fn () => $this->paymentInvoices->pluck('installment_number')->values()
            ),
            'amount_paid' => number_format((float) $this->amount_paid, 2),
            'payment_method' => $this->payment_method,
            'reference_number' => $this->reference_number,
            'notes' => $this->notes,
            'paid_at' => $this->paid_at
                ? Carbon::parse($this->paid_at)->format('F j, Y h:i A')
                : null,
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),

            'payment_invoices' => $this->whenLoaded(
                'paymentInvoices',
                fn () => PaymentInvoiceResource::collection($this->paymentInvoices)
            ),
        ];
    }
}
