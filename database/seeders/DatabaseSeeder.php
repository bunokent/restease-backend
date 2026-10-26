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
        $this->call(EmployeeSeeder::class);
        $this->call(ItemSeeder::class);
        $this->call(SupplierSeeder::class);
        $this->call(PurchaseOrderSeeder::class);
        $this->call(RequestSeeder::class);
        $this->call(JobTypeSeeder::class);
        $this->call(CasketSeeder::class);
        $this->call(ServicePackageSeeder::class);
        $this->call(ClientSeeder::class);
        $this->call(AnnouncementSeeder::class);
        $this->call(ManufacturingSeeder::class);
        $this->call(HRISSeeder::class);
        $this->call(BodyRetrievalRecordSeeder::class);
        $this->call(ChapelSeeder::class);
    }
}
