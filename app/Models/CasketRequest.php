<?php

// app/Models/CasketRequest.php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CasketRequest extends Model
{
    protected $fillable = [
        'casket_id',
        'deadline',
        'custom_size',
        'custom_color',
        'custom_price',
        'is_urgent',
    ];

    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'custom_price' => 'float',
            'is_urgent' => 'boolean',
            'created_at' => 'datetime',
        ];
    }

    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class, 'casket_id');
    }

    public function manufacturedCasket(): HasOne
    {
        return $this->hasOne(ManufacturedCasket::class, 'casket_request_id');
    }

    public function requestItems(): HasMany
    {
        return $this->hasMany(RequestItem::class, 'casket_request_id');
    }
}
