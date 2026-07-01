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
            'sex' => ucfirst($this->sex),
            'dob' => Carbon::parse($this->dob)->format('F j, Y'),
            'address' => ucfirst($this->address),
            'contact_number' => phone($this->contact_number, 'PH')->formatNational(),
            'civil_status' => ucfirst($this->civil_status),
            'status' => ucfirst($this->status),

            'packages' => $this->whenLoaded('clientPackageDetails', function () {
                return $this->clientPackageDetails->map(function ($detail) {
                    return [
                        'id' => $detail->id,
                        'mode_of_payment' => ucfirst(str_replace('_', ' ', $detail->mode_of_payment)),
                        'start_date' => Carbon::parse($detail->start_date)->format('F j, Y'),
                        'end_date' => Carbon::parse($detail->end_date)->format('F j, Y'),

                        'package' => [
                            'id' => $detail->clientPackage->id,
                            'quantity' => $detail->clientPackage->quantity,
                            'status' => ucfirst($detail->clientPackage->status),

                            'service_package' => [
                                'id' => $detail->clientPackage->servicePackage->id,
                                'name' => $detail->clientPackage->servicePackage->name,
                                'description' => $detail->clientPackage->servicePackage->description,
                                'price' => $detail->clientPackage->servicePackage->price,
                            ],
                        ],

                        'beneficiaries' => $detail->beneficiaries->map(function ($beneficiary) {
                            return [
                                'id' => $beneficiary->id,
                                'name' => $beneficiary->name,
                                'birthdate' => Carbon::parse($beneficiary->beneficiary_birthdate)
                                    ->format('F j, Y'),
                                'relationship' => ucfirst($beneficiary->beneficiary_relationship),
                            ];
                        }),
                    ];
                });
            }),
        ];
    }
}
