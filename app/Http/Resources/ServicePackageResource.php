<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServicePackageResource extends JsonResource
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
            'casket_id' => $this->casket_id,
            'includes_cremation' => (bool) $this->includes_cremation,
            'name' => ucwords($this->name),
            'description' => ucfirst($this->description),
            'status' => $this->status,
            'available_payment_frequencies' => $this->available_payment_frequencies,
            //            'available_payment_frequencies' => json_decode($this->available_payment_frequencies, true), try ra dward
            'price' => number_format($this->price, 2),
            'base_price' => number_format($this->base_price, 2),
            'created_at' => $this->created_at ? Carbon::parse($this->created_at)->format('F j, Y h:i A') : null,

            // Relationships
            'casket' => $this->whenLoaded('casket'),
            'inclusions' => $this->whenLoaded('inclusions', function () {
                return InclusionResource::collection($this->inclusions);
            }),
            'inclusions_count' => $this->whenCounted('inclusions'),
        ];
    }
}
