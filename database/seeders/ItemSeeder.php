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
                'stock' => 50,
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
                'stock' => 20,
                'details' => [
                    'Decorative flower stand for funeral chapel',
                ],
            ],
            [
                'name' => 'Candle Set',
                'type' => ItemType::Standard->value,
                'unit' => 'set',
                'is_wake_item' => true,
                'stock' => 30,
                'description' => 'Memorial candle set for wake service',
            ],
            [
                'name' => 'Sound System',
                'type' => ItemType::Standard->value,
                'unit' => 'set',
                'is_wake_item' => true,
                'stock' => 10,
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
                'stock' => 40,
                'description' => 'Guest book for wake attendees to sign',
            ],
            [
                'name' => 'Funeral Wreath',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'stock' => 15,
                'description' => 'Fresh flower wreath for funeral service',
            ],
            [
                'name' => 'Register Stand',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => true,
                'stock' => 20,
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

            // ─── Carpenter items ───────────────────────────────────────────
            [
                'name' => 'Lumber Plank',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Kiln-dried lumber plank for casket framing',
            ],
            [
                'name' => 'Plywood Board',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Marine plywood sheet for casket panels',
            ],
            [
                'name' => 'Wood Screw',
                'type' => ItemType::Standard->value,
                'unit' => 'box',
                'is_wake_item' => false,
                'description' => 'Assorted wood screws for casket assembly',
            ],
            [
                'name' => 'Wood Glue',
                'type' => ItemType::Standard->value,
                'unit' => 'bottle',
                'is_wake_item' => false,
                'description' => 'Waterproof wood glue for joinery',
            ],
            [
                'name' => 'Sandpaper',
                'type' => ItemType::Standard->value,
                'unit' => 'pack',
                'is_wake_item' => false,
                'description' => 'Assorted grit sandpaper for surface finishing',
            ],

            // ─── Painter items ─────────────────────────────────────────────
            [
                'name' => 'Enamel Paint',
                'type' => ItemType::Standard->value,
                'unit' => 'gallon',
                'is_wake_item' => false,
                'description' => 'Quick-dry enamel paint for casket finishing',
            ],
            [
                'name' => 'Paint Brush',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Fine-bristle paint brush for detailed work',
            ],
            [
                'name' => 'Paint Roller',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Foam paint roller for broad surface coats',
            ],
            [
                'name' => 'Paint Thinner',
                'type' => ItemType::Standard->value,
                'unit' => 'gallon',
                'is_wake_item' => false,
                'description' => 'Solvent thinner for enamel and lacquer',
            ],
            [
                'name' => 'Primer',
                'type' => ItemType::Standard->value,
                'unit' => 'gallon',
                'is_wake_item' => false,
                'description' => 'Wood primer for sealing bare surfaces',
            ],

            // ─── Designer items ────────────────────────────────────────────
            [
                'name' => 'Upholstery Fabric',
                'type' => ItemType::Standard->value,
                'unit' => 'yard',
                'is_wake_item' => false,
                'description' => 'Premium upholstery fabric for casket lining',
            ],
            [
                'name' => 'Decorative Trim',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Carved decorative trim for casket detailing',
            ],
            [
                'name' => 'Brass Handle',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Polished brass handle for casket hardware',
            ],
            [
                'name' => 'Foam Padding',
                'type' => ItemType::Standard->value,
                'unit' => 'piece',
                'is_wake_item' => false,
                'description' => 'Soft foam padding for interior cushioning',
            ],
            [
                'name' => 'Satin Lining',
                'type' => ItemType::Standard->value,
                'unit' => 'yard',
                'is_wake_item' => false,
                'description' => 'Satin lining cloth for interior finish',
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
                    'stock' => $itemData['stock'] ?? 0,
                ]);
            }
        }
    }
}
