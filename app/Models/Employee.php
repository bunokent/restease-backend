<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\GenerateEmployeeCode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[Fillable([
    'user_id',
    'code',
    'employment_status',
    'f_name',
    'l_name',
    'm_name',
    'sex',
    'dob',
    'civil_status',
    'contact_number',
    'address',
    'signature',
])]
#[WithoutTimestamps]
class Employee extends Model
{
    use HasUuids;

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($employee) {
            if (empty($employee->code)) {
                $employee->code = (new GenerateEmployeeCode)->execute();
            }
        });
    }

    public function hasRoleName(string $roleName): bool
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->contains('name', $roleName);
        }

        return $this->roles()->where('name', $roleName)->exists();
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'employee_roles')->withPivot('default');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    public function approvedPurchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'approved_by');
    }

    public function preparedPurchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'prepared_by');
    }

    public function declinedPurchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class, 'declined_by');
    }

    public function transports(): HasMany
    {
        return $this->hasMany(Transport::class, 'rider_id');
    }

    public function returnSlips(): HasMany
    {
        return $this->hasMany(ReturnSlip::class, 'prepared_by');
    }

    public function educationalBackground(): HasOne
    {
        return $this->hasOne(EducationalBackground::class);
    }

    public function certificates(): HasMany
    {
        return $this->hasMany(Certificate::class);
    }

    public function licenses(): HasMany
    {
        return $this->hasMany(License::class);
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(EmployeeReferral::class);
    }

    protected function casts(): array
    {
        return [
            'dob' => 'date',
        ];
    }
}
