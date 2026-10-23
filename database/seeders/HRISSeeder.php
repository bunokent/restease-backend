<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\Employee;
use App\Models\PayrollPeriod;
use App\Models\Payslip;
use App\Models\Announcement;
use App\Models\Role;
use Carbon\Carbon;
use Illuminate\Support\Facades\Schema;

class HRISSeeder extends Seeder
{
    public function run(): void
    {
        $employees = Employee::all();
        if ($employees->isEmpty()) return;
        
        $fallbackRole = Role::first();

        // Vary the number of employees per month to create a nice slope!
        // 5 months ago: 4 employees (60k), Current month: 20 employees (300k)
        $employeeCounts = [
            5 => 4,   // 4 * 15k = 60k
            4 => 8,   // 8 * 15k = 120k
            3 => 12,  // 12 * 15k = 180k
            2 => 15,  // 15 * 15k = 225k
            1 => 18,  // 18 * 15k = 270k
            0 => 20,  // 20 * 15k = 300k
        ];

        for ($month = 5; $month >= 0; $month--) {
            $startDate = Carbon::now()->subMonths($month)->startOfMonth();
            $endDate = Carbon::now()->subMonths($month)->endOfMonth();

            $period = PayrollPeriod::firstOrCreate(
                ['start_date' => $startDate, 'end_date' => $endDate],
                ['status' => $month === 0 ? 'open' : 'closed']
            );

            // Clear old payslips for this period to prevent duplicates
            Payslip::where('payroll_period_id', $period->id)->delete();

            $totalAmount = 0;
            $targetCount = $employeeCounts[$month];
            
            // Only take the target number of employees for this month
            $targetEmployees = $employees->take($targetCount);

            foreach ($targetEmployees as $employee) {
                // Hardcode to exactly 15000 so the frontend math is perfectly predictable
                $netPay = 15000; 

                Payslip::create([
                    'payroll_period_id' => $period->id,
                    'employee_id' => $employee->id,
                    'role_id' => $fallbackRole?->id,
                    'payslip_number' => 'PS-' . $period->id . '-' . $employee->id,
                    'net_amount' => $netPay, 
                    'status' => $month === 0 ? 'pending' : 'paid', 
                ]);

                $totalAmount += $netPay;
            }

            // Update the period so it has the exact totals
            if (Schema::hasColumn('payroll_periods', 'total_amount')) {
                $period->update(['total_amount' => $totalAmount]);
            }
            if (Schema::hasColumn('payroll_periods', 'payslips_count')) {
                $period->update(['payslips_count' => $targetCount]);
            }
        }

        // Announcements
        $announcements = [
            [
                'title' => 'Holiday Office Hours',
                'content' => 'Please be advised that our office will be closed during the holidays...',
                'type' => 'general',
                'status' => 'active',
                'is_pinned' => true,
                'is_global' => true,
                'publish_date' => Carbon::now()->subDays(2),
                'expiry_date' => Carbon::now()->addDays(10),
            ],
            [
                'title' => 'Q4 Performance Bonus',
                'content' => 'We are pleased to announce that the Q4 performance bonuses will be disbursed...',
                'type' => 'special_offer',
                'status' => 'active',
                'is_pinned' => false,
                'is_global' => true,
                'publish_date' => Carbon::now()->subDays(5),
                'expiry_date' => Carbon::now()->addDays(15),
            ]
        ];

        foreach ($announcements as $announcement) {
            Announcement::firstOrCreate(['title' => $announcement['title']], $announcement);
        }
        
        $this->command->info('HRIS Payroll seeded with a beautiful slope!');
    }
}