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
            'price' => (float) $this->price,
            'base_price' => (float) $this->base_price,
            'discount' => (float) $this->discount,
            'one_time_payment_discount' => $this->one_time_payment_discount !== null ? (float) $this->one_time_payment_discount : null,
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
