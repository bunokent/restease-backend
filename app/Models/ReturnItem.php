<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'delivery_item_id',
    'quantity',
    'resolution',
    'proof_of_refund',
])]
#[WithoutTimestamps]
class ReturnItem extends Model
{
    //
}
