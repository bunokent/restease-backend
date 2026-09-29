<?php

namespace Database\Seeders;

use App\Enums\RoleName;
use App\Models\Employee;
use App\Models\ItemDetail;
use App\Models\Request;
use App\Models\RequestItem;
use App\Models\RequestItemUpdate;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class RequestSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        // Get all employees
        $employees = Employee::with('user')->get();

        if ($employees->isEmpty()) {
            $this->command->error('No employees found. Please run EmployeeSeeder first.');

            return;
        }

        // Get only item details that have at least one supplier attached
        $itemDetails = ItemDetail::with('item')->whereHas('suppliers')->get();

        if ($itemDetails->isEmpty()) {
            $this->command->error('No item details with suppliers found. Please run SupplierSeeder first.');

            return;
        }

        // Define request statuses
        // $statuses = ['pending', 'approved', 'rejected', 'completed'];
        $statuses = ['pending'];

        DB::transaction(function () use ($employees, $itemDetails, $statuses) {
            // Create 15 requests with random data
            for ($i = 0; $i < 15; $i++) {
                $employee = $employees->random();
                $status = $statuses[array_rand($statuses)];
                $numberOfItems = rand(1, 4);

                // Get the employee's role
                $empRole = $employee->user->role ?? RoleName::Admin->value;

                // Create Request
                $request = Request::create([
                    'request_number' => 'REQ-'.now()->format('Ymd').'-'.str_pad($i + 1, 4, '0', STR_PAD_LEFT),
                    'employee_id' => $employee->id,
                    'emp_role' => $empRole,
                    'status' => $status,
                    'created_at' => now()->subDays(rand(1, 30)),
                ]);

                // Select random item details for this request
                $selectedItems = $itemDetails->random(min($numberOfItems, $itemDetails->count()));

                foreach ($selectedItems as $itemDetail) {
                    $quantity = rand(1, 20);
                    $itemStatus = $this->getItemStatus($status);

                    // Create Request Item
                    $requestItem = RequestItem::create([
                        'request_id' => $request->id,
                        'item_detail_id' => $itemDetail->id,
                        'quantity' => $quantity,
                        'status' => $itemStatus,
                        'reason' => $this->getRandomReason(),
                        'needed_at' => now()->addDays(rand(1, 10)),
                        'created_at' => now()->subDays(rand(1, 20)),
                    ]);

                    // Create Request Item Update (initial creation log)
                    RequestItemUpdate::create([
                        'request_item_id' => $requestItem->id,
                        'edited_by' => $employee->id,
                        'item_detail_id' => $itemDetail->id,
                        'quantity' => $quantity,
                        'status' => $itemStatus,
                        'reason' => $requestItem->reason,
                        'needed_at' => $requestItem->needed_at,
                        'created_at' => now()->subDays(rand(1, 15)),
                    ]);

                    // If status is not pending, add additional updates for status changes
                    if ($itemStatus !== 'pending') {
                        $this->createStatusUpdates($requestItem, $employee, $itemDetail, $quantity, $itemStatus);
                    }
                }
            }
        });
    }

    /**
     * Get a random reason for request item.
     */
    private function getRandomReason(): string
    {
        $reasons = [
            'For office use',
            'For project requirements',
            'New employee onboarding',
            'Replacement of damaged item',
            'Stock replenishment',
            'For event preparation',
            'Rush order',
            'Regular maintenance',
            'Urgent request',
            'Quarterly budget allocation',
        ];

        return $reasons[array_rand($reasons)];
    }

    /**
     * Get item status based on parent request status.
     */
    private function getItemStatus(string $requestStatus): string
    {
        $statusMap = [
            'pending' => 'pending',
            'approved' => 'approved',
            'rejected' => 'rejected',
            'completed' => 'received',
        ];

        return $statusMap[$requestStatus] ?? 'pending';
    }

    /**
     * Create status updates for the request item.
     */
    private function createStatusUpdates($requestItem, $employee, $itemDetail, $quantity, $finalStatus): void
    {
        $statuses = ['pending', 'approved', 'received'];
        $currentIndex = array_search($finalStatus, $statuses);

        if ($currentIndex === false || $currentIndex <= 0) {
            return;
        }

        // Create previous status updates (up to but not including the final status)
        for ($i = 0; $i < $currentIndex; $i++) {
            $previousStatus = $statuses[$i];

            RequestItemUpdate::create([
                'request_item_id' => $requestItem->id,
                'employee_id' => $employee->id,
                'item_detail_id' => $itemDetail->id,
                'quantity' => $quantity,
                'status' => $previousStatus,
                'reason' => $this->getRandomReason(),
                'needed_at' => $requestItem->needed_at,
                'created_at' => now()->subDays(rand(1, 10)),
            ]);
        }
    }
}
