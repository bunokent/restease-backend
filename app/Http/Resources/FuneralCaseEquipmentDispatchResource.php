<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FuneralCaseEquipmentDispatchResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $quantity = (float) $this->quantity;
        $returned = (float) $this->quantity_returned;
        $damaged = (float) $this->quantity_damaged;
        $lost = (float) $this->quantity_lost;

        return [
            'id' => $this->id,
            'funeral_case_id' => $this->funeral_case_id,
            'item_detail_id' => $this->item_detail_id,

            // Flatten the item detail so the board can render without
            // re-walking the relationship on the client.
            'item_name' => $this->whenLoaded('itemDetail', fn () => $this->itemDetail?->item?->name),
            'description' => $this->whenLoaded('itemDetail', fn () => $this->itemDetail?->description),
            'item_number' => $this->whenLoaded('itemDetail', fn () => $this->itemDetail?->item_number),
            'unit' => $this->whenLoaded('itemDetail', fn () => $this->itemDetail?->item?->unit),

            // Stock lives on the item detail (the physical inventory unit),
            // not on the shared item master.
            'stock' => $this->whenLoaded('itemDetail', fn () => (float) ($this->itemDetail?->stock ?? 0)),

            'quantity' => $quantity,
            'previous_quantity' => $this->previous_quantity ? (float) $this->previous_quantity : null,
            'quantity_changed' => $this->previous_quantity !== null
                && (float) $this->previous_quantity !== $quantity,
            'quantity_returned' => $returned,
            'quantity_damaged' => $damaged,
            'quantity_lost' => $lost,
            'outstanding_quantity' => round($quantity - $returned - $damaged - $lost, 2),
            'has_damage_or_loss' => ($damaged + $lost) > 0,
            'status' => $this->status,
            'status_label' => ucwords(str_replace('_', ' ', (string) $this->status)),

            'dispatcher' => $this->whenLoaded('dispatcher', fn () => $this->dispatcher ? [
                'id' => $this->dispatcher->id,
                'name' => trim($this->dispatcher->f_name.' '.$this->dispatcher->l_name),
            ] : null),

            'reviewer' => $this->whenLoaded('reviewer', fn () => $this->reviewer ? [
                'id' => $this->reviewer->id,
                'name' => trim($this->reviewer->f_name.' '.$this->reviewer->l_name),
            ] : null),

            'custodian_feedback' => $this->custodian_feedback,
            'reviewed_by' => $this->reviewed_by,
            'reviewed_at' => $this->reviewed_at,

            'created_at' => $this->created_at,
            'dispatched_at' => $this->dispatched_at,
            'returned_at' => $this->returned_at,

            'returns' => $this->whenLoaded('returns', fn () => $this->returns->map(fn ($return) => [
                'id' => $return->id,
                'quantity' => (float) $return->quantity,
                'quantity_damaged' => (float) $return->quantity_damaged,
                'quantity_lost' => (float) $return->quantity_lost,
                'notes' => $return->notes,
                'returned_by' => $return->relationLoaded('returnedBy') && $return->returnedBy
                    ? [
                        'id' => $return->returnedBy->id,
                        'name' => trim($return->returnedBy->f_name.' '.$return->returnedBy->l_name),
                    ]
                    : null,
                'returned_at' => $return->returned_at,
                'return_histories' => $return->relationLoaded('returnHistories')
                    ? $return->returnHistories->map(fn ($history) => [
                        'id' => $history->id,
                        'quantity' => (float) $history->quantity,
                        'quantity_damaged' => (float) $history->quantity_damaged,
                        'quantity_lost' => (float) $history->quantity_lost,
                        'notes' => $history->notes,
                        'returned_by' => $history->relationLoaded('returnedBy') && $history->returnedBy
                            ? [
                                'id' => $history->returnedBy->id,
                                'name' => trim($history->returnedBy->f_name.' '.$history->returnedBy->l_name),
                            ]
                            : null,
                        'returned_at' => $history->returned_at,
                    ])->values()
                    : null,
            ])->values()),

            'dispatch_histories' => $this->whenLoaded('dispatchHistories', fn () => $this->dispatchHistories->map(fn ($history) => [
                'id' => $history->id,
                'quantity' => (float) $history->quantity,
                'dispatched_by' => $history->relationLoaded('dispatcher') && $history->dispatcher
                    ? [
                        'id' => $history->dispatcher->id,
                        'name' => trim($history->dispatcher->f_name.' '.$history->dispatcher->l_name),
                    ]
                    : null,
                'dispatched_at' => $history->dispatched_at,
                'client_request_id' => $history->client_request_id,
            ])->values()),
        ];
    }
}
