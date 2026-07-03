<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaymentInvoiceResource extends JsonResource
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
            'client_package_id' => $this->client_package_id,
            'inv_number' => $this->inv_number,
            'inv_date' => date_format(Carbon::parse($this->inv_date), 'F j, Y'),
            'due_date' => date_format(Carbon::parse($this->due_date), 'F j, Y'),
            'status' => $this->status,
            'sub_total' => $this->sub_total,
            'tax_amount' => $this->tax_amount,
            'total_amount' => $this->total_amount,
            'payment_method' => $this->payment_method,
        ];
    }
}
