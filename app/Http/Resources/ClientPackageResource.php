<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientPackageResource extends JsonResource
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
            'package_no' => $this->package_no,
            'client_id' => $this->client_id,
            'casket_id' => $this->casket_id,
            'includes_cremation' => (bool) $this->includes_cremation,
            'quantity' => $this->quantity,
            'status' => $this->status,
            'created_at' => Carbon::parse($this->created_at)->format('F j, Y h:i A'),

            // Relationships
            'casket' => $this->whenLoaded('casket'),
            'service_package' => new ServicePackageResource(
                $this->whenLoaded('servicePackage')
            ),
            'details' => ClientPackageDetailResource::collection(
                $this->whenLoaded('clientPackageDetails')
            ),
        ];
    }
}
