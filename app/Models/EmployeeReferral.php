<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeReferral extends Model
{
    protected $table = 'employee_referrals';

    protected $fillable = [
        'employee_id',
        'type',
        'referred_employee_id',
        'referral_name',
        'referral_contact_number',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function referredEmployee(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'referred_employee_id');
    }
}
