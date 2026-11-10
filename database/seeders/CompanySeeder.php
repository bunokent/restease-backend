<?php

namespace Database\Seeders;

use App\Models\Company;
use Illuminate\Database\Seeder;

class CompanySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        Company::create([
            'company_name' => 'Restease Funeral Services',
            'logo_path' => null,
            'main_color' => '#1e293b',
            'accent_color' => '#2563eb',
            'vision' => 'To be the most trusted funeral service provider in the region.',
            'mission' => 'Providing dignified and compassionate funeral services to families in their time of need.',
            'address' => 'Osmena Avenue, Poblacion Dalaguete, Cebu',
            'phone_number' => '(032) 420-8689',
            'email' => 'info@stwilliamfunerals.com',
        ]);
    }
}
