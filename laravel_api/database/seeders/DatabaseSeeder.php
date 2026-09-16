<?php

namespace Database\Seeders;

use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\ServiceSubcategory;
use App\Models\Technician;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $testPassword = app()->environment('production')
            ? Str::password(24)
            : env('DEMO_USER_PASSWORD', 'password');

        $admin = User::updateOrCreate(['email' => 'admin@vigourtech.test'], [
            'role' => 'super_admin',
            'name' => 'Development Admin',
            'phone' => '+255700200001',
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'password' => Hash::make($testPassword),
        ]);

        User::updateOrCreate(['email' => 'support@vigourtech.test'], [
            'role' => 'support',
            'name' => 'Development Support',
            'phone' => '+255700200003',
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'password' => Hash::make($testPassword),
        ]);

        $plumbing = ServiceCategory::updateOrCreate(['name' => 'Plumbing'], [
            'name_sw' => 'Mabomba',
            'description' => 'Plumbing installation and repairs',
            'status' => 'active',
            'sort_order' => 10,
        ]);
        $electrical = ServiceCategory::updateOrCreate(['name' => 'Electrical'], [
            'name_sw' => 'Umeme',
            'description' => 'Electrical installation and repairs',
            'status' => 'active',
            'sort_order' => 20,
        ]);
        $appliance = ServiceCategory::updateOrCreate(['name' => 'Appliance Repair'], [
            'name_sw' => 'Matengenezo ya Vifaa',
            'description' => 'Repair common home and business appliances',
            'status' => 'active',
            'sort_order' => 30,
        ]);

        $domesticPlumbing = ServiceSubcategory::updateOrCreate([
            'service_category_id' => $plumbing->id,
            'name' => 'Domestic Plumbing',
        ], [
            'name_sw' => 'Mabomba ya Nyumbani',
            'status' => 'active',
            'sort_order' => 10,
        ]);
        $domesticElectrical = ServiceSubcategory::updateOrCreate([
            'service_category_id' => $electrical->id,
            'name' => 'Domestic Electrical',
        ], [
            'name_sw' => 'Umeme wa Nyumbani',
            'status' => 'active',
            'sort_order' => 10,
        ]);
        $refrigeration = ServiceSubcategory::updateOrCreate([
            'service_category_id' => $appliance->id,
            'name' => 'Refrigeration',
        ], [
            'name_sw' => 'Friji',
            'status' => 'active',
            'sort_order' => 10,
        ]);

        $pipeLeak = Service::updateOrCreate(['name' => 'Pipe Leak Repair'], [
            'service_category_id' => $plumbing->id,
            'service_subcategory_id' => $domesticPlumbing->id,
            'name_sw' => 'Kurekebisha Bomba Linalovuja',
            'description' => 'Repair leaking pipes, taps and sink plumbing.',
            'pricing_mode' => 'QUOTE_REQUIRED',
            'currency' => 'TZS',
            'status' => 'active',
            'sort_order' => 10,
        ]);
        $socketInstallation = Service::updateOrCreate(['name' => 'Socket Installation'], [
            'service_category_id' => $electrical->id,
            'service_subcategory_id' => $domesticElectrical->id,
            'name_sw' => 'Kufunga Soketi',
            'description' => 'Install or replace domestic electrical sockets.',
            'pricing_mode' => 'QUOTE_REQUIRED',
            'currency' => 'TZS',
            'status' => 'active',
            'sort_order' => 10,
        ]);
        $fridgeRepair = Service::updateOrCreate(['name' => 'Fridge Repair'], [
            'service_category_id' => $appliance->id,
            'service_subcategory_id' => $refrigeration->id,
            'name_sw' => 'Matengenezo ya Friji',
            'description' => 'Diagnose and repair refrigerator cooling issues.',
            'pricing_mode' => 'QUOTE_REQUIRED',
            'currency' => 'TZS',
            'status' => 'active',
            'sort_order' => 10,
        ]);

        $technicians = [
            [
                'name' => 'Evaristus Maduhu',
                'nida' => '19000101000000000006',
                'email' => 'evaristusmaduhu@gmail.com',
                'phone' => '+255700100004',
                'skills' => ['Electrical', 'Plumbing', 'Appliance repair'],
                'latitude' => -6.7924,
                'longitude' => 39.2083,
                'rating' => 5.0,
                'services' => [$pipeLeak->id, $socketInstallation->id, $fridgeRepair->id],
                'password' => $testPassword,
            ],
            [
                'name' => 'Asha Mrema',
                'nida' => '19000101000000000008',
                'email' => 'asha.fundi@vigourtech.test',
                'phone' => '+255700100008',
                'skills' => ['Plumbing'],
                'latitude' => -6.7295,
                'longitude' => 39.2192,
                'rating' => 4.8,
                'services' => [$pipeLeak->id],
                'password' => $testPassword,
            ],
            [
                'name' => 'Juma Electrical',
                'nida' => '19000101000000000009',
                'email' => 'juma.electric@vigourtech.test',
                'phone' => '+255700100009',
                'skills' => ['Electrical'],
                'latitude' => -6.7610,
                'longitude' => 39.2290,
                'rating' => 4.6,
                'services' => [$socketInstallation->id],
                'password' => $testPassword,
            ],
        ];

        User::updateOrCreate(['email' => 'sample.client@vigourtech.net'], [
            'role' => 'client',
            'name' => 'Sample Client',
            'nida' => '19000101000000000007',
            'phone' => '+255700200002',
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'password' => Hash::make($testPassword),
            'last_location' => ['latitude' => -6.8, 'longitude' => 39.25, 'updatedAt' => now()->toISOString()],
        ]);

        foreach ($technicians as $row) {
            $user = User::updateOrCreate(['email' => $row['email']], [
                'role' => 'technician',
                'name' => $row['name'],
                'nida' => $row['nida'],
                'phone' => $row['phone'],
                'phone_verified_at' => now(),
                'email_verified_at' => now(),
                'password' => Hash::make($row['password'] ?? 'password'),
                'last_location' => [
                    'latitude' => $row['latitude'],
                    'longitude' => $row['longitude'],
                    'updatedAt' => now()->toISOString(),
                ],
            ]);

            $technician = Technician::updateOrCreate(['email' => $row['email']], [
                'user_id' => $user->id,
                'name' => $row['name'],
                'nida' => $row['nida'],
                'phone' => $row['phone'],
                'password' => Hash::make($row['password'] ?? 'password'),
                'skills' => $row['skills'],
                'latitude' => $row['latitude'],
                'longitude' => $row['longitude'],
                'service_radius_km' => 20,
                'base_latitude' => $row['latitude'],
                'base_longitude' => $row['longitude'],
                'current_latitude' => $row['latitude'],
                'current_longitude' => $row['longitude'],
                'available' => true,
                'availability_status' => 'ONLINE',
                'client_requests_blocked' => false,
                'client_requests_blocked_reason' => null,
                'rating' => $row['rating'],
                'average_rating' => $row['rating'],
                'ratings_count' => 1,
                'completed_jobs_count' => 1,
                'registration_review_status' => 'approved',
                'verification_status' => 'APPROVED',
                'registration_review_note' => null,
                'registration_reviewed_at' => now(),
                'registration_reviewed_by' => $admin->id,
                'registration_payment_status' => 'paid',
                'last_seen_at' => now(),
                'last_location_at' => now(),
            ]);

            $technician->services()->syncWithoutDetaching(collect($row['services'])->mapWithKeys(fn ($serviceId) => [
                $serviceId => ['status' => 'active', 'is_primary' => false],
            ])->all());
        }

        $unverifiedUser = User::updateOrCreate(['email' => 'pending.fundi@vigourtech.test'], [
            'role' => 'technician',
            'name' => 'Pending Fundi',
            'nida' => '19000101000000000010',
            'phone' => '+255700100010',
            'phone_verified_at' => now(),
            'email_verified_at' => now(),
            'password' => Hash::make($testPassword),
        ]);

        Technician::updateOrCreate(['email' => 'pending.fundi@vigourtech.test'], [
            'user_id' => $unverifiedUser->id,
            'name' => 'Pending Fundi',
            'nida' => '19000101000000000010',
            'phone' => '+255700100010',
            'password' => Hash::make($testPassword),
            'skills' => ['Plumbing'],
            'latitude' => -6.75,
            'longitude' => 39.22,
            'base_latitude' => -6.75,
            'base_longitude' => 39.22,
            'current_latitude' => -6.75,
            'current_longitude' => 39.22,
            'available' => false,
            'availability_status' => 'OFFLINE',
            'registration_review_status' => 'pending',
            'verification_status' => 'PENDING',
            'registration_payment_status' => 'not_requested',
            'last_seen_at' => now(),
            'last_location_at' => now(),
        ]);

        $completed = ServiceRequest::updateOrCreate([
            'request_number' => 'SR-DEV-001',
        ], [
            'client_id' => User::where('email', 'sample.client@vigourtech.net')->value('id'),
            'technician_id' => Technician::where('email', 'asha.fundi@vigourtech.test')->value('id'),
            'assigned_fundi_id' => Technician::where('email', 'asha.fundi@vigourtech.test')->value('id'),
            'service_id' => $pipeLeak->id,
            'category_id' => $plumbing->id,
            'title' => 'Kitchen sink pipe leak',
            'skill' => 'Pipe Leak Repair',
            'description' => 'Pipe under the kitchen sink was leaking.',
            'status' => 'COMPLETED',
            'client_latitude' => -6.7247,
            'client_longitude' => 39.2198,
            'address' => 'Mbezi Beach',
            'region' => 'Dar es Salaam',
            'district' => 'Kinondoni',
            'urgency' => 'NORMAL',
            'completed_at' => now()->subDays(3),
            'confirmed_at' => now()->subDays(3)->subHours(2),
            'customer_confirmed_at' => now()->subDays(3),
        ]);
    }
}
