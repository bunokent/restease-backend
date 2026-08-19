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
            'mode_of_payment' => ucfirst(str_replace('_', ' ', $this->mode_of_payment)),
            'start_date' => Carbon::parse($this->start_date)->format('F j, Y'),
            'end_date' => Carbon::parse($this->end_date)->format('F j, Y'),
            'client_package' => new ClientPackageResource(
                $this->whenLoaded('clientPackage', function () {
                    return $this->clientPackage->load('servicePackage.inclusions');
                })
            ),
            'beneficiaries' => BeneficiaryResource::collection(
                $this->whenLoaded('beneficiaries')
            ),
        ];
    }
}
