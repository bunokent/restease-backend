<?php

namespace App\Enums;

use Carbon\Carbon;

enum WarrantyUnit: string
{
    case Days = 'days';
    case Weeks = 'weeks';
    case Months = 'months';
    case Years = 'years';

    /**
     * Add this unit's period to the given date. Months and years use the
     * no-overflow variants so e.g. Jan 31 + 1 month lands on Feb 28.
     */
    public function addTo(Carbon $date, int $amount): Carbon
    {
        return match ($this) {
            self::Days => $date->copy()->addDays($amount),
            self::Weeks => $date->copy()->addWeeks($amount),
            self::Months => $date->copy()->addMonthsNoOverflow($amount),
            self::Years => $date->copy()->addYearsNoOverflow($amount),
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
