<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ServicePackageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // First, ensure you have caskets and inclusions data
        // You might want to create CasketSeeder and InclusionSeeder first

        // Get casket IDs and their prices (casket price is needed to compute base_price)
        $casketPrices = DB::table('caskets')->pluck('price', 'id')->toArray();
        $casketIds = array_keys($casketPrices);

        // If no caskets exist, create some dummy ones or skip
        if (empty($casketIds)) {
            $this->command->warn('No caskets found. Please run CasketSeeder first.');

            return;
        }

        // Get inclusion IDs
        $inclusionIds = DB::table('inclusions')->pluck('id')->toArray();

        // If no inclusions exist, create some dummy ones
        if (empty($inclusionIds)) {
            $inclusionIds = $this->createDefaultInclusions();
        }

        // Define service packages
        //
        // base_price_input: the value typed in the Base Price field.
        //   Stored base_price = casket price + base_price_input
        // discount: percentage taken off the stored base_price to get the
        //   final package price. Stored price = base_price * (1 - discount/100)
        $packages = [
            [
                'name' => 'Basic Memorial Package',
                'description' => 'Essential memorial services with standard casket and basic inclusions.',
                'base_price_input' => 12000.00,
                'discount' => 0,
                'available_payment_frequencies' => ['monthly', 'one_time_payment'],
                'inclusions' => ['Basic Casket', 'Memorial Service', 'Transportation'],
            ],
            [
                'name' => 'Standard Memorial Package',
                'description' => 'Comprehensive memorial services with premium casket and standard inclusions.',
                'base_price_input' => 20000.00,
                'discount' => 5,
                'available_payment_frequencies' => ['monthly', 'one_time_payment'],
                'inclusions' => ['Premium Casket', 'Memorial Service', 'Transportation', 'Flowers', 'Catering'],
            ],
            [
                'name' => 'Premium Memorial Package',
                'description' => 'Complete memorial services with luxury casket and premium inclusions.',
                'base_price_input' => 35000.00,
                'discount' => 10,
                'available_payment_frequencies' => ['monthly', 'one_time_payment'],
                'inclusions' => ['Luxury Casket', 'Memorial Service', 'Transportation', 'Flowers', 'Catering', 'Audio-Visual', 'Event Hall'],
            ],
            [
                'name' => 'Cremation Package',
                'description' => 'Complete cremation services with urn and memorial inclusions.',
                'base_price_input' => 15000.00,
                'discount' => 0,
                'available_payment_frequencies' => ['monthly', 'one_time_payment'],
                'inclusions' => ['Cremation Urn', 'Cremation Service', 'Transportation', 'Memorial Service'],
                // Cremation-only package: no casket, cremation is included.
                'includes_cremation' => true,
            ],
            [
                'name' => 'Eco-Friendly Package',
                'description' => 'Environmentally conscious memorial services with biodegradable materials.',
                'base_price_input' => 16000.00,
                'discount' => 0,
                'available_payment_frequencies' => ['one_time_payment'],
                'inclusions' => ['Biodegradable Casket', 'Eco-Friendly Service', 'Transportation'],
            ],
            [
                'name' => 'Pre-Need Package',
                'description' => 'Pre-planned memorial services with flexible payment options.',
                'base_price_input' => 25000.00,
                'discount' => 7,
                'available_payment_frequencies' => ['monthly'],
                'inclusions' => ['Standard Casket', 'Memorial Service', 'Transportation', 'Flowers'],
            ],
            [
                'name' => 'Deluxe Memorial Package',
                'description' => 'All-inclusive deluxe memorial services with complete amenities.',
                'base_price_input' => 50000.00,
                'discount' => 12,
                'available_payment_frequencies' => ['monthly', 'one_time_payment'],
                'inclusions' => ['Luxury Casket', 'Memorial Service', 'Transportation', 'Flowers',
                    'Catering', 'Audio-Visual', 'Event Hall', 'Hotel Accommodation', 'Memorial Video'],
            ],
        ];

        foreach ($packages as $index => $packageData) {
            // Cremation-only packages have no casket: nothing is deducted from
            // casket stock and the base price is just the typed amount.
            $includesCremation = (bool) ($packageData['includes_cremation'] ?? false);

            // Assign a casket ID (cycle through available caskets)
            $casketId = $includesCremation
                ? null
                : $casketIds[$index % count($casketIds)];
            $casketPrice = $casketId !== null ? ($casketPrices[$casketId] ?? 0) : 0;

            // Get inclusion names for this package
            $packageInclusions = $packageData['inclusions'];
            unset($packageData['inclusions']);

            // base_price = casket price + inputted base price
            $basePrice = $casketPrice + $packageData['base_price_input'];

            // price = base_price - discount(percent) → final price after discount
            $price = $basePrice * (1 - $packageData['discount'] / 100);

            // Create the service package
            $packageId = DB::table('service_packages')->insertGetId([
                'casket_id' => $casketId,
                'name' => $packageData['name'],
                'description' => $packageData['description'],
                'status' => 'active',
                'available_payment_frequencies' => json_encode($packageData['available_payment_frequencies']),
                'price' => round($price, 2),
                'base_price' => round($basePrice, 2),
                'discount' => $packageData['discount'],
                'includes_cremation' => $includesCremation,
                'created_at' => now(),
            ]);

            // Attach inclusions to the package
            $this->attachInclusionsToPackage($packageId, $packageInclusions, $inclusionIds);
        }
    }

    /**
     * Create default inclusions if none exist
     */
    private function createDefaultInclusions(): array
    {
        $defaultInclusions = [
            'Basic Casket',
            'Premium Casket',
            'Luxury Casket',
            'Biodegradable Casket',
            'Cremation Urn',
            'Memorial Service',
            'Transportation',
            'Flowers',
            'Catering',
            'Audio-Visual',
            'Event Hall',
            'Hotel Accommodation',
            'Memorial Video',
            'Cremation Service',
            'Eco-Friendly Service',
        ];

        $inclusionIds = [];
        foreach ($defaultInclusions as $inclusion) {
            $id = DB::table('inclusions')->insertGetId([
                'name' => $inclusion,
                'description' => $inclusion.' inclusion for memorial packages',
                'created_at' => now(),
            ]);
            $inclusionIds[] = $id;
        }

        return $inclusionIds;
    }

    /**
     * Attach inclusions to a service package
     */
    private function attachInclusionsToPackage(int $packageId, array $inclusionNames, array $availableInclusionIds): void
    {
        // Get inclusion IDs based on names (or create new ones if not found)
        $inclusionIds = [];

        foreach ($inclusionNames as $name) {
            // Try to find existing inclusion by name
            $existing = DB::table('inclusions')
                ->where('name', $name)
                ->first();

            if ($existing) {
                $inclusionIds[] = $existing->id;
            } else {
                // Create new inclusion if it doesn't exist
                $id = DB::table('inclusions')->insertGetId([
                    'name' => $name,
                    'description' => $name.' inclusion for memorial packages',
                    'created_at' => now(),
                ]);
                $inclusionIds[] = $id;
            }
        }

        // Attach inclusions to the package
        foreach ($inclusionIds as $inclusionId) {
            DB::table('service_package_inclusions')->insert([
                'inclusion_id' => $inclusionId,
                'service_package_id' => $packageId,
            ]);
        }
    }
}
