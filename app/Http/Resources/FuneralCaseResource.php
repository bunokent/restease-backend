<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FuneralCaseResource extends JsonResource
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
            'created_at' => $this->created_at,
            'deceased_profile_id' => $this->deceased_profile_id,
            'body_retrieval_record_id' => $this->body_retrieval_record_id,
            'job_request_id' => $this->job_request_id,
            'case_number' => $this->case_number,
            'chapel_id' => $this->chapel_id,
            'wake_start_date' => $this->wake_start_date,
            'address' => $this->address,
            'interment_date' => $this->interment_date,
            'interment_time' => $this->interment_time
                ? Carbon::parse($this->interment_time)->format('h:i A')
                : null,
            'interment_place' => $this->interment_place,
            'interment_type' => $this->interment_type,
            'status' => $this->status,

            // relationship
            'deceased_profile' => $this->whenLoaded('deceasedProfile', fn () => new DeceasedProfileResource($this->deceasedProfile)),
            'body_retrieval_record' => $this->whenLoaded(
                'bodyRetrievalRecord',
                fn () => $this->bodyRetrievalRecord
                    ? new BodyRetrievalResource($this->bodyRetrievalRecord)
                    : null
            ),
            'client_package' => $this->whenLoaded(
                'clientPackage',
                fn () => new ClientPackageResource($this->clientPackage)
            ),
            'chapel' => $this->whenLoaded(
                'chapel',
                fn () => $this->chapel
                    ? new ChapelResource($this->chapel)
                    : null
            ),
            'interment_assignment' => $this->whenLoaded('intermentAssignment', function () {
                return new IntermentAssignmentResource($this->intermentAssignment);
            }),
            'interment_assignments' => $this->whenLoaded('intermentAssignments', function () {
                return IntermentAssignmentResource::collection($this->intermentAssignments);
            }),
        ];
    }
}
