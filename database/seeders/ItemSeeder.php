<?php

namespace Database\Seeders;

use App\Actions\GenerateItemNumber;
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
                'name' => 'Folding Chair',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'details' => [
                    'Standard folding chair for wake use',
                    'Metal frame with cushioned seat',
                ],
            ],
            [
                'name' => 'Flower Stand',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'details' => [
                    'Decorative flower stand for funeral chapel',
                ],
            ],
            [
                'name' => 'Candle Set',
                'type' => ItemType::Standard->value,
                'unit' => 'set',
                'is_wake_item' => true,
                'description' => 'Memorial candle set for wake service',
            ],
            [
                'name' => 'Sound System',
                'type' => ItemType::Standard->value,
                'unit' => 'set',
                'is_wake_item' => true,
                'description' => 'Portable PA system for chapel use',
            ],
            [
                'name' => 'Office Paper',
                'type' => ItemType::Standard->value,
                'unit' => 'ream',
                'is_wake_item' => false,
                'description' => 'A4 bond paper for office documentation',
            ],
            [
                'name' => 'Condolence Book',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'description' => 'Guest book for wake attendees to sign',
            ],
            [
                'name' => 'Funeral Wreath',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'description' => 'Fresh flower wreath for funeral service',
            ],
            [
                'name' => 'Register Stand',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'description' => 'Stand for condolence book at chapel entrance',
            ],
            [
                'name' => 'Ballpoint Pen',
                'type' => ItemType::Standard->value,
                'unit' => 'box',
                'is_wake_item' => false,
                'description' => 'Box of black ballpoint pens for office use',
            ],
            [
                'name' => 'Cleaning Supplies Set',
                'type' => ItemType::Standard->value,
                'unit' => 'set',
                'is_wake_item' => false,
                'description' => 'Sanitation and cleaning supplies for facilities',
            ],
        ];

        foreach ($items as $itemData) {
            $item = Item::create([
                'id' => Str::uuid(),
                'name' => $itemData['name'],
                'type' => $itemData['type'],
                'unit' => $itemData['unit'],
                'is_wake_item' => $itemData['is_wake_item'] ?? false,
                'created_at' => now(),
            ]);

            $descriptions = $itemData['details'] ?? [$itemData['description'] ?? ''];

            foreach ($descriptions as $desc) {
                ItemDetail::create([
                    'item_id' => $item->id,
                    'item_number' => app(GenerateItemNumber::class)->execute(),
                    'description' => $desc,
                    'stock' => 10,
                ]);
            }
        }
    }
}
