<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

/**
 * Global payroll settings — a single row holding the hours that count as
 * night work for night-rate pricing (e.g. 18:00 → 01:00, spanning midnight).
 *
 * Unlike the payroll business records, this uses a plain auto-increment id
 * rather than a uuid.
 */
class PayrollSetting extends Model
{
    protected $fillable = [
        'night_starts',
        'night_ends',
    ];

    /**
     * The singleton row, created with the column defaults on first use.
     *
     * The explicit attributes fill both the insert and the in-memory model —
     * the row is created here rather than re-queried, so a first-ever read
     * returns real times instead of empty strings.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([], [
            'night_starts' => '18:00:00',
            'night_ends' => '01:00:00',
        ]);
    }

    /**
     * Times are exposed to the API as HH:mm.
     */
    protected function nightStarts(): Attribute
    {
        return Attribute::get(fn ($value) => substr((string) $value, 0, 5));
    }

    protected function nightEnds(): Attribute
    {
        return Attribute::get(fn ($value) => substr((string) $value, 0, 5));
    }
}
