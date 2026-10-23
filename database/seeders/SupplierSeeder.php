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
        $suppliers = [
            [
                'name' => 'ABC Funeral Supply Corp',
                'email' => 'info@abcfuneralsupply.com',
                'contact_person' => 'John Reyes',
                'contact_number' => '09171234567',
                'address' => '123 Memorial Street, Pasig City, Metro Manila',
                'since' => '2015',
                'items' => [
                    ['item_name' => 'Folding Chair', 'price' => 450.00],
                    ['item_name' => 'Flower Stand', 'price' => 1200.00],
                    ['item_name' => 'Candle Set', 'price' => 250.00],
                ],
            ],
            [
                'name' => 'Eternal Chapel Solutions',
                'email' => 'sales@eternalsolutions.ph',
                'contact_person' => 'Maria Santos',
                'contact_number' => '09181234567',
                'address' => '456 Chapel Avenue, Makati City, Metro Manila',
                'since' => '2018',
                'items' => [
                    ['item_name' => 'Sound System', 'price' => 15000.00],
                    ['item_name' => 'Office Paper', 'price' => 220.00],
                ],
            ],
            [
                'name' => 'Memorial Essentials Inc',
                'email' => 'support@memorialessentials.ph',
                'contact_person' => 'Carlos Garcia',
                'contact_number' => '09191234567',
                'address' => '789 Heritage Center, BGC, Taguig City',
                'since' => '2020',
                'items' => [
                    ['item_name' => 'Folding Chair', 'price' => 480.00],
                    ['item_name' => 'Candle Set', 'price' => 230.00],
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
