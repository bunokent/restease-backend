<?php

namespace Database\Seeders;

use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\Role;
use App\Models\ServicePackage;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Throwable;

class ClientSeeder extends Seeder
{
    /**
     * @throws Throwable
     */
    public function run(): void
    {
        DB::transaction(function () {
            // 1. Get or create a service package
            $servicePackage = ServicePackage::first();

            // 2. Generate client data
            $sex = fake()->randomElement(['male', 'female']);
            $firstName = fake()->firstName($sex);
            $lastName = fake()->lastName();
            $email = 'client@gmail.com'; // fixed for consistency

            // 3. Create User
            $user = User::create([
                'id' => Str::uuid(),
                'email' => $email,
                'password' => Hash::make('123'),
                'email_verified_at' => now(),
                'active_role' => null,
            ]);

            // 4. Assign client role to the user with default = true
            $clientRole = Role::where('name', 'client')->first();

            if ($clientRole) {
                // Attach the role with default flag set to true
                $user->roles()->attach($clientRole->id, ['default' => true]);

            } else {
                $this->command->error('"client" role not found. Please run the role seeder first.');
                throw new \Exception('Client role does not exist in the database.');
            }

            // 5. Update user's active_role to 'client'
            $user->update(['active_role' => 'client']);

            // 6. Create Client
            $client = Client::create([
                'user_id' => $user->id,
                'f_name' => $firstName,
                'l_name' => $lastName,
                'm_name' => fake()->lastName(),
                'sex' => $sex,
                'dob' => fake()->date('Y-m-d', '2005-01-01'), // at least 18 years old
                'address' => fake()->address(),
                'contact_number' => '09171234567',
                'email' => $email,
                'civil_status' => fake()->randomElement(['single', 'married', 'widowed']),
            ]);

            // 7. Create ClientPackage
            $quantity = 1;
            $totalAmount = $servicePackage->price * $quantity;

            $clientPackage = ClientPackage::create([
                'client_id' => $client->id,
                'service_package_id' => $servicePackage->id,
                'quantity' => $quantity,
                'status' => 'active',
            ]);

            // 8. Define payment parameters
            $modeOfPayment = 'monthly'; // or fake()->randomElement(['monthly','annually','quarterly','one_time_payment'])
            $installmentTerm = 1; // 1 year
            $paymentStartDate = now()->toDateString();

            // Calculate amount per installment and payment end date
            [$amountPerInstallment, $paymentEndDate] = $this->calculatePaymentDetails(
                $totalAmount,
                $modeOfPayment,
                $installmentTerm,
                $paymentStartDate
            );

            // 9. Create ClientPackageDetail
            $clientPackageDetail = ClientPackageDetail::create([
                'client_package_id' => $clientPackage->id,
                'installment_term' => $installmentTerm,
                'total_amount' => $totalAmount,
                'amount_per_installment' => $amountPerInstallment,
                'mode_of_payment' => $modeOfPayment,
                'payment_status' => 'pending',
                'service_status' => 'pending',
                'service_start_date' => $paymentStartDate, // using same for simplicity
                'service_end_date' => Carbon::parse($paymentStartDate)->addYear()->toDateString(),
                'payment_start_date' => $paymentStartDate,
                'payment_end_date' => $paymentEndDate,
            ]);

            // 10. Create Beneficiaries (at least 1)
            $beneficiaries = [
                [
                    'name' => fake()->name(),
                    'beneficiary_birthdate' => fake()->date('Y-m-d', '2010-01-01'),
                    'beneficiary_relationship' => fake()->randomElement(['spouse', 'child', 'parent']),
                ],
                [
                    'name' => fake()->name(),
                    'beneficiary_birthdate' => fake()->date('Y-m-d', '2015-01-01'),
                    'beneficiary_relationship' => fake()->randomElement(['spouse', 'child', 'parent']),
                ],
            ];

            foreach ($beneficiaries as $beneficiaryData) {
                Beneficiary::create(array_merge(
                    $beneficiaryData,
                    ['client_package_detail_id' => $clientPackageDetail->id]
                ));
            }
        });
    }

    /**
     * Calculate amount per installment and payment end date.
     */
    private function calculatePaymentDetails(
        float $totalAmount,
        string $modeOfPayment,
        ?int $installmentTerm,
        string $paymentStartDate
    ): array {
        $start = Carbon::parse($paymentStartDate);

        switch ($modeOfPayment) {
            case 'one_time_payment':
                $amountPerInstallment = $totalAmount;
                $paymentEndDate = $start->toDateString(); // same day or immediate
                break;

            case 'monthly':
                $months = $installmentTerm * 12;
                $amountPerInstallment = $months > 0 ? round($totalAmount / $months, 2) : $totalAmount;
                $paymentEndDate = $start->addMonths($months)->toDateString();
                break;

            case 'quarterly':
                $quarters = $installmentTerm * 4;
                $amountPerInstallment = $quarters > 0 ? round($totalAmount / $quarters, 2) : $totalAmount;
                $paymentEndDate = $start->addMonths($quarters * 3)->toDateString();
                break;

            case 'annually':
                $years = $installmentTerm;
                $amountPerInstallment = $years > 0 ? round($totalAmount / $years, 2) : $totalAmount;
                $paymentEndDate = $start->addYears($years)->toDateString();
                break;

            default:
                $amountPerInstallment = $totalAmount;
                $paymentEndDate = $start->toDateString();
        }

        return [$amountPerInstallment, $paymentEndDate];
    }
}
