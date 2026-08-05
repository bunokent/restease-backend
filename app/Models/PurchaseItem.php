<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'purchase_order_id',
    'request_item_id',
    'quantity',
    'unit_price',
    'total',
])]
#[WithoutTimestamps]
class PurchaseItem extends Model {}
