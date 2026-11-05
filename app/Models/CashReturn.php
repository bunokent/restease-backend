<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Unused cash returned against a cash disbursement.
 */
#[Fillable([
    'cash_disbursement_request_id',
    'return_number',
    'amount',
    'returned_by',
    'received_by',
    'status',
    'issued_date',
    'returned_at',
    'remarks',
])]
#[WithoutTimestamps]
class CashReturn extends Model
{
    use HasUuids;

    /** The disbursement this cash was returned against. */
    public function cashDisbursement(): BelongsTo
    {
        return $this->belongsTo(CashDisbursementRequest::class, 'cash_disbursement_request_id');
    }

    /** The employee who returned the cash. */
    public function returnedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'returned_by');
    }

    /** The administrator who received the returned cash. */
    public function receivedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'received_by');
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'issued_date' => 'date',
            'returned_at' => 'date',
        ];
    }
}
