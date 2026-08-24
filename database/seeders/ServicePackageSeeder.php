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

        // Get casket IDs (assuming you have caskets seeded)
        $casketIds = DB::table('caskets')->pluck('id')->toArray();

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
        $packages = [
            [
                'name' => 'Basic Memorial Package',
                'description' => 'Essential memorial services with standard casket and basic inclusions.',
                'price' => 15000.00,
                'base_price' => 12000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'annually', 'one_time_payment'],
                'inclusions' => ['Basic Casket', 'Memorial Service', 'Transportation'],
            ],
            [
                'name' => 'Standard Memorial Package',
                'description' => 'Comprehensive memorial services with premium casket and standard inclusions.',
                'price' => 25000.00,
                'base_price' => 20000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'annually', 'one_time_payment'],
                'inclusions' => ['Premium Casket', 'Memorial Service', 'Transportation', 'Flowers', 'Catering'],
            ],
            [
                'name' => 'Premium Memorial Package',
                'description' => 'Complete memorial services with luxury casket and premium inclusions.',
                'price' => 45000.00,
                'base_price' => 35000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'annually', 'one_time_payment'],
                'inclusions' => ['Luxury Casket', 'Memorial Service', 'Transportation', 'Flowers', 'Catering', 'Audio-Visual', 'Event Hall'],
            ],
            [
                'name' => 'Cremation Package',
                'description' => 'Complete cremation services with urn and memorial inclusions.',
                'price' => 18000.00,
                'base_price' => 15000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'one_time_payment'],
                'inclusions' => ['Cremation Urn', 'Cremation Service', 'Transportation', 'Memorial Service'],
            ],
            [
                'name' => 'Eco-Friendly Package',
                'description' => 'Environmentally conscious memorial services with biodegradable materials.',
                'price' => 20000.00,
                'base_price' => 16000.00,
                'available_payment_frequencies' => ['annually', 'one_time_payment'],
                'inclusions' => ['Biodegradable Casket', 'Eco-Friendly Service', 'Transportation'],
            ],
            [
                'name' => 'Pre-Need Package',
                'description' => 'Pre-planned memorial services with flexible payment options.',
                'price' => 30000.00,
                'base_price' => 25000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'annually'],
                'inclusions' => ['Standard Casket', 'Memorial Service', 'Transportation', 'Flowers'],
            ],
            [
                'name' => 'Deluxe Memorial Package',
                'description' => 'All-inclusive deluxe memorial services with complete amenities.',
                'price' => 65000.00,
                'base_price' => 50000.00,
                'available_payment_frequencies' => ['monthly', 'quarterly', 'annually', 'one_time_payment'],
                'inclusions' => ['Luxury Casket', 'Memorial Service', 'Transportation', 'Flowers',
                    'Catering', 'Audio-Visual', 'Event Hall', 'Hotel Accommodation', 'Memorial Video'],
            ],
        ];

        foreach ($packages as $index => $packageData) {
            // Assign a casket ID (cycle through available caskets)
            $casketId = $casketIds[$index % count($casketIds)];

            // Get inclusion names for this package
            $packageInclusions = $packageData['inclusions'];
            unset($packageData['inclusions']);

            // Create the service package
            $packageId = DB::table('service_packages')->insertGetId([
                'casket_id' => $casketId,
                'name' => $packageData['name'],
                'description' => $packageData['description'],
                'status' => 'active',
                'available_payment_frequencies' => json_encode($packageData['available_payment_frequencies']),
                'price' => $packageData['price'],
                'base_price' => $packageData['base_price'],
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
