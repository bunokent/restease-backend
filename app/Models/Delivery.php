<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'received_by',
    'purchase_order_id',
    'return_origin_id',
    'delivery_person',
    'delivery_number',
    'delivered_at',
    'type',
    'delivery_source',
    'employee_id',
])]
#[WithoutTimestamps]
class Delivery extends Model
{
    use HasUuids;

    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function originReturnSlip(): BelongsTo
    {
        return $this->belongsTo(ReturnSlip::class, 'return_origin_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'received_by');
    }

    /**
     * The rider assigned to an in-house delivery.
     */
    public function rider(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function deliveryItems(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }

    /** The invoice raised for this delivery (net_15 orders). */
    public function invoice(): HasOne
    {
        return $this->hasOne(Invoice::class);
    }

    public function itemInventoryLog(): HasOne
    {
        return $this->hasOne(ItemInventoryLog::class);
    }

    public function returnSlips(): HasMany
    {
        return $this->hasMany(ReturnSlip::class);
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:s.v\Z');
    }

    protected function casts(): array
    {
        return [
            'delivered_at' => 'datetime',
        ];
    }
}
