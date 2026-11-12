<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Applies a shared `year` / `month` filter to a listing query. Both default to
 * "all", and the month may be given as a name (e.g. "november") or a number.
 */
trait FiltersByYearMonth
{
    protected function applyYearMonthFilter(Builder $query, Request $request, string $column): void
    {
        $year = $request->query('year', 'all');
        $month = $request->query('month', 'all');

        if ($this->hasFilterValue($year)) {
            $query->whereYear($column, (int) $year);
        }

        if ($this->hasFilterValue($month)) {
            $monthNumber = $this->monthNumber($month);

            if ($monthNumber !== null) {
                $query->whereMonth($column, $monthNumber);
            }
        }
    }

    private function hasFilterValue(mixed $value): bool
    {
        return $value !== null && $value !== '' && $value !== 'all';
    }

    private function monthNumber(mixed $month): ?int
    {
        $map = [
            'january' => 1, 'february' => 2, 'march' => 3, 'april' => 4,
            'may' => 5, 'june' => 6, 'july' => 7, 'august' => 8,
            'september' => 9, 'october' => 10, 'november' => 11, 'december' => 12,
        ];

        $key = strtolower(trim((string) $month));

        if (isset($map[$key])) {
            return $map[$key];
        }

        return is_numeric($key) ? max(1, min(12, (int) $key)) : null;
    }
}
