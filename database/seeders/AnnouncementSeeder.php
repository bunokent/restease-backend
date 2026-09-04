<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;

class AnnouncementSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = Carbon::now();

        $announcements = [
            // Active Announcements
            [
                'title' => 'Holiday Office Hours',
                'content' => 'Please be advised that our office will be closed on December 24-26 and December 31 - January 1 in observance of the holidays. We will resume normal operations on January 2. For urgent matters, please contact our emergency hotline.',
                'type' => 'general',
                'publish_date' => Carbon::now()->subDays(2),
                'expiry_date' => Carbon::now()->addDays(10),
                'status' => 'active',
                'is_pinned' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'title' => 'New Staff Member: Welcome Dr. Sarah Johnson',
                'content' => "We are pleased to announce that Dr. Sarah Johnson has joined our team as a Senior Funeral Director. Dr. Johnson brings over 15 years of experience in funeral services and a deep commitment to compassionate care. She will be available for consultations starting next week. Please join us in welcoming her to the St. William family.",
                'type' => 'general',
                'publish_date' => Carbon::now()->subDays(5),
                'expiry_date' => Carbon::now()->addDays(25),
                'status' => 'active',
                'is_pinned' => false,
                'created_at' => $now->subDays(5),
                'updated_at' => $now->subDays(5),
            ],
            [
                'title' => 'Special Offer: Pre-Planning Consultation',
                'content' => "This month only, we're offering a 20% discount on all pre-planning funeral arrangements. Schedule your consultation today and secure peace of mind for your family. Use code 'PREPLAN2024' when booking. Offer valid until November 30, 2024.",
                'type' => 'special_offer',
                'publish_date' => Carbon::now()->subDays(3),
                'expiry_date' => Carbon::now()->addDays(20),
                'status' => 'active',
                'is_pinned' => false,
                'created_at' => $now->subDays(3),
                'updated_at' => $now->subDays(3),
            ],
            [
                'title' => 'New Location: Branch Opening in Cambridge',
                'content' => "We are thrilled to announce the opening of our new branch location at 456 Main Street, Cambridge. This expansion allows us to better serve families in the Cambridge and surrounding areas. Grand opening ceremony will be held on November 15, 2024 at 10:00 AM. All are welcome to attend.",
                'type' => 'event',
                'publish_date' => Carbon::now()->subDays(1),
                'expiry_date' => Carbon::now()->addDays(30),
                'status' => 'active',
                'is_pinned' => true,
                'created_at' => $now->subDays(1),
                'updated_at' => $now->subDays(1),
            ],
            [
                'title' => 'System Maintenance Notice',
                'content' => "Our website and client portal will be undergoing scheduled maintenance on November 20, 2024 from 2:00 AM to 6:00 AM EST. During this time, online services may be temporarily unavailable. We apologize for any inconvenience and appreciate your understanding.",
                'type' => 'update',
                'publish_date' => Carbon::now()->subDays(4),
                'expiry_date' => Carbon::now()->addDays(5),
                'status' => 'active',
                'is_pinned' => false,
                'created_at' => $now->subDays(4),
                'updated_at' => $now->subDays(4),
            ],
            [
                'title' => 'New Grief Support Group Program',
                'content' => "We are launching a new grief support group program starting December 1, 2024. The program will include weekly group sessions and one-on-one counseling for those who have lost loved ones. Sessions will be held every Wednesday at 7:00 PM in our main facility. Registration is now open.",
                'type' => 'update',
                'publish_date' => Carbon::now()->subDays(2),
                'expiry_date' => Carbon::now()->addDays(45),
                'status' => 'active',
                'is_pinned' => false,
                'created_at' => $now->subDays(2),
                'updated_at' => $now->subDays(2),
            ],

            // Draft Announcements
            [
                'title' => 'Upcoming Training Sessions for Staff',
                'content' => "All staff members are required to attend the upcoming training sessions on grief counseling and family support. Sessions will be held on November 25-26, 2024. Please register with HR by November 20, 2024.",
                'type' => 'update',
                'publish_date' => Carbon::now()->addDays(3),
                'expiry_date' => Carbon::now()->addDays(20),
                'status' => 'draft',
                'is_pinned' => false,
                'created_at' => $now->subHours(2),
                'updated_at' => $now->subHours(2),
            ],
            [
                'title' => 'Year in Review: 2024 Achievements',
                'content' => "As we approach the end of 2024, we reflect on our achievements and milestones. This year, we served over 500 families, opened a new location, and introduced new services. Thank you to our dedicated staff for making this possible.",
                'type' => 'general',
                'publish_date' => Carbon::now()->addDays(10),
                'expiry_date' => Carbon::now()->addDays(60),
                'status' => 'draft',
                'is_pinned' => false,
                'created_at' => $now->subDay(),
                'updated_at' => $now->subDay(),
            ],

            // Archived Announcements
            [
                'title' => 'Memorial Day Service Times',
                'content' => "Special Memorial Day services will be held on May 27, 2024 at 10:00 AM and 2:00 PM. Please RSVP by May 20, 2024 to ensure seating. All are welcome to attend and honor the memories of our loved ones.",
                'type' => 'event',
                'publish_date' => Carbon::now()->subDays(100),
                'expiry_date' => Carbon::now()->subDays(30),
                'status' => 'archived',
                'is_pinned' => false,
                'created_at' => $now->subDays(100),
                'updated_at' => $now->subDays(30),
            ],
            [
                'title' => 'Summer Office Hours Announcement',
                'content' => "During the summer months (June - August), our office hours will be Monday to Friday 8:00 AM - 6:00 PM. Saturday appointments are available by request. Regular hours will resume in September.",
                'type' => 'general',
                'publish_date' => Carbon::now()->subDays(80),
                'expiry_date' => Carbon::now()->subDays(20),
                'status' => 'archived',
                'is_pinned' => false,
                'created_at' => $now->subDays(80),
                'updated_at' => $now->subDays(20),
            ],
            [
                'title' => 'Past Event: Community Memorial Service',
                'content' => "Thank you to everyone who attended our annual community memorial service on September 15, 2024. We appreciate your continued support and trust. Photos from the event are available in our gallery.",
                'type' => 'event',
                'publish_date' => Carbon::now()->subDays(40),
                'expiry_date' => Carbon::now()->subDays(10),
                'status' => 'archived',
                'is_pinned' => false,
                'created_at' => $now->subDays(40),
                'updated_at' => $now->subDays(10),
            ],
        ];

        DB::table('announcements')->insert($announcements);
    }
}