<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One row of the wake schedule board.
 *
 * The board intentionally reads from `funeral_cases` (the single source of
 * truth for scheduling) and flattens the six board columns:
 * Date | Name | Address | Internment | Service | Contact person.
 */
class WakeScheduleResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $profile = $this->deceasedProfile;
        $client = $profile?->client;
        $clientName = $client ? trim($client->f_name.' '.$client->l_name) : null;

        return [
            'id' => $this->id,
            'case_number' => $this->case_number,

            // Date the wake/case was filed. Kept separate from the
            // internment date because the board shows both.
            'date' => $this->created_at
                ? Carbon::parse($this->created_at)->toDateTimeString()
                : null,

            'name' => $profile
                ? trim($profile->f_name.' '.$profile->l_name)
                : null,

            'address' => $client?->address ?: $this->address,

            'internment_date' => $this->interment_date,
            'internment_time' => $this->interment_time
                ? Carbon::parse($this->interment_time)->format('h:i A')
                : null,
            'internment_place' => $this->interment_place,

            'service' => $this->whenLoaded('clientPackage', fn () => $this->clientPackage?->servicePackage?->name),

            'contact_person' => $profile?->informant_name ?: $clientName,
            'contact_number' => $profile?->phone_number ?: $client?->contact_number,

            'status' => $this->status,
        ];
    }
}
