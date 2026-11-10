<?php

namespace App\Http\Resources\Manufacturing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CasketResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'color' => $this->color,
            'size' => $this->size,
            'price' => $this->price,
            'mfg_point' => $this->mfg_point,
            'stock' => $this->stock,
            'is_purchasable' => (bool) $this->is_purchasable,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
            'image_path' => $this->image_path,
            'image_paths' => $this->image_paths ?? ($this->image_path ? [$this->image_path] : []),
        ];
    }
}
