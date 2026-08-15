<?php

namespace Database\Seeders;

use App\Models\JobType;
use Illuminate\Database\Seeder;

class JobTypeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $jobTypes = [
            'IT Support',
            'Facilities Maintenance',
            'Office Supplies',
            'Equipment Request',
            'Software Installation',
            'Security Access',
            'Vehicle Request',
            'Event Setup',
            'Procurement',
            'Human Resources',
            'Health & Safety',
            'Training & Development',
        ];

        foreach ($jobTypes as $jobTypeName) {
            JobType::create([
                'name' => $jobTypeName,
                'created_at' => now(),
            ]);
        }
    }
}
