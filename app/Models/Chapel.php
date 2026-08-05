<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;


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

}
