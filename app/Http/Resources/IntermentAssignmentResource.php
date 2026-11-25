<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class IntermentAssignmentResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'funeral_case_id' => $this->funeral_case_id,
            'case_number' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase->case_number),
            // `whenLoaded()` checks relations on this model only, so gate on
            // `funeralCase` (eager loaded by driverIndex) rather than the
            // dot-notated nested relation.
            'deceased_name' => $this->whenLoaded('funeralCase', function () {
                $deceased = $this->funeralCase->deceasedProfile;

                return $deceased
                    ? trim((string) $deceased->f_name.' '.(string) $deceased->l_name)
                    : null;
            }),
            'interment_date' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase->interment_date),
            'interment_time' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase->interment_time),
            'interment_place' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase->interment_place),
            'interment_type' => $this->whenLoaded('funeralCase', fn () => $this->funeralCase->interment_type),
            'chapel' => $this->whenLoaded('funeralCase', function () {
                return $this->funeralCase->chapel ? [
                    'name' => $this->funeralCase->chapel->name,
                    'code' => $this->funeralCase->chapel->code,
                ] : null;
            }),

            'driver' => $this->whenLoaded('driver', function () {
                return [
                    'id' => $this->driver->id,
                    'name' => trim($this->driver->f_name.' '.$this->driver->l_name),
                    'contact_number' => $this->driver->contact_number,
                ];
            }),

            'vehicle' => $this->whenLoaded('vehicle', function () {
                return [
                    'id' => $this->vehicle->id,
                    'name' => $this->vehicle->name,
                    'type' => $this->vehicle->type,
                    'plate_number' => $this->vehicle->plate_number,
                    'status' => $this->vehicle->status,
                ];
            }),

            'assigned_by' => $this->whenLoaded('assignedBy', function () {
                return [
                    'id' => $this->assignedBy->id,
                    'name' => trim($this->assignedBy->f_name.' '.$this->assignedBy->l_name),
                ];
            }),

            'confirmed_by' => $this->whenLoaded('confirmedBy', function () {
                return [
                    'id' => $this->confirmedBy->id,
                    'name' => trim($this->confirmedBy->f_name.' '.$this->confirmedBy->l_name),
                ];
            }),

            'status' => $this->status,

            'assigned_at' => $this->assigned_at
                ? Carbon::parse($this->assigned_at)->toDateTimeString()
                : null,
            'picked_up_at' => $this->picked_up_at
                ? Carbon::parse($this->picked_up_at)->toDateTimeString()
                : null,
            'in_transit_at' => $this->in_transit_at
                ? Carbon::parse($this->in_transit_at)->toDateTimeString()
                : null,
            'completed_at' => $this->completed_at
                ? Carbon::parse($this->completed_at)->toDateTimeString()
                : null,

            'completion_notes' => $this->completion_notes,
            'completion_photo_path' => $this->completion_photo_path,
            'completion_photo_url' => $this->completion_photo_path
                ? Storage::disk('public')->url($this->completion_photo_path)
                : null,
            'failure_reason' => $this->failure_reason,

            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}
