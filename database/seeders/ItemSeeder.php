<?php

namespace Database\Seeders;

use App\Actions\GenerateSerialNumber;
use App\Enums\ItemType;
use App\Models\Item;
use App\Models\ItemDetail;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class ItemSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $items = [
            [
                'name' => 'Laptop Pro',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'details' => [
                    'High-performance laptop with 16GB RAM and 512GB SSD',
                    'Processor: Intel Core i7-1260P (12th Gen)',
                    'Display: 14-inch 4K IPS, 400 nits',
                    'Battery: up to 12 hours of use',
                    'Ports: 2x USB-C, 1x HDMI, 1x SD card reader',
                ],
            ],
            [
                'name' => 'Office Chair',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'details' => [
                    'Ergonomic office chair with lumbar support',
                    'Adjustable seat height and armrests',
                    'Breathable mesh backrest',
                    'Weight capacity: 120 kg',
                ],
            ],
            [
                'name' => 'Desk Lamp',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'details' => [
                    'LED desk lamp with adjustable brightness',
                    'Colour temperature: 2700K–6500K',
                    'Touch controls with memory function',
                ],
            ],
            [
                'name' => 'Wireless Mouse',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Bluetooth wireless mouse with ergonomic design', // single detail
            ],
            [
                'name' => 'Mechanical Keyboard',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Mechanical keyboard with RGB backlighting', // single detail
            ],
            [
                'name' => 'Standing Desk',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'details' => [
                    'Height-adjustable standing desk with electric motor',
                    'Range: 60 cm – 125 cm',
                    'Memory presets: 4 positions',
                    'Max load: 80 kg',
                ],
            ],
            [
                'name' => 'USB-C Cable',
                'type' => ItemType::Consumable->value,
                'unit' => 'meter',
                'description' => 'USB-C to USB-C charging cable, 2 meters',
            ],
            [
                'name' => 'Monitor Stand',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'description' => 'Adjustable monitor stand for dual monitors',
            ],
            [
                'name' => 'Wireless Charger',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Qi wireless charging pad for smartphones',
            ],
            [
                'name' => 'Shelf',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Wall-mounted shelf for office storage',
            ],
        ];

        foreach ($items as $itemData) {
            $item = Item::create([
                'id' => Str::uuid(),
                'name' => $itemData['name'],
                'type' => $itemData['type'],
                'unit' => $itemData['unit'],
                'created_at' => now(),
            ]);

            // If 'details' is set, use it; otherwise fall back to a single 'description'
            $descriptions = $itemData['details'] ?? [$itemData['description'] ?? ''];

            foreach ($descriptions as $desc) {
                ItemDetail::create([
                    'item_id' => $item->id,
                    'serial_number' => app(GenerateSerialNumber::class)->execute(),
                    'description' => $desc,
                    'stock' => 0,
                ]);
            }
        }
    }
}
