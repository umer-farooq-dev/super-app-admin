<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Jobs\Notification\RouteNotification;
use App\Models\Admin;
use App\Models\NotificationSetting;
use App\Models\User;
use App\Services\System\BusinessSettingService;
use App\Support\Notification\NotificationGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Events\TripStatusChanged;
use Modules\Rental\Listeners\SendTripDepositClaimableNotification;
use Modules\Rental\Services\Trip\TripDepositService;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * A4 adversary: the deposit processing time setting attacked through the booking-setup post and
 * through garbage stored in business_settings, read back by every reader.
 */
class RentalDepositProcessingHoursAdversaryTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const NO_ROW = false;

    private const UNIT_KEY = 'rental_deposit_processing_unit';

    private int $userId;

    private int $vendorId;

    private string $vendorToken;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        config()->set('queue.default', 'database');

        $this->vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->vendorToken = Str::random(40);
        DB::table('vendors')->where('id', $this->vendorId)->update(['auth_token' => $this->vendorToken, 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);

        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Adv', 'l_name' => 'Hours', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'adv-hours-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'cm_firebase_token' => 'adv-customer-token', 'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'adv-hours-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
        NotificationSetting::where('type', 'customer')->where('key', 'customer_trip_notification')->where('module_type', 'rental')->delete();
        NotificationSetting::create(['type' => 'customer', 'key' => 'customer_trip_notification', 'module_type' => 'rental', 'title' => 'Adversary',
            'mail_status' => 'disable', 'push_notification_status' => 'active', 'sms_status' => 'disable']);
        NotificationGate::flush();

        $this->storeSetting(null, self::NO_ROW);
    }

    protected function tearDown(): void
    {
        $this->resetCaches();
        parent::tearDown();
    }

    // ------------------------------------------------------------------ helpers

    private function resetCaches(): void
    {
        Helpers::clearBusinessSettingsCache();
        BusinessSettingService::forgetCache();
        RentalTripTypes::forget();
    }

    /** JSON-encoded rows, as saveJsonValues writes them. null days / NO_ROW unit deletes the row. */
    private function storeSetting(mixed $days, mixed $unit): void
    {
        $this->storeRaw(TripDepositService::PROCESSING_DAYS_KEY, $days === null ? self::NO_ROW : json_encode($days));
        $this->storeRaw(self::UNIT_KEY, $unit === self::NO_ROW ? self::NO_ROW : json_encode($unit));
    }

    /** Writes the row value exactly as given (garbage allowed); NO_ROW deletes it. */
    private function storeRaw(string $key, mixed $raw): void
    {
        if ($raw === self::NO_ROW) {
            DB::table('business_settings')->where('key', $key)->delete();
        } else {
            DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => $raw]);
        }
        $this->resetCaches();
    }

    private function service(): TripDepositService
    {
        return app(TripDepositService::class);
    }

    private function bookingForm(array $extra): array
    {
        return $extra + ['driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 0]];
    }

    private function saveBooking(array $extra)
    {
        return $this->actingAsRentalAdmin()->post(route('admin.business-settings.rental.booking.update'), $this->bookingForm($extra));
    }

    private function claimableTrip(): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->userId, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'completed', 'payment_status' => 'paid', 'payment_method' => 'cash_payment',
            'trip_type' => 'day_wise', 'driven_by' => 'self', 'quantity' => 1,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('trip_deposits')->insert(['trip_id' => $id, 'user_id' => $this->userId, 'provider_id' => $this->storeId,
            'amount' => 100, 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1, 'price' => 100,
            'tax_status' => 'excluded', 'tax_percentage' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    /** processing_days as every app reader reports it. */
    private function appDays(): array
    {
        $headers = ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
        $config = $this->getJson('/api/v1/config', ['Accept' => 'application/json'])->assertOk();
        $block = $config->json('content.rental_trip_types.self_driven') ?? $config->json('rental_trip_types.self_driven');

        $trip = $this->claimableTrip();
        $customer = $this->actingAs(User::findOrFail($this->userId), 'api')
            ->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$trip->id, $headers)->assertOk();
        $vendor = $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, ['Authorization' => 'Bearer '.$this->vendorToken,
            'vendorType' => 'owner', 'storeId' => (string) $this->storeId, 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'])->assertOk();
        $claim = $this->actingAs(User::findOrFail($this->userId), 'api')
            ->postJson('/api/v1/rental/user/trip/deposit-claim', ['trip_id' => $trip->id, 'method' => 'wallet'], $headers)->assertOk();

        return [
            'service' => $this->service()->processingDays(),
            'config' => $block['deposit_processing_days'] ?? null,
            'customer' => $customer->json('content.deposit.processing_days'),
            'vendor' => $vendor->json('content.deposit.processing_days'),
            'claim' => $claim->json('content.processing_days'),
        ];
    }

    private function claimablePushText(): string
    {
        $trip = $this->claimableTrip();
        Queue::fake();
        (new SendTripDepositClaimableNotification)->handle(new TripStatusChanged($trip));
        $pushes = Queue::pushed(RouteNotification::class)->filter(fn (RouteNotification $job) => $job->token === 'adv-customer-token')->values()->all();
        $this->assertCount(1, $pushes);

        return json_encode($pushes[0]->data);
    }

    // ------------------------------------------------------------------ N-A4: the days cap

    /** @return array<string, array{int}> */
    public static function storedHoursAboveTheDayCap(): array
    {
        return ['8760 hours' => [8760], '400 hours' => [400], '366 hours' => [366]];
    }

    /**
     * N-A4 / OQ4: days are 1-365. The cap is only checked when a number is posted, but the unit is
     * saved on its own: a post of the unit alone turns a valid hours value into that many days.
     */
    #[DataProvider('storedHoursAboveTheDayCap')]
    public function test_posting_only_the_day_unit_cannot_turn_stored_hours_into_more_than_365_days(int $hours): void
    {
        $this->storeSetting($hours, 'hour');

        $response = $this->saveBooking(['deposit_processing_unit' => 'day']);
        $this->resetCaches();

        $time = $this->service()->processingTime();
        $refused = session('errors')?->hasAny(['deposit_processing_days', 'deposit_processing_unit']) ?? false;
        $this->assertTrue(
            $refused || $time === null || $time['unit'] === 'hour' || $time['value'] <= 365,
            'unit-only post saved '.json_encode($time).' (processingDays()='.json_encode($this->service()->processingDays()).'); days are capped at 365'
        );
        $this->assertLessThanOrEqual(365, $this->service()->processingDays(), 'no reader may report more than 365 days');
        $response->assertRedirect();
    }

    /** The same hole as the apps see it: every day reader reports the out-of-range number. */
    public function test_after_a_unit_only_post_no_app_reader_reports_more_than_365_days(): void
    {
        $this->storeSetting(8760, 'hour');
        $this->saveBooking(['deposit_processing_unit' => 'day']);
        $this->resetCaches();

        $seen = $this->appDays() + ['push says 8760 days' => str_contains($this->claimablePushText(), '8760 days')];
        $bad = array_filter($seen, fn ($v) => is_bool($v) ? $v : ! ($v === null || ($v >= 1 && $v <= 365)));

        $this->assertSame([], $bad, 'readers out of the 1-365 day range: '.json_encode($seen));
    }
}
