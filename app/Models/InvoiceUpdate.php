<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One entry of an invoice's update trail.
 */
#[Fillable([
    'invoice_id',
    'edited_by',
    'action',
    'status',
    'changes',
    'note',
])]
#[WithoutTimestamps]
class InvoiceUpdate extends Model
{
    /**
     * Append an entry to an invoice's update trail.
     *
     * @param  array<int, array{field: string, label: string, from: ?string, to: ?string}>  $changes
     */
    public static function record(
        Invoice $invoice,
        string $action,
        ?Employee $actor = null,
        array $changes = [],
        ?string $note = null
    ): self {
        return self::create([
            'invoice_id' => $invoice->id,
            'edited_by' => $actor?->id,
            'action' => $action,
            'status' => $invoice->payment_status,
            'changes' => $changes,
            'note' => $note,
        ]);
    }

    /** The invoice this entry belongs to. */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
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
