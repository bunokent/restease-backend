<?php

declare(strict_types=1);

namespace App\Http\Resources\Manufacturing;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CasketOptionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'value' => $this->id,
            'label' => $this->type.' ('.$this->color.', '.$this->size.') - ₱'.number_format((float) $this->price, 2),
            'type' => $this->type,
            'color' => $this->color,
            'size' => $this->size,
            'price' => (float) $this->price,
            'stock' => (float) $this->stock,
        ];
    }
}
