<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

class RentalTripMoneyGuardsTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'ref_earning_status'], ['value' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'ref_earning_exchange_rate'], ['value' => 5]);
        Helpers::clearBusinessSettingsCache();
        DB::table('stores')->where('id', $this->storeId)->update(['comission' => 10, 'store_business_model' => 'commission']);

        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'guards-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function user(float $wallet = 0, ?int $referredBy = null): int
    {
        return DB::table('users')->insertGetId([
            'f_name' => 'Guard', 'l_name' => 'Test', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'guard-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'wallet_balance' => $wallet, 'ref_by' => $referredBy, 'order_count' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function completedTrip(int $userId, string $paymentStatus = 'paid', float $amount = 100): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $userId, 'is_guest' => 0,
            'trip_amount' => $amount, 'tax_amount' => 0, 'trip_status' => 'completed', 'payment_status' => $paymentStatus,
            'payment_method' => 'digital_payment', 'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => 1,
            'user_info' => json_encode(['contact_person_name' => 'Guard', 'contact_person_number' => '0100', 'contact_person_email' => 'g@example.com']),
            'schedule_at' => '2026-10-13 08:00:00', 'estimated_trip_end_time' => '2026-10-13 10:00:00',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return Trips::findOrFail($id);
    }

    public function test_a_trip_gets_one_transaction_and_one_wallet_credit_however_often_it_is_booked(): void
    {
        $trip = $this->completedTrip(userId: $this->user());
        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $before = (float) DB::table('store_wallets')->where('vendor_id', $vendorId)->value('total_earning');

        $this->assertTrue(TripService::create_transaction($trip->fresh(['provider.vendor']), 'admin'));
        $this->assertTrue(TripService::create_transaction($trip->fresh(['provider.vendor']), 'admin'));

        $this->assertSame(1, DB::table('trip_transactions')->where('trip_id', $trip->id)->count());
        $row = DB::table('trip_transactions')->where('trip_id', $trip->id)->first();
        $after = (float) DB::table('store_wallets')->where('vendor_id', $vendorId)->value('total_earning');
        $this->assertEqualsWithDelta((float) $row->store_amount, $after - $before, 0.001);
    }

    public function test_the_wallet_does_not_pay_a_fare_larger_than_its_balance(): void
    {
        $userId = $this->user(wallet: 50);
        $trip = $this->completedTrip(userId: $userId, paymentStatus: 'unpaid', amount: 100);

        $this->assertFalse(app(TripService::class)->payWithWallet($trip));

        $this->assertSame('unpaid', $trip->fresh()->payment_status);
        $this->assertEqualsWithDelta(50.0, (float) DB::table('users')->where('id', $userId)->value('wallet_balance'), 0.001);
    }

    public function test_a_referrer_is_credited_for_the_first_paid_trip_only(): void
    {
        $referrerId = $this->user();
        $customerId = $this->user(wallet: 0, referredBy: $referrerId);

        $first = $this->completedTrip(userId: $customerId);
        $second = $this->completedTrip(userId: $customerId);

        TripService::create_transaction($first->fresh(['provider.vendor', 'customer']), 'admin');
        TripService::create_transaction($second->fresh(['provider.vendor', 'customer']), 'admin');

        $credits = DB::table('wallet_transactions')->where('user_id', $referrerId)->where('transaction_type', 'referrer')->count();
        $this->assertSame(1, $credits);
    }
}
