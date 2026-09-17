<?php

namespace Database\Seeders;

use App\Models\Announcement;
use App\Models\Role;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class AnnouncementSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = Carbon::now();

        // Fetch available roles
        $adminRole = Role::where('name', 'admin')->first();
        $hrPersonnelRole = Role::where('name', 'hr_personnel')->first();
        $frontdeskRole = Role::where('name', 'frontdesk')->first();
        $propertyCustodianRole = Role::where('name', 'property_custodian')->first();
        $carpenterRole = Role::where('name', 'carpenter')->first();
        $painterRole = Role::where('name', 'painter')->first();
        $designerRole = Role::where('name', 'designer')->first();
        $driverRole = Role::where('name', 'driver')->first();
        $riderRole = Role::where('name', 'rider')->first();
        $clientRole = Role::where('name', 'client')->first();

        $announcements = [

            // ==========================================
            // GLOBAL ANNOUNCEMENTS
            // ==========================================
            [
                'data' => [
                    'title' => 'Holiday Office Hours',
                    'content' => 'Please be advised that our office will be closed during the holidays. We will resume normal operations after the holiday period. For urgent matters, please contact our office.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(10),
                    'status' => 'active',
                    'is_global' => true,
                    'is_pinned' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                'roles' => [],
            ],

            [
                'data' => [
                    'title' => 'Funeral Service Information',
                    'content' => 'St. William Funeral Homes provides funeral arrangements, casket options, funeral packages, transportation, and related services. Please contact our front desk for more information.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(5),
                    'expiry_date' => $now->copy()->addDays(25),
                    'status' => 'active',
                    'is_global' => true,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(5),
                    'updated_at' => $now->copy()->subDays(5),
                ],
                'roles' => [],
            ],

            [
                'data' => [
                    'title' => 'Pre-Planning Funeral Services',
                    'content' => 'Families may inquire about pre-planning funeral arrangements, available funeral packages, casket designs, inclusions, and pricing. Please contact the front desk for assistance.',
                    'type' => 'special_offer',
                    'publish_date' => $now->copy()->subDays(3),
                    'expiry_date' => $now->copy()->addDays(20),
                    'status' => 'active',
                    'is_global' => true,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(3),
                    'updated_at' => $now->copy()->subDays(3),
                ],
                'roles' => [],
            ],

            [
                'data' => [
                    'title' => 'System Maintenance Notice',
                    'content' => 'The RestEase system may undergo scheduled maintenance. During maintenance, some system functions may be temporarily unavailable.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(4),
                    'expiry_date' => $now->copy()->addDays(5),
                    'status' => 'active',
                    'is_global' => true,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(4),
                    'updated_at' => $now->copy()->subDays(4),
                ],
                'roles' => [],
            ],

            // ==========================================
            // ADMIN
            // ==========================================
            [
                'data' => [
                    'title' => 'Admin System Update',
                    'content' => 'Administrators can now review announcements, manage employee information, monitor requests, and access system reports through the administrative dashboard.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(1),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => true,
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now->copy()->subDay(),
                ],
                'roles' => $adminRole ? [$adminRole->id] : [],
            ],

            // ==========================================
            // HR PERSONNEL
            // ==========================================
            [
                'data' => [
                    'title' => 'Employee Records Review',
                    'content' => 'HR personnel are reminded to review employee profiles and ensure that employee information remains accurate and up to date.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(21),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ],
                'roles' => $hrPersonnelRole ? [$hrPersonnelRole->id] : [],
            ],

            // ==========================================
            // FRONT DESK
            // ==========================================
            [
                'data' => [
                    'title' => 'Front Desk Service Reminder',
                    'content' => 'Front desk personnel should ensure that client inquiries, funeral service requests, and case information are properly recorded and updated in the system.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(3),
                    'expiry_date' => $now->copy()->addDays(30),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(3),
                    'updated_at' => $now->copy()->subDays(3),
                ],
                'roles' => $frontdeskRole ? [$frontdeskRole->id] : [],
            ],

            // ==========================================
            // PROPERTY CUSTODIAN
            // ==========================================
            [
                'data' => [
                    'title' => 'Inventory Monitoring Reminder',
                    'content' => 'Property custodians are reminded to regularly review inventory materials and supplies and ensure that stock records are properly maintained.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(30),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ],
                'roles' => $propertyCustodianRole ? [$propertyCustodianRole->id] : [],
            ],

            // ==========================================
            // CARPENTER
            // ==========================================
            [
                'data' => [
                    'title' => 'Casket Production Schedule',
                    'content' => 'Carpenters are reminded to review assigned casket production requests and update production progress through the system.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(1),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now->copy()->subDay(),
                ],
                'roles' => $carpenterRole ? [$carpenterRole->id] : [],
            ],

            // ==========================================
            // PAINTER
            // ==========================================
            [
                'data' => [
                    'title' => 'Casket Finishing Assignments',
                    'content' => 'Painters should review their assigned casket finishing tasks and update the production status once work has been completed.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ],
                'roles' => $painterRole ? [$painterRole->id] : [],
            ],

            // ==========================================
            // DESIGNER
            // ==========================================
            [
                'data' => [
                    'title' => 'Casket Design Requests',
                    'content' => 'Designers are reminded to review assigned casket design requests and coordinate with the production team regarding design specifications.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ],
                'roles' => $designerRole ? [$designerRole->id] : [],
            ],

            // ==========================================
            // DRIVER
            // ==========================================
            [
                'data' => [
                    'title' => 'Transport Schedule Reminder',
                    'content' => 'Drivers are reminded to review assigned transport schedules and ensure that pickup and delivery assignments are completed according to the scheduled time.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(1),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now->copy()->subDay(),
                ],
                'roles' => $driverRole ? [$driverRole->id] : [],
            ],

            // ==========================================
            // RIDER
            // ==========================================
            [
                'data' => [
                    'title' => 'Delivery Assignment Reminder',
                    'content' => 'Riders are reminded to review their assigned deliveries and submit the required proof of delivery after completing each assignment.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(1),
                    'expiry_date' => $now->copy()->addDays(14),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now->copy()->subDay(),
                ],
                'roles' => $riderRole ? [$riderRole->id] : [],
            ],

            // ==========================================
            // CLIENT
            // ==========================================
            [
                'data' => [
                    'title' => 'Funeral Packages and Casket Information',
                    'content' => 'Clients may review available funeral packages, casket designs, inclusions, and pricing information through the information dissemination section.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(2),
                    'expiry_date' => $now->copy()->addDays(30),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => true,
                    'created_at' => $now->copy()->subDays(2),
                    'updated_at' => $now->copy()->subDays(2),
                ],
                'roles' => $clientRole ? [$clientRole->id] : [],
            ],

            // ==========================================
            // MULTIPLE ROLES
            // ==========================================
            [
                'data' => [
                    'title' => 'Operations Coordination Reminder',
                    'content' => 'Personnel involved in funeral operations should coordinate case management, inventory, production, transportation, and scheduling activities through the RestEase system.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(1),
                    'expiry_date' => $now->copy()->addDays(21),
                    'status' => 'active',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDay(),
                    'updated_at' => $now->copy()->subDay(),
                ],
                'roles' => array_filter([
                    $frontdeskRole?->id,
                    $propertyCustodianRole?->id,
                    $driverRole?->id,
                    $riderRole?->id,
                ]),
            ],

            // ==========================================
            // DRAFT
            // ==========================================
            [
                'data' => [
                    'title' => 'Upcoming Staff Training',
                    'content' => 'Upcoming training sessions will cover proper use of the RestEase system, request management, scheduling, inventory monitoring, and operational procedures.',
                    'type' => 'event',
                    'publish_date' => $now->copy()->addDays(3),
                    'expiry_date' => $now->copy()->addDays(20),
                    'status' => 'draft',
                    'is_global' => false,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subHours(2),
                    'updated_at' => $now->copy()->subHours(2),
                ],
                'roles' => array_filter([
                    $hrPersonnelRole?->id,
                    $frontdeskRole?->id,
                    $propertyCustodianRole?->id,
                    $carpenterRole?->id,
                    $painterRole?->id,
                    $designerRole?->id,
                    $driverRole?->id,
                    $riderRole?->id,
                ]),
            ],

            // ==========================================
            // ARCHIVED
            // ==========================================
            [
                'data' => [
                    'title' => 'Previous System Maintenance',
                    'content' => 'The previously scheduled RestEase system maintenance has been completed. Normal system operations have resumed.',
                    'type' => 'update',
                    'publish_date' => $now->copy()->subDays(100),
                    'expiry_date' => $now->copy()->subDays(30),
                    'status' => 'archived',
                    'is_global' => true,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(100),
                    'updated_at' => $now->copy()->subDays(30),
                ],
                'roles' => [],
            ],

            [
                'data' => [
                    'title' => 'Previous Funeral Service Information',
                    'content' => 'This announcement contains information from a previous funeral service information campaign.',
                    'type' => 'general',
                    'publish_date' => $now->copy()->subDays(80),
                    'expiry_date' => $now->copy()->subDays(20),
                    'status' => 'archived',
                    'is_global' => true,
                    'is_pinned' => false,
                    'created_at' => $now->copy()->subDays(80),
                    'updated_at' => $now->copy()->subDays(20),
                ],
                'roles' => [],
            ],
        ];

        DB::transaction(function () use ($announcements) {
            foreach ($announcements as $item) {
                $announcement = Announcement::create($item['data']);

                if (! empty($item['roles'])) {
                    $announcement->roles()->sync($item['roles']);
                }
            }
        });

        $this->command->info('Announcements seeded successfully!');
        $this->command->info('Total: '.count($announcements).' announcements');
    }
}
