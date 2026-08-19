<?php

namespace Database\Seeders;

use App\Models\Casket;
use App\Models\Inclusion;
use App\Models\ServicePackage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Throwable;

class ServicePackageSeeder extends Seeder
{
    /**
     * Run the database seeds.
     *
     * @throws Throwable
     */
    public function run(): void
    {
        $caskets = Casket::all();

        if ($caskets->isEmpty()) {
            $this->command->error('No caskets found. Please run CasketSeeder first.');

            return;
        }

        $packageNames = [
            'Diamond Memorial Plan',
            'Golden Service Package',
            'Pearl Family Plan',
            'Eternal Peace Package',
            'Serenity Memorial',
            'Tranquil Service Plan',
            'Everlasting Package',
            'Divine Memorial',
            'Sacred Heritage Plan',
            'Legacy of Love Package',
        ];

        $descriptions = [
            'Premium memorial services with lifetime support',
            'Comprehensive funeral planning and execution',
            'Complete family memorial and legacy preservation',
            'Peaceful and serene memorial arrangements',
            'Full-service funeral and memorial coordination',
            'Professional funeral services with dignity',
            'Comprehensive end-of-life planning',
            'Complete funeral arrangements and support',
        ];

        $paymentFrequencies = ['monthly', 'quarterly', 'annually', 'one_time'];
        $statuses = ['active', 'inactive'];

        DB::transaction(function () use ($caskets, $packageNames, $descriptions, $paymentFrequencies, $statuses) {
            // Create 15 random packages
            for ($i = 0; $i < 15; $i++) {
                $casket = $caskets->random();
                $numberOfInclusions = rand(3, 8);

                $price = rand(80000, 500000);
                $basePrice = $price * (rand(75, 90) / 100);

                $servicePackage = ServicePackage::create([
                    'casket_id' => $casket->id,
                    'name' => $packageNames[array_rand($packageNames)].' '.($i + 1),
                    'description' => $descriptions[array_rand($descriptions)],
                    'status' => $statuses[array_rand($statuses)],
                    'terms' => 'Valid for '.rand(1, 10).' years. '.
                        (rand(0, 1) ? 'Transferable' : 'Non-transferable').
                        ' to family members.',
                    'payment_frequency' => $paymentFrequencies[array_rand($paymentFrequencies)],
                    'price' => $price,
                    'base_price' => round($basePrice, 2),
                    'created_at' => now()->subDays(rand(1, 90)),
                ]);

                // Create random inclusions
                $inclusionNames = [
                    'Casket Selection',
                    'Floral Arrangements',
                    'Memorial Service',
                    'Documentation',
                    'Transportation',
                    'Catering',
                    'Venue',
                    'Music',
                    'Video Production',
                    'Eulogy Services',
                    'Memorial Keepsakes',
                    'Security',
                    'Parking',
                    'Guest Book',
                    'Program Printing',
                    'Live Streaming',
                    'Priest/Minister',
                    'Burial Site',
                    'Grave Marker',
                    'Maintenance Plan',
                ];

                for ($j = 0; $j < $numberOfInclusions; $j++) {
                    $name = $inclusionNames[array_rand($inclusionNames)];

                    Inclusion::create([
                        'service_package_id' => $servicePackage->id,
                        'name' => $name,
                        'description' => $this->getInclusionDescription($name),
                        'created_at' => now()->subDays(rand(1, 30)),
                    ]);
                }

                $this->command->info("Created package: {$servicePackage->name} with {$numberOfInclusions} inclusions");
            }
        });
    }

    private function getInclusionDescription($name): string
    {
        $descriptions = [
            'Casket Selection' => 'Choice of premium caskets with various finishes',
            'Floral Arrangements' => 'Custom floral designs for the service',
            'Memorial Service' => 'Complete memorial service coordination',
            'Documentation' => 'Processing of all legal documents',
            'Transportation' => 'Professional transportation services',
            'Catering' => 'Food and beverage services for guests',
            'Venue' => 'Memorial venue rental and setup',
            'Music' => 'Live or recorded music services',
            'Video Production' => 'Professional video production and editing',
            'Eulogy Services' => 'Professional eulogy and speech services',
            'Memorial Keepsakes' => 'Custom memorial keepsakes for family',
            'Security' => 'Security services for the event',
            'Parking' => 'Parking arrangements for guests',
            'Guest Book' => 'Premium guest book and signing services',
            'Program Printing' => 'Custom memorial program printing',
            'Live Streaming' => 'Live streaming services for remote attendees',
            'Priest/Minister' => 'Religious officiant services',
            'Burial Site' => 'Burial site selection and preparation',
            'Grave Marker' => 'Custom grave marker design and installation',
            'Maintenance Plan' => 'Long-term memorial site maintenance',
        ];

        return $descriptions[$name] ?? "Professional {$name} services";
    }
}
