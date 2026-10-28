<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of a purchase order's update trail.
 */
#[Fillable([
    'purchase_order_id',
    'edited_by',
    'action',
    'status',
    'changes',
    'note',
])]
#[WithoutTimestamps]
class PurchaseOrderUpdate extends Model
{
    /**
     * Append an entry to a purchase order's update trail.
     *
     * @param  array<int, array{field: string, label: string, from: ?string, to: ?string}>  $changes
     */
    public static function record(
        PurchaseOrder $purchaseOrder,
        string $action,
        ?Employee $actor = null,
        array $changes = [],
        ?string $note = null
    ): self {
        return self::create([
            'purchase_order_id' => $purchaseOrder->id,
            'edited_by' => $actor?->id,
            'action' => $action,
            'status' => $purchaseOrder->status,
            'changes' => $changes,
            'note' => $note,
        ]);
    }

    /** The purchase order this entry belongs to. */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** The employee who triggered the entry. */
    public function editedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'edited_by');
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
