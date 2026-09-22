<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'supplier_id',
    'approved_by',
    'prepared_by',
    'declined_by',
    'po_number',
    'sub_total',
    'total',
    'tax_percentage',
    'tax_amount',
    'mode_of_payment',
    'status',
    'remarks',
    'declined_reason',
    'receipt_number',
    'due_date',
    'created_at',
])]
#[WithoutTimestamps]

class PurchaseOrder extends Model
{
    use HasUuids;

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseItems(): HasMany
    {
        return $this->hasMany(PurchaseItem::class);
    }

    public function itemInventoryLog(): HasOne
    {
        return $this->hasOne(ItemInventoryLog::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function approvedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approved_by');
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'prepared_by');
    }

    public function declinedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'declined_by');
    }

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'po_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
