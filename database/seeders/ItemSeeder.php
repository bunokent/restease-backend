<?php

namespace Database\Seeders;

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
                'description' => 'High-performance laptop with 16GB RAM and 512GB SSD'
            ],
            [
                'name' => 'Office Chair',
                'type' =>  ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Ergonomic office chair with lumbar support'
            ],
            [
                'name' => 'Desk Lamp',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'description' => 'LED desk lamp with adjustable brightness'
            ],
            [
                'name' => 'Wireless Mouse',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Bluetooth wireless mouse with ergonomic design'
            ],
            [
                'name' => 'Mechanical Keyboard',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Mechanical keyboard with RGB backlighting'
            ],
            [
                'name' => 'Standing Desk',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'description' => 'Height-adjustable standing desk with electric motor'
            ],
            [
                'name' => 'USB-C Cable',
                'type' => ItemType::Consumable->value,
                'unit' => 'meter',
                'description' => 'USB-C to USB-C charging cable, 2 meters'
            ],
            [
                'name' => 'Monitor Stand',
                'type' => ItemType::Consumable->value,
                'unit' => 'piece',
                'description' => 'Adjustable monitor stand for dual monitors'
            ],
            [
                'name' => 'Wireless Charger',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Qi wireless charging pad for smartphones'
            ],
            [
                'name' => 'Shelf',
                'type' => ItemType::Fixed->value,
                'unit' => 'piece',
                'description' => 'Wall-mounted shelf for office storage'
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

            ItemDetail::create([
                'item_id' => $item->id,
                'description' => $itemData['description'],
            ]);
        }
    }
}
