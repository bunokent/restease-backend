<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'created_by',
    'painted_by',
    'designed_by',
    'casket_request_id',
    'serial_num',
    'status',
    'carpented',
    'painted',
    'designed',
])]
class ManufacturedCasket extends Model
{
    use HasUuids;

    const UPDATED_AT = null;

    public function casketRequest(): BelongsTo
    {
        return $this->belongsTo(CasketRequest::class);
    }

    public function carpenter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by');
    }

    public function painter(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'painted_by');
    }

    public function designer(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'designed_by');
    }

    protected function casts(): array
    {
        return [
            'carpented' => 'datetime',
            'painted' => 'datetime',
            'designed' => 'datetime',
            'created_at' => 'datetime',
        ];
    }
}