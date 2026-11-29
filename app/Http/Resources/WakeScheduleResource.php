<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * One row of the wake schedule board.
 *
 * The board intentionally reads from `funeral_cases` (the single source of
 * truth for scheduling) and flattens the board columns:
 * Date (wake start date) | Name | Address | Interment | Contact person.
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

            'date' => $this->wake_start_date
                ? Carbon::parse($this->wake_start_date)->toDateString()
                : ($this->created_at
                    ? Carbon::parse($this->created_at)->toDateTimeString()
                    : null),

            'name' => $profile
                ? trim($profile->f_name.' '.$profile->l_name)
                : null,

            // A wake held in a chapel uses the chapel's address as its
            // location; otherwise the case's own address stands.
            'address' => $this->chapel?->address ?? $this->address,
            'chapel' => $this->chapel
                ? [
                    'id' => $this->chapel->id,
                    'name' => ucwords($this->chapel->name),
                    'address' => ucfirst($this->chapel->address),
                ]
                : null,

            'internment_type' => $this->interment_type,
            'internment_date' => $this->interment_date,
            'internment_time' => $this->interment_time
                ? Carbon::parse($this->interment_time)->format('h:i A')
                : null,
            'internment_place' => $this->interment_place,

            'service' => $this->whenLoaded('clientPackage', fn () => $this->clientPackage?->servicePackage?->name),

            'contact_person' => $profile?->informant_name ?: $clientName,
            'contact_number' => $profile?->phone_number ?: $client?->contact_number,

            'status' => $this->status,

            // Interment assignment (driver + vehicle), if any.
            'interment_assignment' => $this->whenLoaded('intermentAssignment', function () {
                $assignment = $this->intermentAssignment;
                if (! $assignment) {
                    return null;
                }

                return [
                    'id' => $assignment->id,
                    'status' => $assignment->status,
                    'driver' => $assignment->driver
                        ? [
                            'id' => $assignment->driver->id,
                            'name' => trim($assignment->driver->f_name.' '.$assignment->driver->l_name),
                        ]
                        : null,
                    'vehicle' => $assignment->vehicle
                        ? [
                            'id' => $assignment->vehicle->id,
                            'name' => $assignment->vehicle->name,
                            'type' => $assignment->vehicle->type,
                            'plate_number' => $assignment->vehicle->plate_number,
                        ]
                        : null,
                    'picked_up_at' => $assignment->picked_up_at
                        ? Carbon::parse($assignment->picked_up_at)->toDateTimeString()
                        : null,
                    'completed_at' => $assignment->completed_at
                        ? Carbon::parse($assignment->completed_at)->toDateTimeString()
                        : null,
                    'completion_photo_path' => $assignment->completion_photo_path,
                    'completion_photo_url' => $assignment->completion_photo_path
                        ? Storage::disk('public')->url($assignment->completion_photo_path)
                        : null,
                ];
            }),
        ];
    }
}
