<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[Fillable([
    'request_number',
    'employee_id',
    'payroll_period_id',
    'purchase_order_id',
    'reviewed_by',
    'purpose',
    'expense_category',
    'requested_amount',
    'balance',
    'required_disbursement_date',
    'payment_method',
    'supporting_document_path',
    'supporting_document_url',
    'status',
    'reviewed_at',
    'rejection_reason',
    'return_reason',
    'returned_at',
    'actual_disbursed_amount',
    'disbursed_at',
    'actual_payment_method',
    'reference_number',
    'form_generated_at',
    'form_generated_by',
    'completed_at',
    'completed_by',
    'remarks',
])]
class CashDisbursementRequest extends Model
{
    use HasUuids;

    /**
     * Cash handed back against this disbursement. A return is only subtracted
     * from the balance once the administrator confirms receiving it.
     */
    public function cashReturns(): HasMany
    {
        return $this->hasMany(CashReturn::class, 'cash_disbursement_request_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** The payroll period this request settles, when raised from payroll. */
    public function payrollPeriod(): BelongsTo
    {
        return $this->belongsTo(PayrollPeriod::class, 'payroll_period_id');
    }

    /** The purchase order this request pays for, when raised from one. */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function reviewedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'reviewed_by');
    }

    public function formGeneratedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'form_generated_by');
    }

    public function completedBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'completed_by');
    }

    /** History trail of the request — every edit and workflow step. */
    public function updates(): MorphMany
    {
        return $this->morphMany(CashRequestUpdate::class, 'requestable')
            ->orderBy('created_at')
            ->orderBy('id');
    }

    /**
     * Affordability fields serialized on every payload so the UI can show the
     * exact amount still eligible to be returned.
     *
     * @var list<string>
     */
    protected $appends = ['pending_return_amount', 'returnable_balance'];

    /**
     * Cash handed back but not yet confirmed received by the administrator. It
     * is reserved against the balance so the same cash cannot be returned
     * twice.
     */
    public function getPendingReturnAmountAttribute(): float
    {
        if (array_key_exists('pending_returns_sum', $this->attributes)) {
            return round((float) $this->attributes['pending_returns_sum'], 2);
        }

        return round((float) $this->cashReturns()
            ->where('status', 'returned')
            ->sum('amount'), 2);
    }

    /**
     * The cash still eligible to be returned: the balance minus everything
     * already handed back but awaiting confirmation.
     */
    public function getReturnableBalanceAttribute(): float
    {
        return max(0, round((float) $this->balance - $this->pending_return_amount, 2));
    }

    protected function casts(): array
    {
        return [
            'requested_amount' => 'decimal:2',
            'balance' => 'decimal:2',
            'actual_disbursed_amount' => 'decimal:2',
            'required_disbursement_date' => 'date',
            'disbursed_at' => 'date',
            'reviewed_at' => 'datetime',
            'returned_at' => 'datetime',
            'form_generated_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }
}
