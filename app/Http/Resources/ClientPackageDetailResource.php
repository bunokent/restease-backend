<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClientPackageDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'mode_of_payment' => $this->mode_of_payment,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,

            'package' => [
                'id' => $this->client_package->id,
                'quantity' => $this->client_package->quantity,
                'status' => $this->client_package->status,

                'service_package' => [
                    'id' => $this->client_package->service_package->id,
                    'name' => $this->client_package->service_package->name,
                    'price' => $this->client_package->service_package->price,
                ],
            ],
        ];
    }
}
