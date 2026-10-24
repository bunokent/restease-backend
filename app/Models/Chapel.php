<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
    'code',
    'address',
    'price',
    'status',
])]

class Chapel extends Model
{
    use HasUuids;

    /**
     * Funeral cases that have reserved this chapel for a wake. A case is a
     * reservation from its wake start date through its interment date.
     */
    public function funeralCases(): HasMany
    {
        return $this->hasMany(FuneralCase::class);
    }
}
