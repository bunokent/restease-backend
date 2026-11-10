<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An extra charge raised on a funeral case, tracked until it is paid.
 */
#[Fillable([
    'funeral_case_id',
    'name',
    'description',
    'type',
    'amount',
    'status',
    'paid_at',
])]
class AdditionalExpense extends Model
{
    use HasUuids;

    public function funeralCase(): BelongsTo
    {
        return $this->belongsTo(FuneralCase::class);
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }
}
