<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'name',
])]
#[WithoutTimestamps]
class JobType extends Model
{
    public function JobRequests(): HasMany
    {
        return $this->hasMany(JobRequest::class);
    }
}
