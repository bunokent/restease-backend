<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[Fillable([
    'requestable_type',
    'requestable_id',
    'edited_by',
    'action',
    'status',
    'changes',
    'note',
])]
#[WithoutTimestamps]
class CashRequestUpdate extends Model
{
    /** The cash request this entry belongs to. */
    public function requestable(): MorphTo
    {
        return $this->morphTo();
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
        ];
    }
}
