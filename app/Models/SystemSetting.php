<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Global system settings — a key/value store for site-wide configuration.
 *
 * Unlike business records, this is a plain key/value table with an
 * auto-increment id. Use `SystemSetting::get('key', $default)` to read a
 * setting, falling back to `$default` when the row doesn't exist yet.
 */
class SystemSetting extends Model
{
    public $timestamps = true;

    protected $fillable = [
        'key',
        'value',
    ];

    protected $casts = [
        'value' => 'string',
    ];

    /**
     * Get a setting value by key, falling back to $default if missing.
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        $row = static::query()->where('key', $key)->first();

        return $row?->value ?? $default;
    }

    /**
     * Set a setting value by key (create or update).
     */
    public static function set(string $key, mixed $value): self
    {
        return static::query()->updateOrCreate(
            ['key' => $key],
            ['value' => (string) $value]
        );
    }
}
