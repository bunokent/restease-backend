<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

class TransportResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $proofUrl = $this->proof_of_delivery_url;
        if (! $proofUrl && $this->proof_of_delivery_path) {
            $proofUrl = Storage::url($this->proof_of_delivery_path);
        }
        if (! $proofUrl && $this->proof_of_delivery_path) {
            // fallback
        }

        $ackUrl = $this->acknowledgement_receipt_url;
        if (! $ackUrl && $this->acknowledgement_receipt_path) {
            $ackUrl = Storage::url($this->acknowledgement_receipt_path);
        }

        return [
            'id' => $this->id,
            'transport_number' => $this->transport_number,
            'status' => $this->status,
            'scheduled_at' => $this->scheduled_at,
            'picked_up_at' => $this->picked_up_at,
            'delivered_at' => $this->delivered_at,
            'completed_at' => $this->completed_at,
            'recipient_name' => $this->recipient_name,
            'recipient_phone' => $this->recipient_phone,
            'delivery_address' => $this->delivery_address,
            'notes' => $this->notes,
            'rider_notes' => $this->rider_notes,
            'failure_reason' => $this->failure_reason,
            'proof_of_delivery_url' => $this->proof_of_delivery_path
                ? Storage::disk('public')->url($this->proof_of_delivery_path)
                : null,
            'proof_of_delivery_path' => $this->proof_of_delivery_path,
            'received_by_name' => $this->received_by_name,
            'acknowledgement_receipt_path' => $this->acknowledgement_receipt_path,
            //            'acknowledgement_receipt_url' => $ackUrl,
            'acknowledgement_receipt_url' => $this->acknowledgement_receipt_path
                ? Storage::disk('public')->url($this->acknowledgement_receipt_path)
                : null,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,

            'rider' => $this->whenLoaded('rider', fn () => [
                'id' => $this->rider->id,
                'name' => trim("{$this->rider->f_name} {$this->rider->l_name}"),
                'contact_number' => $this->rider->contact_number,
            ]),
            'dispatcher' => $this->whenLoaded('dispatcher', fn () => [
                'id' => $this->dispatcher->id,
                'name' => trim("{$this->dispatcher->f_name} {$this->dispatcher->l_name}"),
            ]),
            'request' => new RequestResource($this->whenLoaded('request')),
            'items' => TransportDeliveryResource::collection($this->whenLoaded('items')),
        ];
    }
}
