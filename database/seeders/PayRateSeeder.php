<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Casket;
use App\Models\PayRate;
use App\Models\Role;
use Illuminate\Database\Seeder;

/**
 * Seeds the task-based pay rates that payroll is priced from:
 *
 *  - the driver's hourly rate (role-wide, no casket), and
 *  - a per-casket rate for each manufacturing role (carpenter / painter /
 *    designer) on every casket that is manufactured in-house.
 *
 * Every rate is effective from January 2026 onwards so the seeded (and any
 * freshly generated) payroll periods can be priced.
 */
class PayRateSeeder extends Seeder
{
    private const EFFECTIVE_FROM = '2026-01-01';

    public function run(): void
    {
        $driver = Role::where('name', RoleName::Driver->value)->first();

        if ($driver !== null) {
            $this->seedDriverRate($driver->id);
        }

        $manufacturingRoles = Role::whereIn('name', RoleName::manufacturingRoles())->get();

        if ($manufacturingRoles->isEmpty()) {
            return;
        }

        $caskets = Casket::where('is_purchasable', false)->get();

        foreach ($caskets as $casket) {
            foreach ($manufacturingRoles as $role) {
                PayRate::firstOrCreate(
                    [
                        'role_id' => $role->id,
                        'casket_id' => $casket->id,
                        'effective_from' => self::EFFECTIVE_FROM,
                    ],
                    [
                        'day_rate' => $this->rateFor($role->name, (float) $casket->price),
                        'night_rate' => null,
                        'effective_to' => null,
                    ],
                );
            }
        }
    }

    private function seedDriverRate(int $driverRoleId): void
    {
        PayRate::firstOrCreate(
            [
                'role_id' => $driverRoleId,
                'casket_id' => null,
                'effective_from' => self::EFFECTIVE_FROM,
            ],
            [
                'day_rate' => 120.00,
                'night_rate' => 180.00,
                'effective_to' => null,
            ],
        );
    }

    /**
     * A flat per-casket rate, scaled by the casket's price so finer caskets pay
     * better and each role keeps a distinct share of the work.
     */
    private function rateFor(string $roleName, float $price): float
    {
        $share = match ($roleName) {
            RoleName::Carpenter->value => 0.020,
            RoleName::Painter->value => 0.015,
            RoleName::Designer->value => 0.018,
            default => 0.015,
        };

        return round(max(100.0, $price * $share), 2);
    }
}
