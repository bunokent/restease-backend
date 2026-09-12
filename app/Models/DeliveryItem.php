<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'delivery_id',
    'item_detail_id',
    'quantity',
])]
#[WithoutTimestamps]
class DeliveryItem extends Model {}
