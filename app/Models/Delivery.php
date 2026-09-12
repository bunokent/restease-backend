<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'employee_id',
    'purchase_order_id',
    'delivery_person',
    'proof_of_delivery',
    'delivered_at',
])]
#[WithoutTimestamps]
class Delivery extends Model {}
