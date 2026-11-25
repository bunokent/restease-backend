<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);
        $this->call(CompanySeeder::class);
        $this->call(EmployeeSeeder::class);
        $this->call(ItemSeeder::class);
        $this->call(PredefinedDispatchItemsSeeder::class);
        $this->call(SupplierSeeder::class);
        // Completed, admin-approved, custodian-prepared net_15 orders with
        // deliveries and invoices dated October 21 – November 10, 2026.
        $this->call(PurchaseOrderSeeder::class);
        $this->call(RequestSeeder::class);
        $this->call(CasketSeeder::class);
        // Finished carpenter / painter / designer production records dated
        // across November 1–15, 2026.
        $this->call(ManufacturedCasketSeeder::class);
        $this->call(ServicePackageSeeder::class);
        $this->call(ClientSeeder::class);
        $this->call(ReviewSeeder::class);
        $this->call(AnnouncementSeeder::class);
        $this->call(ManufacturingSeeder::class);
        $this->call(BodyRetrievalRecordSeeder::class);
        $this->call(ChapelSeeder::class);
        $this->call(VehicleSeeder::class);
        // Driver interment assignments dated November 1–15, 2026, filed from
        // the body retrievals above.
        $this->call(IntermentAssignmentSeeder::class);
        // Runs after PayRateSeeder so the task-based roles can be priced.
        $this->call(PayRateSeeder::class);
        // Two fully settled weekly payroll periods (Oct 18–24, Oct 25–31) with
        // their tasks, cash disbursements and cash advances, plus an outstanding
        // advance for the current week (Nov 1–7).
        $this->call(PayrollPeriodSeeder::class);
    }
}
