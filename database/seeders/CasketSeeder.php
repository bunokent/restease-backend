<?php

namespace Database\Seeders;

use App\Models\Casket;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class CasketSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        $caskets = [
            // ==========================================
            // MANUFACTURED CASKETS (is_purchasable = false)
            // ==========================================
            [
                'type' => 'Premium Mahogany Casket',
                'color' => 'Deep Mahogany',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 45000.00,
                'stock' => 5,
                'is_purchasable' => false,
                'mfg_point' => 2, // Needs manufacturing if stock drops below 2
            ],
            [
                'type' => 'Exotic Teak Wood Casket',
                'color' => 'Golden Teak',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 52000.00,
                'stock' => 2, // Low stock (Orange)
                'is_purchasable' => false,
                'mfg_point' => 3,
            ],
            [
                'type' => 'Rosewood Casket',
                'color' => 'Dark Rosewood',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 38000.00,
                'stock' => 12, // Out of stock (Red)
                'is_purchasable' => false,
                'mfg_point' => 1,
            ],
            [
                'type' => 'Oak Wood Casket with Velvet Interior',
                'color' => 'Honey Oak',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 32000.00,
                'stock' => 8,
                'is_purchasable' => false,
                'mfg_point' => 2,
            ],
            [
                'type' => 'Cherry Wood Casket with Brass Hardware',
                'color' => 'Rich Cherry',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 36000.00,
                'stock' => 4,
                'is_purchasable' => false,
                'mfg_point' => 2,
            ],
            [
                'type' => 'Custom Design Casket',
                'color' => 'Custom Selectable',
                'size' => 'Custom (up to 84" x 28" x 16")',
                'price' => 95000.00,
                'stock' => 12,
                'is_purchasable' => false,
                'mfg_point' => 1,
            ],
            [
                'type' => 'Artisan Handcrafted Casket',
                'color' => 'Natural Wood',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 65000.00,
                'stock' => 2,
                'is_purchasable' => false,
                'mfg_point' => 1,
            ],

            // ==========================================
            // IMPORTED CASKETS (is_purchasable = true)
            // ==========================================
            [
                'type' => 'Solid Bronze Casket with Gold Accents',
                'color' => 'Antique Bronze',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 95000.00,
                'stock' => 12,
                'is_purchasable' => true,
                'mfg_point' => 0, // Imported, so mfg_point is 0
            ],
            [
                'type' => 'Copper Casket with Silver Trim',
                'color' => 'Polished Copper',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 55000.00,
                'stock' => 3,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Stainless Steel Casket with Mirror Finish',
                'color' => 'Silver Mirror',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 42000.00,
                'stock' => 10, // Out of stock
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Titanium Casket',
                'color' => 'Titanium Silver',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 68000.00,
                'stock' => 6,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => '24K Gold Plated Casket',
                'color' => 'Pure Gold',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 120000.00,
                'stock' => 10,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Handcrafted Bamboo Casket',
                'color' => 'Natural Bamboo',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 20000.00,
                'stock' => 15,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Palm Leaf Casket',
                'color' => 'Natural Green',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 15000.00,
                'stock' => 80,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Recycled Cardboard Casket',
                'color' => 'Eco Brown',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 7000.00,
                'stock' => 20,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Organic Cotton Casket',
                'color' => 'Natural White',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 14000.00,
                'stock' => 10,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Willow Wicker Casket',
                'color' => 'Natural Willow',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 18000.00,
                'stock' => 5,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Baby Angel Casket',
                'color' => 'White with Gold Accents',
                'size' => 'Infant (28" x 12" x 8")',
                'price' => 7500.00,
                'stock' => 4,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Child\'s Prayer Casket',
                'color' => 'Soft Pink',
                'size' => 'Child (44" x 16" x 10")',
                'price' => 11000.00,
                'stock' => 10,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Youth\'s Hope Casket',
                'color' => 'Sky Blue',
                'size' => 'Youth (58" x 20" x 12")',
                'price' => 16000.00,
                'stock' => 19,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Traditional Pine Casket',
                'color' => 'Natural Pine',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 12000.00,
                'stock' => 12,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Classic Brass Urn',
                'color' => 'Polished Brass',
                'size' => 'Standard (8" x 8" x 8")',
                'price' => 4500.00,
                'stock' => 30,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Marble Finish Urn',
                'color' => 'White Marble',
                'size' => 'Standard (10" x 10" x 10")',
                'price' => 6500.00,
                'stock' => 15,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Wooden Urn',
                'color' => 'Dark Walnut',
                'size' => 'Standard (8" x 8" x 8")',
                'price' => 3800.00,
                'stock' => 12,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
            [
                'type' => 'Premium Crystal Urn',
                'color' => 'Clear Crystal',
                'size' => 'Standard (10" x 10" x 10")',
                'price' => 8500.00,
                'stock' => 22,
                'is_purchasable' => true,
                'mfg_point' => 0,
            ],
        ];

        DB::transaction(function () use ($caskets) {
            foreach ($caskets as $casketData) {
                Casket::create([
                    'type' => $casketData['type'],
                    'color' => $casketData['color'],
                    'size' => $casketData['size'],
                    'price' => $casketData['price'],
                    'stock' => $casketData['stock'],
                    'is_purchasable' => $casketData['is_purchasable'],
                    'mfg_point' => $casketData['mfg_point'],
                    'created_at' => now()->subDays(rand(1, 60)),
                    'updated_at' => now(),
                ]);
            }
        });
    }
}
