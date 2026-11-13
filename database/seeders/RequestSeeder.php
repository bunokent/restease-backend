<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\ItemDetail;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

class RequestSeeder extends Seeder
{
    /** How many requests to raise for each manufacturing role. */
    private const REQUESTS_PER_MANUFACTURING_ROLE = 3;

    /** How many general requests to raise for the remaining roles. */
    private const GENERAL_REQUESTS = 6;

    /** No seeded request may need its items before this date. */
    private const NEEDED_AT_FLOOR = '2026-11-21';

    /**
     * Run the database seeds.
     *
     * The manufacturing roles (carpenter, painter, designer) request the items
     * they actually work with — carpentry materials, painting supplies and
     * upholstery/finishing materials respectively — while the remaining roles
     * raise a handful of general requests. Every request's `needed_at` lands
     * after November 20, 2026.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        $employees = Employee::with('user')->get();

        if ($employees->isEmpty()) {
            $this->command->error('No employees found. Please run EmployeeSeeder first.');

            return;
        }

        // Only item details that have at least one supplier can be ordered.
        $itemDetails = ItemDetail::with('item')->whereHas('suppliers')->get();

        if ($itemDetails->isEmpty()) {
            $this->command->error('No item details with suppliers found. Please run SupplierSeeder first.');

            return;
        }

        // The items that are appropriate for each manufacturing role.
        $roleItemNames = [
            RoleName::Carpenter->value => [
                'Lumber Plank', 'Plywood Board', 'Wood Screw', 'Wood Glue', 'Sandpaper',
            ],
            RoleName::Painter->value => [
                'Enamel Paint', 'Paint Brush', 'Paint Roller', 'Paint Thinner', 'Primer',
            ],
            RoleName::Designer->value => [
                'Upholstery Fabric', 'Decorative Trim', 'Brass Handle', 'Foam Padding', 'Satin Lining',
            ],
        ];

        $neededFloor = Carbon::parse(self::NEEDED_AT_FLOOR);

        DB::transaction(function () use ($employees, $itemDetails, $roleItemNames, $neededFloor) {
            $sequence = 1;

            // 1. Role-appropriate requests for the manufacturing roles.
            foreach ($roleItemNames as $role => $names) {
                $roleEmployees = $employees->filter(
                    fn (Employee $employee) => ($employee->user->active_role ?? null) === $role
                );

                if ($roleEmployees->isEmpty()) {
                    $this->command->warn("No {$role} employees found. Skipping their requests.");

                    continue;
                }

                $pool = $itemDetails
                    ->filter(fn (ItemDetail $detail) => in_array($detail->item?->name, $names, true))
                    ->values();

                if ($pool->isEmpty()) {
                    $pool = $itemDetails;
                }

                for ($i = 0; $i < self::REQUESTS_PER_MANUFACTURING_ROLE; $i++) {
                    $this->createRequest(
                        employee: $roleEmployees->random(),
                        role: $role,
                        pool: $pool,
                        neededFloor: $neededFloor,
                        sequence: $sequence++,
                    );
                }
            }

            // 2. A handful of general requests for the other roles.
            $otherEmployees = $employees->reject(
                fn (Employee $employee) => in_array(
                    $employee->user->active_role ?? null,
                    array_keys($roleItemNames),
                    true
                )
            );

            if ($otherEmployees->isNotEmpty()) {
                for ($i = 0; $i < self::GENERAL_REQUESTS; $i++) {
                    $employee = $otherEmployees->random();

                    $this->createRequest(
                        employee: $employee,
                        role: $employee->user->active_role ?? RoleName::Admin->value,
                        pool: $itemDetails,
                        neededFloor: $neededFloor,
                        sequence: $sequence++,
                    );
                }
            }
        });
    }

    /**
     * Build one pending request with its items and their initial audit rows.
     *
     * @param  Collection<int, ItemDetail>  $pool
     */
    private function createRequest(
        Employee $employee,
        string $role,
        Collection $pool,
        Carbon $neededFloor,
        int $sequence,
    ): void {
        $numberOfItems = rand(1, min(4, $pool->count()));

        $request = Request::create([
            'request_number' => 'REQ-'.now()->format('Ymd').'-'.str_pad((string) $sequence, 4, '0', STR_PAD_LEFT),
            'employee_id' => $employee->id,
            'emp_role' => $role,
            'status' => 'pending',
            'created_at' => now()->subDays(rand(1, 14)),
        ]);

        /** @var Collection<int, ItemDetail> $selectedItems */
        $selectedItems = $pool->random($numberOfItems);

        foreach ($selectedItems as $itemDetail) {
            $quantity = rand(1, 20);

            // Keep every seeded request's needed date after the floor.
            $neededAt = $neededFloor->copy()->addDays(rand(0, 25));

            $requestItem = RequestItem::create([
                'request_id' => $request->id,
                'edited_by' => $employee->id,
                'item_detail_id' => $itemDetail->id,
                'quantity' => $quantity,
                'status' => 'pending',
                'reason' => $this->getRandomReason(),
                'needed_at' => $neededAt,
                'created_at' => now()->subDays(rand(1, 10)),
            ]);

            // Initial creation log.
            RequestItemUpdate::create([
                'request_item_id' => $requestItem->id,
                'edited_by' => $employee->id,
                'item_detail_id' => $itemDetail->id,
                'quantity' => $quantity,
                'status' => 'pending',
                'reason' => $requestItem->reason,
                'needed_at' => $neededAt,
                'created_at' => now()->subDays(rand(1, 10)),
            ]);
        }
    }

    /**
     * Get a random reason for request item.
     */
    private function getRandomReason(): string
    {
        $reasons = [
            'For office use',
            'For project requirements',
            'Replacement of damaged item',
            'Stock replenishment',
            'For job order production',
            'For casket finishing work',
            'Rush order',
            'Regular maintenance',
            'Urgent request',
            'Quarterly budget allocation',
        ];

        return $reasons[array_rand($reasons)];
    }
}
