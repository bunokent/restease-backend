<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One entry of a cash request's history trail.
 */
class CashRequestUpdateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'action' => $this->action,
            'status' => $this->status,
            'changes' => $this->changes ?? [],
            'note' => $this->note,
            'created_at' => $this->created_at,

            'edited_by' => $this->whenLoaded(
                'editedBy',
                fn () => new EmployeeResource($this->editedBy)
            ),
        ];
    }
}
