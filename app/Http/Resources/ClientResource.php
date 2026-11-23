<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientResource extends JsonResource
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
            'f_name' => ucwords($this->f_name),
            'l_name' => ucfirst($this->l_name),
            'm_name' => $this->m_name ? ucfirst($this->m_name) : null,
            'full_name' => trim($this->f_name.' '.($this->m_name ? $this->m_name.' ' : '').$this->l_name),
            'sex' => $this->sex,
            'dob' => Carbon::parse($this->dob)->format('F j, Y'),
            'age' => Carbon::parse($this->dob)->age,
            'address' => ucfirst($this->address),
            'contact_number' => $this->contact_number,
            'email' => $this->email,
            'civil_status' => $this->civil_status,
            'status' => $this->status,
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),

            // Relationships
            'packages' => ClientPackageResource::collection(
                $this->whenLoaded('clientPackages', function () {
                    return $this->clientPackages->load([
                        'casket',
                        'servicePackage.inclusions',
                        'servicePackage.casket',
                        'clientPackageDetails.beneficiary',
                        'clientPackageDetails.paymentInvoices' => fn ($query) => $query->orderBy('installment_number'),
                        'clientPackageDetails.consolidatedPaymentInvoices.paymentInvoices',
                    ]);
                })
            ),
        ];
    }
}
