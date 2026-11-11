<?php

namespace Database\Seeders;

use App\Models\Casket;
use App\Models\CasketRequest;
use App\Models\ManufacturedCasket;
use App\Models\Notification;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ManufacturingSeeder extends Seeder
{
    public function run(): void
    {
        $carpenter = User::where('email', 'carpenter@gmail.com')->first();
        $painter = User::where('email', 'painter@gmail.com')->first();
        $designer = User::where('email', 'designer@gmail.com')->first();

        if (! $carpenter || ! $painter || ! $designer) {
            $this->command->error('Missing demo users. Please run EmployeeSeeder first.');

            return;
        }

        $carpenterEmpId = $carpenter->employee->id;
        $painterEmpId = $painter->employee->id;
        $designerEmpId = $designer->employee->id;

        DB::transaction(function () use ($carpenterEmpId, $painterEmpId, $designerEmpId, $carpenter, $painter, $designer) {

            // 1. CASKET CATALOG
            $caskets = [
                ['type' => 'Mahogany', 'size' => 'Standard', 'color' => 'Mahogany Brown', 'stock' => 8, 'price' => 45000.00],
                ['type' => 'Oak',      'size' => 'Standard', 'color' => 'Natural Oak',  'stock' => 12,  'price' => 38000.00],
                ['type' => 'Steel',    'size' => 'Standard', 'color' => 'Silver',    'stock' => 10,     'price' => 52000.00],
                ['type' => 'Cherry',   'size' => 'Large',    'color' => 'Cherry Red',   'stock' => 20,  'price' => 68000.00],
            ];

            $casketModels = collect();
            foreach ($caskets as $data) {
                $casketModels->push(
                    Casket::firstOrCreate(['type' => $data['type']], $data)
                );
            }

            // 2. JOB ORDERS

            // PENDING (Waiting for carpenter)
            $this->createJobOrder($casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_PENDING,
                null, null, null, null, null, null);
            $this->createJobOrder($casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_PENDING,
                null, null, null, null, null, null);

            // CARPENTER ACCEPTED (Carpenter is working)
            $this->createJobOrder($casketModels[2], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_CARPENTER_ACCEPTED,
                now()->subHours(3), null, null, null, null, null);

            // CARPENTED (Waiting for painter)
            $carpented1 = $this->createJobOrder($casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_CARPENTED,
                now()->subHours(4), now()->subHours(2), null, null, null, null);
            $carpented2 = $this->createJobOrder($casketModels[3], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_CARPENTED,
                now()->subHours(8), now()->subHours(6), null, null, null, null);

            // PAINTER ACCEPTED (Painter is working)
            $this->createJobOrder($casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_PAINTER_ACCEPTED,
                now()->subDay(), now()->subDay(), now()->subHours(3), null, null, null);

            // PAINTED (Waiting for designer)
            $painted1 = $this->createJobOrder($casketModels[2], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_PAINTED,
                now()->subDay(), now()->subDay(), now()->subHours(4), now()->subHours(2), null, null);
            $painted2 = $this->createJobOrder($casketModels[0], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_PAINTED,
                now()->subDays(2), now()->subDays(2), now()->subHours(12), now()->subHours(10), null, null);

            // DONE (Fully completed)
            $this->createJobOrder($casketModels[3], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_DONE,
                now()->subDays(5), now()->subDays(5), now()->subDays(4), now()->subDays(3), now()->subDays(2), now()->subDays(1));
            $this->createJobOrder($casketModels[1], $carpenterEmpId, $painterEmpId, $designerEmpId, ManufacturedCasket::STATUS_DONE,
                now()->subDays(8), now()->subDays(8), now()->subDays(7), now()->subDays(6), now()->subDays(5), now()->subDays(4));

            // 3. NOTIFICATIONS
            foreach ([$carpented1, $carpented2] as $job) {
                Notification::create([
                    'user_id' => $painter->id,
                    'type' => 'job_assigned',
                    'title' => 'Casket ready for painting',
                    'message' => "{$job->serial_num} ({$job->casket_name}) has been carpented and is ready for paint.",
                    'link' => '/painter/job-orders',
                    'is_read' => false,
                    'created_at' => $job->carpented_at,
                    'updated_at' => $job->carpented_at,
                ]);
            }

            foreach ([$painted1, $painted2] as $job) {
                Notification::create([
                    'user_id' => $designer->id,
                    'type' => 'job_assigned',
                    'title' => 'Casket ready for design',
                    'message' => "{$job->serial_num} ({$job->casket_name}) has been painted and is ready for design.",
                    'link' => '/designer/job-orders',
                    'is_read' => false,
                    'created_at' => $job->painted_at,
                    'updated_at' => $job->painted_at,
                ]);
            }

            foreach ([$carpenter, $painter, $designer] as $user) {
                Notification::create([
                    'user_id' => $user->id,
                    'type' => 'general',
                    'title' => 'Welcome to RestEase',
                    'message' => "Hi, browse your dashboard to see today's jobs.",
                    'link' => null,
                    'is_read' => true,
                    'created_at' => now()->subDays(1),
                    'updated_at' => now()->subDays(1),
                ]);
            }
        });
    }

    private function createJobOrder(
        Casket $casket,
        string $carpenterEmployeeId,
        string $painterEmployeeId,
        string $designerEmployeeId,
        string $status,
        ?Carbon $carpenterAcceptedAt,
        ?Carbon $carpentedAt,
        ?Carbon $painterAcceptedAt,
        ?Carbon $paintedAt,
        ?Carbon $designerAcceptedAt,
        ?Carbon $designedAt
    ): object {
        $serialNumber = 'SN-'.strtoupper(Str::random(8));

        $casketRequest = CasketRequest::create([
            'casket_id' => $casket->id,
            'deadline' => now()->addDays(7),
            'custom_size' => null,
            'custom_color' => null,
            'custom_price' => null,
        ]);

        ManufacturedCasket::create([
            'casket_request_id' => $casketRequest->id,
            'serial_num' => $serialNumber,
            'status' => $status,
            'created_by' => $carpenterEmployeeId,
            'painted_by' => $painterEmployeeId,
            'designed_by' => $designerEmployeeId,

            'carpenter_accepted_at' => $carpenterAcceptedAt,
            'carpented' => $carpentedAt,
            'painter_accepted_at' => $painterAcceptedAt,
            'painted' => $paintedAt,
            'designer_accepted_at' => $designerAcceptedAt,
            'designed' => $designedAt,
            ...$this->ratesFor($casket),
        ]);

        $displayName = trim("{$casket->color} {$casket->type} Casket");

        return (object) [
            'serial_num' => $serialNumber,
            'casket_name' => $displayName,
            'carpented_at' => $carpentedAt ?? now(),
            'painted_at' => $paintedAt ?? now(),
        ];
    }

    /**
     * Per-worker manufacturing rates for a casket, matching PayRateSeeder so the
     * seeded job orders carry the same rates payroll would price them from.
     *
     * @return array{carpenter_rate: float, painter_rate: float, designer_rate: float}
     */
    private function ratesFor(Casket $casket): array
    {
        $price = (float) $casket->price;

        return [
            'carpenter_rate' => round(max(100.0, $price * 0.020), 2),
            'painter_rate' => round(max(100.0, $price * 0.015), 2),
            'designer_rate' => round(max(100.0, $price * 0.018), 2),
        ];
    }
}
