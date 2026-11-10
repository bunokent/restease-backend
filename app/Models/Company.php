<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'company_name',
    'logo_path',
    'main_color',
    'accent_color',
    'vision',
    'mission',
    'address',
    'phone_number',
    'email',
])]
class Company extends Model
{
    use HasUuids;

    protected $table = 'company';

    protected $keyType = 'uuid';

    public $incrementing = false;
}
