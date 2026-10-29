<?php

namespace Database\Seeders;

use App\Models\Beneficiary;
use App\Models\Client;
use App\Models\ClientPackage;
use App\Models\ClientPackageDetail;
use App\Models\PaymentInvoice;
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
     * Number of clients to generate.
     * 30 is enough to exercise pagination (10 per page → 3 pages).
     */
    private int $count = 30;

    /**
     * @throws Throwable
     */
    public function run(): void
    {
        // Look these up once — no need to re-query per client.
        $servicePackages = ServicePackage::all();
        $clientRole = Role::where('name', 'client')->first();

        if ($servicePackages->isEmpty()) {
            $this->command->error('No service packages found. Please run the service package seeder first.');

            return;
        }

        if (! $clientRole) {
            $this->command->error('"client" role not found. Please run the role seeder first.');

            return;
        }

        DB::transaction(function () use ($servicePackages, $clientRole) {
            for ($i = 0; $i < $this->count; $i++) {
                $this->createClient($servicePackages, $clientRole);
            }
            $this->createClient($servicePackages, $clientRole, 'client@gmail.com');
        });

        $this->command->info("Seeded {$this->count} clients.");
    }

    /**
     * @throws Throwable
     */
    private function createClient($servicePackages, Role $clientRole, ?string $email = null): void
    {
        // 1. Randomise person data
        $sex = fake()->randomElement(['male', 'female']);
        $firstName = fake()->firstName($sex);
        $lastName = fake()->lastName();
        $email ??= strtolower($firstName.'.'.$lastName.'.'.Str::random(4)).'@example.test';

        // 2. Create User
        $user = User::create([
            'id' => Str::uuid(),
            'email' => $email,
            'password' => Hash::make('123'),
            'email_verified_at' => now(),
            'active_role' => null,
        ]);

        // 3. Assign client role with default = true
        $user->roles()->attach($clientRole->id, ['default' => true]);

        // 4. Set active_role
        $user->update(['active_role' => 'client']);

        // 5. Create Client — always active
        $client = Client::create([
            'id' => Str::uuid(),
            'user_id' => $user->id,
            'f_name' => $firstName,
            'l_name' => $lastName,
            'm_name' => fake()->lastName(),
            'sex' => $sex,
            'dob' => fake()->dateTimeBetween('-70 years', '-18 years')->format('Y-m-d'),
            'address' => fake()->address(),
            'contact_number' => '+639'.fake()->numerify('#########'),
            'email' => $email,
            'civil_status' => fake()->randomElement(['single', 'married', 'widowed']),
            'status' => 'active',
        ]);

        // 6. Pick a random service package — quantity is always 1
        $servicePackage = $servicePackages->random();
        $quantity = 1;
        $totalAmount = $servicePackage->price;

        // 7. Create ClientPackage
        $clientPackage = ClientPackage::create([
            'package_no' => ClientPackage::nextPackageNumber(),
            'client_id' => $client->id,
            'service_package_id' => $servicePackage->id,
            'quantity' => $quantity,
            'status' => 'active',
        ]);

        // 8. Payment parameters
        $paymentFrequency = fake()->randomElement([
            'monthly', 'quarterly', 'annually', 'one_time_payment',
        ]);
        $installmentTerm = fake()->numberBetween(1, 3);
        $paymentStartDate = fake()->dateTimeBetween('-1 year', 'now')->format('Y-m-d');

        [$amountPerPayment, $paymentEndDate] = $this->calculatePaymentDetails(
            $totalAmount,
            $paymentFrequency,
            $installmentTerm,
            $paymentStartDate
        );

        // 9. Create ClientPackageDetail
        $clientPackageDetail = ClientPackageDetail::create([
            'client_package_id' => $clientPackage->id,
            'installment_term' => $installmentTerm,
            'total_amount' => $totalAmount,
            'payment_amount' => $amountPerPayment,
            'payment_frequency' => $paymentFrequency,
            'payment_status' => 'pending',
            'service_status' => 'pending',
            'service_start_date' => $paymentStartDate,
            'service_end_date' => Carbon::parse($paymentStartDate)->addYear()->toDateString(),
            'payment_start_date' => $paymentStartDate,
            'payment_end_date' => $paymentEndDate,
        ]);

        // 10. Generate the full payment schedule for this package
        //     (mirrors the controller's createClient behaviour)
        $this->generateInvoicesForDetail($clientPackageDetail);

        // 11. Create a single beneficiary
        Beneficiary::create([
            'client_package_detail_id' => $clientPackageDetail->id,
            'name' => fake()->lastName().', '.fake()->firstName().', '.fake()->optional(0.7, '')?->randomLetter().'.',
            'beneficiary_birthdate' => fake()->dateTimeBetween('-60 years', '-1 year')->format('Y-m-d'),
            'beneficiary_relationship' => fake()->randomElement([
                'spouse', 'child', 'parent', 'sibling',
            ]),
        ]);
    }

    /**
     * Calculate amount per installment and payment end date.
     */
    private function calculatePaymentDetails(
        float $totalAmount,
        string $paymentFrequency,
        ?int $installmentTerm,
        string $paymentStartDate
    ): array {
        $start = Carbon::parse($paymentStartDate);

        switch ($paymentFrequency) {
            case 'one_time_payment':
                $amountPerPayment = $totalAmount;
                $paymentEndDate = $start->toDateString();
                break;

            case 'monthly':
                $months = $installmentTerm * 12;
                $amountPerPayment = $months > 0 ? round($totalAmount / $months, 2) : $totalAmount;
                $paymentEndDate = $start->copy()->addMonths($months)->toDateString();
                break;

            case 'quarterly':
                $quarters = $installmentTerm * 4;
                $amountPerPayment = $quarters > 0 ? round($totalAmount / $quarters, 2) : $totalAmount;
                $paymentEndDate = $start->copy()->addMonths($quarters * 3)->toDateString();
                break;

            case 'annually':
                $years = $installmentTerm;
                $amountPerPayment = $years > 0 ? round($totalAmount / $years, 2) : $totalAmount;
                $paymentEndDate = $start->copy()->addYears($years)->toDateString();
                break;

            default:
                $amountPerPayment = $totalAmount;
                $paymentEndDate = $start->toDateString();
        }

        return [$amountPerPayment, $paymentEndDate];
    }

    private function generateInvoicesForDetail(
        ClientPackageDetail $detail,
        int $paidOffset = 0,
        ?int $remainingCount = null
    ): void {
        $total = (float) $detail->total_amount;
        $frequency = $detail->payment_frequency;
        $term = (int) ($detail->installment_term ?? 1);
        $startDate = \Carbon\Carbon::parse($detail->payment_start_date);

        // One-time payment → single invoice
        if ($frequency === 'one_time_payment') {
            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => $this->nextInvoiceNumber(),
                'installment_number' => 1,
                'amount_due' => $total,
                'amount_paid' => 0,
                'status' => 'pending',
                'payment_method' => 'cash',
                'notes' => 'Full payment — one-time.',
            ]);

            return;
        }

        $totalCount = $this->calculateTotalInstallments($frequency, $term);
        $count = $remainingCount ?? ($totalCount - $paidOffset);

        if ($count <= 0) {
            return;
        }

        // Per-period amount = the original payment_amount (e.g. ₱1250).
        // Fallback to total/totalCount if payment_amount is null.
        $perInvoice = (float) ($detail->payment_amount
            ?? round($total / max(1, $totalCount), 2));

        // How much principal is still owed on THIS detail?
        // = total_amount  −  sum of paid invoices already on this detail
        //   (for a brand-new detail, paid invoices = 0, so this = total_amount)
        $alreadyPaid = (float) $detail->paymentInvoices()->sum('amount_paid');
        $remainingPrincipal = round($total - $alreadyPaid, 2);

        $allocated = 0.0;

        for ($i = 1; $i <= $count; $i++) {
            $isLast = $i === $count;

            // Last invoice absorbs rounding so invoices sum exactly to remainingPrincipal
            $due = $isLast
                ? round($remainingPrincipal - $allocated, 2)
                : $perInvoice;

            $allocated += $due;

            // Real installment number continues from where the previous plan left off
            $installmentNumber = $paidOffset + $i;

            // Due date advances per frequency, relative to the new payment start date
            $dueDate = match ($frequency) {
                'monthly' => $startDate->copy()->addMonths($i - 1),
                'quarterly' => $startDate->copy()->addMonths(($i - 1) * 3),
                'annually' => $startDate->copy()->addYears($i - 1),
                default => $startDate->copy(),
            };

            PaymentInvoice::create([
                'client_package_detail_id' => $detail->id,
                'inv_number' => $this->nextInvoiceNumber(),
                'installment_number' => $installmentNumber,
                'amount_due' => $due,
                'amount_paid' => 0,
                'status' => 'pending',
                'notes' => "Installment {$installmentNumber} of {$totalCount} — due {$dueDate->toDateString()}",
            ]);
        }
    }

    private function nextInvoiceNumber(): string
    {
        return 'INVO-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }

    private function calculateTotalInstallments(string $modeOfPayment, int $termInYears): int
    {
        return match ($modeOfPayment) {
            'monthly' => $termInYears * 12,
            'quarterly' => $termInYears * 4,
            'annually' => $termInYears,
            'one_time_payment' => 1,
            default => 1,
        };
    }
}
