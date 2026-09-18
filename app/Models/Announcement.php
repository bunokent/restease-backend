<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

#[Fillable([
    'title',
    'content',
    'type',
    'publish_date',
    'expiry_date',
    'status',
    'is_global',
    'is_pinned',
])]

class Announcement extends Model
{
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'announcement_roles');
    }
}
