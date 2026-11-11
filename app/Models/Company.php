<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'company_name',
    'logo_path',
    'vision',
    'mission',
    'address',
    'phone_number',
    'email',
    'office_hours',
    'emergency_support_number',
])]
class Company extends Model
{
    use HasUuids;

    protected $table = 'company';

    protected $keyType = 'uuid';

    public $incrementing = false;
}
