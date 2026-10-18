<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class JobFulfillmentProofResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'job_fulfillment_id' => $this->job_fulfillment_id,
            'file_path' => $this->file_path,
            'file_url' => $this->file_url,
            'original_name' => $this->original_name,
            'uploaded_by' => $this->uploaded_by,
            'created_at' => $this->created_at,
        ];
    }
}
