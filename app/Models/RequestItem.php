<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'edited_by',
    'request_id',
    'item_detail_id',
    'casket_request_id',
    'quantity',
    'status',
    'reason',
    'declined_reason',
    'needed_at',
    'created_at',
    'image_path',
    'image_url',
    'quantity_received',
])]

#[WithoutTimestamps]
class RequestItem extends Model
{
    /**
     * The raw job-order relation is replaced by the compact `job_order`
     * summary below, so it is never serialized on its own.
     *
     * @var array<int, string>
     */
    protected $hidden = ['casket_request'];

    /**
     * @var array<int, string>
     */
    protected $appends = ['job_order'];

    public function request(): BelongsTo
    {
        return $this->belongsTo(Request::class);
    }

    public function itemDetail(): BelongsTo
    {
        return $this->belongsTo(ItemDetail::class);
    }

    public function casketRequest(): BelongsTo
    {
        return $this->belongsTo(CasketRequest::class, 'casket_request_id');
    }

    public function requestItemUpdates(): HasMany
    {
        return $this->hasMany(RequestItemUpdate::class)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }

    public function purchaseItems(): BelongsToMany
    {
        return $this->belongsToMany(PurchaseItem::class, 'purchase_request_items')
            ->withPivot(['quantity', 'quantity_received']);
    }

    public function stockAllocations(): HasMany
    {
        return $this->hasMany(StockAllocation::class);
    }

    /**
     * Compact job-order reference exposed to every consumer of a request item.
     *
     * Only populated when the `casketRequest` relation has been eager loaded,
     * which keeps unrelated request-item queries free of extra lookups.
     */
    protected function jobOrder(): Attribute
    {
        return Attribute::get(function (): ?array {
            if (! $this->relationLoaded('casketRequest')) {
                return null;
            }

            $casketRequest = $this->getRelation('casketRequest');

            if (! $casketRequest) {
                return null;
            }

            $manufacturedCasket = $casketRequest->relationLoaded('manufacturedCasket')
                ? $casketRequest->getRelation('manufacturedCasket')
                : null;

            $casket = $casketRequest->relationLoaded('casket')
                ? $casketRequest->getRelation('casket')
                : null;

            return [
                'id' => $casketRequest->id,
                'serial_num' => $manufacturedCasket?->serial_num,
                'status' => $manufacturedCasket?->status,
                'casket_name' => $casket?->name,
                'deadline' => $casketRequest->deadline?->format('Y-m-d'),
            ];
        });
    }
}
