<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Propaganistas\LaravelPhone\Casts\RawPhoneNumberCast;

#[Fillable([
    'name',
    'email',
    'contact_person',
    'contact_number',
    'address',
    'since'
])]
#[WithoutTimestamps]
class Supplier extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'contact_number' => RawPhoneNumberCast::class.':PH',
        ];
    }
}
