<?php

namespace Database\Seeders;

use App\Models\ItemDetail;
use App\Models\Supplier;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use libphonenumber\PhoneNumberFormat;
use libphonenumber\PhoneNumberUtil;

class SupplierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws \Throwable
     */
    public function run(): void
    {
        // Get all item details with their related items
        $itemDetails = ItemDetail::with('item')->get();

        if ($itemDetails->isEmpty()) {
            $this->command->error('No item details found. Please run ItemSeeder first.');

            return;
        }

        // Define suppliers with their items and prices
        // ⚠️ Make sure item names match EXACTLY with your ItemSeeder
        $suppliers = [
            [
                'name' => 'ABC Trading Corp',
                'email' => 'info@abctrading.com',
                'contact_person' => 'John Reyes',
                'contact_number' => '09171234567',
                'address' => '123 Trading Street, Pasig City, Metro Manila',
                'since' => '2015',
                'items' => [
                    ['item_name' => 'Laptop Pro', 'price' => 65000.00],
                    ['item_name' => 'Monitor Stand', 'price' => 2500.00],
                    ['item_name' => 'USB-C Cable', 'price' => 350.00],
                ],
            ],
            [
                'name' => 'Office Solutions Inc',
                'email' => 'sales@officesolutions.ph',
                'contact_person' => 'Maria Santos',
                'contact_number' => '09181234567',
                'address' => '456 Corporate Avenue, Makati City, Metro Manila',
                'since' => '2018',
                'items' => [
                    ['item_name' => 'Office Chair', 'price' => 8500.00],
                    ['item_name' => 'Standing Desk', 'price' => 12000.00],
                    ['item_name' => 'Desk Lamp', 'price' => 1500.00],
                ],
            ],
            [
                'name' => 'TechHub Philippines',
                'email' => 'support@techhub.ph',
                'contact_person' => 'Carlos Garcia',
                'contact_number' => '09191234567',
                'address' => '789 Innovation Center, BGC, Taguig City',
                'since' => '2020',
                'items' => [
                    ['item_name' => 'Mechanical Keyboard', 'price' => 3200.00],
                    ['item_name' => 'Wireless Mouse', 'price' => 1800.00],
                    ['item_name' => 'Wireless Charger', 'price' => 1200.00],
                ],
            ],
            [
                'name' => 'Furniture Express',
                'email' => 'orders@furniturexpress.com',
                'contact_person' => 'Ana Fernandez',
                'contact_number' => '09201234567',
                'address' => '101 Furniture Lane, Quezon City, Metro Manila',
                'since' => '2016',
                'items' => [
                    ['item_name' => 'Office Chair', 'price' => 9500.00],
                    ['item_name' => 'Standing Desk', 'price' => 13500.00],
                ],
            ],
            [
                'name' => 'Global Tech Distributors',
                'email' => 'info@globaltech.com',
                'contact_person' => 'Robert Mendoza',
                'contact_number' => '09211234567',
                'address' => '202 Tech Park, Pasay City, Metro Manila',
                'since' => '2019',
                'items' => [
                    ['item_name' => 'Laptop Pro', 'price' => 68000.00],
                    ['item_name' => 'Mechanical Keyboard', 'price' => 3500.00],
                    ['item_name' => 'USB-C Cable', 'price' => 400.00],
                ],
            ],
            [
                'name' => 'Home & Office Depot',
                'email' => 'sales@homeoffice.ph',
                'contact_person' => 'Patricia Lopez',
                'contact_number' => '09221234567',
                'address' => '303 Retail Center, Mandaluyong City, Metro Manila',
                'since' => '2017',
                'items' => [
                    ['item_name' => 'Shelf', 'price' => 2800.00],
                    ['item_name' => 'Desk Lamp', 'price' => 1800.00],
                ],
            ],
        ];

        DB::transaction(function () use ($suppliers, $itemDetails) {
            foreach ($suppliers as $supplierData) {
                // Format phone number
                $phoneUtil = PhoneNumberUtil::getInstance();
                $phone = $phoneUtil->parse($supplierData['contact_number'], 'PH');
                $formattedNumber = $phoneUtil->format($phone, PhoneNumberFormat::NATIONAL);

                // Create supplier
                $supplier = Supplier::create([
                    'name' => trim($supplierData['name']),
                    'email' => trim(strtolower($supplierData['email'])),
                    'contact_person' => trim($supplierData['contact_person']),
                    'contact_number' => $formattedNumber,
                    'address' => trim($supplierData['address']),
                    'since' => $supplierData['since'],
                ]);

                // Attach items with prices
                $items = [];
                foreach ($supplierData['items'] as $itemData) {
                    // Find the item detail by item name (uses the first ItemDetail for that item)
                    $itemDetail = $itemDetails->firstWhere('item.name', $itemData['item_name']);

                    if ($itemDetail) {
                        $items[$itemDetail->id] = ['price' => $itemData['price']];
                    } else {
                        $this->command->warn("  ⚠️ Item '{$itemData['item_name']}' not found. Skipping.");
                    }
                }

                if (! empty($items)) {
                    $supplier->itemDetails()->attach($items);
                }
            }
        });
    }
}
