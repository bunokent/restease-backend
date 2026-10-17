<?php

namespace App\Actions;

use App\Exceptions\CustomValidationException;

class ValidateQuantity
{
    /**
     * Countable units — a return must be a whole number.
     */
    private const DISCRETE_UNITS = [
        'piece',
        'box',
        'pack',
        'set',
        'roll',
        'sheet',
        'bundle',
    ];

    /**
     * Measurable units — a return may be fractional.
     */
    private const array CONTINUOUS_UNITS = [
        'kg',
        'g',
        'lb',
        'oz',
        'liter',
        'ml',
        'gallon',
        'meter',
        'cm',
        'inch',
        'ft',
    ];

    /**
     * Throw when a discrete-unit item is asked to be returned in fractions.
     *
     * @throws CustomValidationException
     */
    public function execute(
        ?string $unit,
        float $quantity,
        string $field = 'quantity',
        string $verb = 'returned'
    ): void {
        $normalized = strtolower(trim((string) $unit));

        if (! in_array($normalized, self::DISCRETE_UNITS, true)) {
            return;
        }

        if (abs($quantity - round($quantity)) > 1e-9) {
            throw new CustomValidationException(
                $field,
                "Items measured in {$normalized} must be {$verb} in whole quantities."
            );
        }
    }
}
