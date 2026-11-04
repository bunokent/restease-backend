<?php

namespace App\Http\Resources;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReviewResource extends JsonResource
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
            'client_id' => $this->client_id,
            'rating' => (int) $this->rating,
            'comment' => $this->comment,
            'created_at' => $this->created_at ? Carbon::parse($this->created_at)->format('F j, Y h:i A') : null,
            'updated_at' => $this->updated_at ? Carbon::parse($this->updated_at)->format('F j, Y h:i A') : null,

            // Relationships
            'client' => $this->whenLoaded('client', function () {
                return [
                    'id' => $this->client->id,
                    'full_name' => trim($this->client->f_name.' '.($this->client->m_name ? $this->client->m_name.' ' : '').$this->client->l_name),
                ];
            }),
        ];
    }
}
