<?php

namespace Database\Seeders;

use App\Models\Client;
use App\Models\Review;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $clients = Client::where('status', 'active')->get();

        if ($clients->isEmpty()) {
            $this->command->error('No active clients found. Please run the ClientSeeder first.');

            return;
        }

        // Every client can leave at most one review (client_id is unique).
        // Seed a review for a random subset of clients so the landing page
        // has a realistic mix of ratings and comments.
        $seedCount = fake()->numberBetween((int) ceil($clients->count() * 0.6), $clients->count());
        $selectedClients = $clients->random($seedCount);

        $comments = [
            'The compassion and professionalism shown by the staff during our difficult time was truly remarkable. They guided us through every step with grace.',
            "Went above and beyond to create a beautiful memorial that truly captured my husband's spirit. We are forever grateful.",
            'Attention to detail and genuine care made a difficult process manageable. I highly recommend their services to any family.',
            'From the first consultation to the final arrangements, everything was handled with dignity and respect.',
            'The team was attentive, patient, and made sure all our wishes were honored. Thank you for your support.',
            'A deeply caring team that treated our loved one with the utmost respect throughout the entire process.',
            'Everything was seamless and well-coordinated. We felt supported every step of the way.',
            'Professional, kind, and understanding during the hardest time our family has faced.',
            'Would recommend this funeral home to anyone looking for respectful and dignified service.',
            'Truly exceptional care. The staff made a painful experience as comfortable as possible.',
        ];

        $ratings = [5, 5, 5, 4, 4, 4, 3, 3, 2]; // weighted toward positive reviews

        DB::transaction(function () use ($selectedClients, $comments, $ratings) {
            foreach ($selectedClients as $client) {
                Review::create([
                    'client_id' => $client->id,
                    'rating' => fake()->randomElement($ratings),
                    'comment' => fake()->randomElement($comments),
                ]);
            }
        });

        $this->command->info('Reviews seeded successfully!');
        $this->command->info('Total: '.$seedCount.' reviews');
    }
}
