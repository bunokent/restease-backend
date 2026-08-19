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
            // Premium Wooden Caskets
            [
                'type' => 'Premium Mahogany Casket',
                'color' => 'Deep Mahogany',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 45000.00,
            ],
            [
                'type' => 'Exotic Teak Wood Casket',
                'color' => 'Golden Teak',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 52000.00,
            ],
            [
                'type' => 'Rosewood Casket',
                'color' => 'Dark Rosewood',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 38000.00,
            ],
            [
                'type' => 'Oak Wood Casket with Velvet Interior',
                'color' => 'Honey Oak',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 32000.00,
            ],
            [
                'type' => 'Cherry Wood Casket with Brass Hardware',
                'color' => 'Rich Cherry',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 36000.00,
            ],

            // Luxury Metal Caskets
            [
                'type' => 'Solid Bronze Casket with Gold Accents',
                'color' => 'Antique Bronze',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 95000.00,
            ],
            [
                'type' => 'Copper Casket with Silver Trim',
                'color' => 'Polished Copper',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 55000.00,
            ],
            [
                'type' => 'Stainless Steel Casket with Mirror Finish',
                'color' => 'Silver Mirror',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 42000.00,
            ],
            [
                'type' => 'Titanium Casket',
                'color' => 'Titanium Silver',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 68000.00,
            ],
            [
                'type' => '24K Gold Plated Casket',
                'color' => 'Pure Gold',
                'size' => 'Oversized (80" x 26" x 14")',
                'price' => 120000.00,
            ],

            // Eco-Friendly/Biodegradable
            [
                'type' => 'Handcrafted Bamboo Casket',
                'color' => 'Natural Bamboo',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 20000.00,
            ],
            [
                'type' => 'Palm Leaf Casket',
                'color' => 'Natural Green',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 15000.00,
            ],
            [
                'type' => 'Recycled Cardboard Casket',
                'color' => 'Eco Brown',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 7000.00,
            ],
            [
                'type' => 'Organic Cotton Casket',
                'color' => 'Natural White',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 14000.00,
            ],
            [
                'type' => 'Willow Wicker Casket',
                'color' => 'Natural Willow',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 18000.00,
            ],

            // Children's Caskets
            [
                'type' => 'Baby Angel Casket',
                'color' => 'White with Gold Accents',
                'size' => 'Infant (28" x 12" x 8")',
                'price' => 7500.00,
            ],
            [
                'type' => 'Child\'s Prayer Casket',
                'color' => 'Soft Pink',
                'size' => 'Child (44" x 16" x 10")',
                'price' => 11000.00,
            ],
            [
                'type' => 'Youth\'s Hope Casket',
                'color' => 'Sky Blue',
                'size' => 'Youth (58" x 20" x 12")',
                'price' => 16000.00,
            ],
            [
                'type' => 'Teen Memorial Casket',
                'color' => 'White with Silver Trim',
                'size' => 'Teen (64" x 22" x 12")',
                'price' => 20000.00,
            ],

            // Traditional/Classic
            [
                'type' => 'Classic Mahogany Casket',
                'color' => 'Dark Mahogany',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 28000.00,
            ],
            [
                'type' => 'Traditional Pine Casket',
                'color' => 'Natural Pine',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 12000.00,
            ],
            [
                'type' => 'Classic Metal Casket',
                'color' => 'Silver Gray',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 25000.00,
            ],
            [
                'type' => 'Traditional Walnut Casket',
                'color' => 'Dark Walnut',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 30000.00,
            ],

            // Specialty Caskets
            [
                'type' => 'Military Honor Casket',
                'color' => 'Flag Blue',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 38000.00,
            ],
            [
                'type' => 'Veteran\'s Memorial Casket',
                'color' => 'Olive Green',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 35000.00,
            ],
            [
                'type' => 'Firefighter\'s Tribute Casket',
                'color' => 'Red with Gold Trim',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 34000.00,
            ],
            [
                'type' => 'Law Enforcement Memorial Casket',
                'color' => 'Navy Blue',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 34000.00,
            ],

            // Cremation Urns
            [
                'type' => 'Classic Brass Urn',
                'color' => 'Polished Brass',
                'size' => 'Standard (8" x 8" x 8")',
                'price' => 4500.00,
            ],
            [
                'type' => 'Marble Finish Urn',
                'color' => 'White Marble',
                'size' => 'Standard (10" x 10" x 10")',
                'price' => 6500.00,
            ],
            [
                'type' => 'Wooden Urn',
                'color' => 'Dark Walnut',
                'size' => 'Standard (8" x 8" x 8")',
                'price' => 3800.00,
            ],
            [
                'type' => 'Celestial Urn',
                'color' => 'Star Gold',
                'size' => 'Standard (9" x 9" x 9")',
                'price' => 5800.00,
            ],
            [
                'type' => 'Biodegradable Urn',
                'color' => 'Eco Green',
                'size' => 'Standard (8" x 8" x 8")',
                'price' => 3500.00,
            ],
            [
                'type' => 'Premium Crystal Urn',
                'color' => 'Clear Crystal',
                'size' => 'Standard (10" x 10" x 10")',
                'price' => 8500.00,
            ],

            // Custom/Special Order
            [
                'type' => 'Custom Design Casket',
                'color' => 'Custom Selectable',
                'size' => 'Custom (up to 84" x 28" x 16")',
                'price' => 95000.00,
            ],
            [
                'type' => 'Artisan Handcrafted Casket',
                'color' => 'Natural Wood',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 65000.00,
            ],
            [
                'type' => 'Glass Panel Casket',
                'color' => 'Clear Glass',
                'size' => 'Standard (78" x 24" x 12")',
                'price' => 48000.00,
            ],
        ];

        DB::transaction(function () use ($caskets) {
            foreach ($caskets as $casketData) {
                Casket::create([
                    'type' => $casketData['type'],
                    'color' => $casketData['color'],
                    'size' => $casketData['size'],
                    'price' => $casketData['price'],
                    'created_at' => now()->subDays(rand(1, 60)),
                    'updated_at' => now(),
                ]);
            }
        });

        $this->command->info('✅ Created '.count($caskets).' caskets with various types and prices.');
    }
}
