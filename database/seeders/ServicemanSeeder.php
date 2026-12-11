<?php

namespace Database\Seeders;

use App\Models\Store;
use App\Models\Vendor;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ServicemanSeeder extends Seeder
{
    public function run(): void
    {
        $module_id = DB::table('modules')->where('module_type', 'service')->value('id');

        if (! $module_id) {
            $this->command?->warn('No service module found, create one before seeding servicemen.');

            return;
        }

        $this->seedProviders($module_id);

        $providers = DB::table('stores')->where('module_id', $module_id)->get(['id', 'zone_id']);

        $people = [
            ['Rahim', 'Uddin', 1, 1, 'approved'],
            ['Karim', 'Hossain', 1, 1, 'approved'],
            ['Nusrat', 'Jahan', 1, 0, 'approved'],
            ['Tanvir', 'Ahmed', 0, 1, 'approved'],
            ['Sadia', 'Islam', 1, 1, 'approved'],
            ['Imran', 'Khan', 1, 1, 'approved'],
            ['Farhana', 'Akter', 0, 0, 'approved'],
            ['Rakib', 'Hasan', 1, 1, 'approved'],
            ['Mehedi', 'Rahman', 1, 1, 'approved'],
            ['Sumaiya', 'Begum', 1, 0, 'approved'],
            ['Arif', 'Chowdhury', 1, 1, 'approved'],
            ['Jannat', 'Ara', 0, 1, 'approved'],
        ];

        $password = bcrypt('12345678');
        $identity_types = ['nid', 'passport', 'driving_license'];

        foreach ($people as $index => [$f_name, $l_name, $status, $active, $application_status]) {
            $provider = $providers[$index % $providers->count()];
            $phone = '+88017' . str_pad((string) (10000000 + $index), 8, '0', STR_PAD_LEFT);
            $created_at = now()->subDays(count($people) - $index);

            DB::table('servicemen')->updateOrInsert(['phone' => $phone], [
                'f_name' => $f_name,
                'l_name' => $l_name,
                'email' => strtolower($f_name . '.' . $l_name) . '@serviceman.test',
                'identity_number' => (string) (1990000000 + $index),
                'identity_type' => $identity_types[$index % count($identity_types)],
                'identity_image' => '[]',
                'image' => null,
                'password' => $password,
                'zone_id' => $provider->zone_id,
                'provider_id' => $provider->id,
                'type' => 'store_wise',
                'status' => $status,
                'active' => $active,
                'earning' => 0,
                'application_status' => $application_status,
                'booking_count' => $status ? 3 * ($index + 1) : 0,
                'assigned_booking_count' => $status ? 4 * ($index + 1) : 0,
                'created_at' => $created_at,
                'updated_at' => $created_at,
            ]);
        }

        $this->command?->info('Seeded ' . count($people) . ' servicemen across ' . $providers->count() . ' provider(s).');
    }

    private function seedProviders(int $module_id): void
    {
        $zone_id = DB::table('zones')->where('status', 1)->value('id') ?? DB::table('zones')->value('id');
        $location = DB::table('stores')->where('zone_id', $zone_id)->whereNotNull('latitude')->first(['latitude', 'longitude']);

        $providers = [
            ['CleanPro Home Services', 'Shafiq', 'Rahman', '+8801810000001', 'cleanpro@provider.test', 'House 12, Road 5, Dhanmondi'],
            ['FixIt Repair Hub', 'Nadia', 'Karim', '+8801810000002', 'fixit@provider.test', 'Plot 7, Sector 4, Uttara'],
        ];

        foreach ($providers as [$name, $f_name, $l_name, $phone, $email, $address]) {
            if (DB::table('stores')->where('module_id', $module_id)->where('email', $email)->exists()) {
                continue;
            }

            $vendor = Vendor::where('email', $email)->first() ?? new Vendor;
            $vendor->f_name = $f_name;
            $vendor->l_name = $l_name;
            $vendor->email = $email;
            $vendor->phone = $phone;
            $vendor->password = bcrypt('12345678');
            $vendor->status = 1;
            $vendor->save();

            $store = new Store;
            $store->name = $name;
            $store->phone = $phone;
            $store->email = $email;
            $store->address = $address;
            $store->latitude = $location->latitude ?? '23.8103';
            $store->longitude = $location->longitude ?? '90.4125';
            $store->vendor_id = $vendor->id;
            $store->zone_id = $zone_id;
            $store->module_id = $module_id;
            $store->delivery_time = '30-60 min';
            $store->status = 1;
            $store->active = 1;
            $store->store_business_model = 'commission';
            $store->save();
        }
    }
}
