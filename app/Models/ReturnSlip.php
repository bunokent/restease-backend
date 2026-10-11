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
    'delivery_id',
    'return_number',
    'note',
    'returned_at',
    'prepared_by_id',
])]
#[WithoutTimestamps]
class ReturnSlip extends Model
{
    use HasUuids;

    public function delivery(): BelongsTo
    {
        return $this->belongsTo(Delivery::class);
    }

    public function resultingDelivery(): HasOne
    {
        return $this->hasOne(Delivery::class, 'return_origin_id');
    }

    public function returnItems(): HasMany
    {
        return $this->hasMany(ReturnItem::class);
    }

    public function itemInventoryLogs(): HasMany
    {
        return $this->hasMany(ItemInventoryLog::class);
    }

    public function preparedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'prepared_by_id');
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d\TH:i:s.v\Z');
    }

    public function casts(): array
    {
        return [
            'returned_at' => 'datetime',
        ];

    }
}
