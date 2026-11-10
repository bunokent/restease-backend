<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

#[Fillable([
    'package_no',
    'client_id',
    'service_package_id',
    'casket_id',
    'includes_cremation',
    'quantity',
    'status',
    'transferred_to_package_id',
    'transferred_from_package_id',
    'transferred_at',
    'transferred_by_user_id',
])]
#[WithoutTimestamps]
class ClientPackage extends Model
{
    /**
     * Every package gets a readable reference on creation, e.g. PKG-2026-000001,
     * and snapshots the service package's cremation flag so the sold package
     * always records what was actually sold.
     */
    protected static function booted(): void
    {
        static::creating(function (ClientPackage $package) {
            if (empty($package->package_no)) {
                $package->package_no = static::nextPackageNumber();
            }

            if ($package->includes_cremation === null) {
                $package->includes_cremation = (bool) $package->servicePackage?->includes_cremation;
            }
        });
    }

    /**
     * Build a unique package number (PKG-YYYY-000001) from the packages that
     * already exist for the current year, retrying until the number is free.
     */
    public static function nextPackageNumber(): string
    {
        $prefix = 'PKG-'.now()->format('Y').'-';

        $sequence = (int) static::query()
            ->where('package_no', 'like', $prefix.'%')
            ->count() + 1;

        do {
            $number = $prefix.Str::padLeft((string) $sequence, 6, '0');
            $sequence++;
        } while (static::where('package_no', $number)->exists());

        return $number;
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function servicePackage(): BelongsTo
    {
        return $this->belongsTo(ServicePackage::class);
    }

    /**
     * Whether this sold package includes cremation. Snapshotted from the
     * service package at sale time so it is not affected by later catalog
     * changes. Never inferred from casket_id being null.
     */
    public function includesCremation(): bool
    {
        return (bool) $this->includes_cremation;
    }

    /**
     * The upgraded casket, when the package no longer carries the one that
     * is included in the service package.
     */
    public function casket(): BelongsTo
    {
        return $this->belongsTo(Casket::class);
    }

    public function clientPackageDetails(): HasMany
    {
        return $this->hasMany(ClientPackageDetail::class);
    }

    public function funeralCase(): HasOne
    {
        return $this->hasOne(FuneralCase::class, 'client_package_id');
    }
}
