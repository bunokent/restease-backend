<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SupplierResource extends JsonResource
{
    public function baseFields(): array
    {
        $fields = [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'contact_person' => $this->contact_person,
            'contact_number' => $this->contact_number->formatNational(),
            'status' => $this->status,
            'address' => $this->address,
            'since' => $this->since,
        ];

        if (isset($this->item_details_count)) {
            $fields['total_items'] = $this->item_details_count;
        }

        return $fields;
    }

    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return $this->baseFields();
    }
}
