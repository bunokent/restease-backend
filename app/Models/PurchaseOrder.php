<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'supplier_id',
    'approved_by',
    'po_number',
    'sub_total',
    'total',
    'tax_percentage',
    'tax_amount',
    'mode_of_payment',
    'status',
    'remarks',
    'denial_reason',
    'due_date',
    'created_at',
])]
#[WithoutTimestamps]

class PurchaseOrder extends Model
{
    use HasUuids;

    protected function casts(): array
    {
        return [
            'due_date' => 'date',
            'po_date' => 'date',
            'created_at' => 'datetime',
        ];
    }
}
