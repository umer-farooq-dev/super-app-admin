<?php

namespace Tests\Feature;

use App\CentralLogics\Helpers;
use App\Jobs\Notification\RouteNotification;
use App\Models\NotificationSetting;
use App\Models\StoreNotificationSetting;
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
 * A4: the security deposit request processing time can be entered in days or in hours. Every
 * reader that reports days gets whole days (hours rounded up, minimum 1); the apps also get the
 * time and unit as entered (additive); the admin page has a Day / Hour select; the claimable push
 * names the unit. Written from the spec (AC14 to AC20), not from the code.
 */
class RentalDepositProcessingHoursTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const NO_ROW = false;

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
        DB::table('vendors')->where('id', $this->vendorId)->update(['auth_token' => $this->vendorToken, 'firebase_token' => 'proc-provider-token', 'status' => 1]);
        DB::table('business_settings')->updateOrInsert(['key' => 'wallet_status'], ['value' => 1]);

        $this->userId = DB::table('users')->insertGetId([
            'f_name' => 'Proc', 'l_name' => 'Hours', 'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'proc-hours-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
            'cm_firebase_token' => 'proc-customer-token', 'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'proc-hours-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }

        // The dev DB may hold a unit saved by manual QA: every case pins its own.
        $this->storeSetting(null, self::NO_ROW);
        $this->enableNotifications();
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

    /**
     * Writes the two setting rows the way saveJsonValues does (json_encode). $days null deletes
     * the row; $unit self::NO_ROW deletes the row, anything else (even null or 7) is stored as JSON.
     */
    private function storeSetting(mixed $days, mixed $unit): void
    {
        foreach ([TripDepositService::PROCESSING_DAYS_KEY => $days === null ? self::NO_ROW : $days, 'rental_deposit_processing_unit' => $unit] as $key => $value) {
            if ($value === self::NO_ROW) {
                DB::table('business_settings')->where('key', $key)->delete();
            } else {
                DB::table('business_settings')->updateOrInsert(['key' => $key], ['value' => json_encode($value)]);
            }
        }
        $this->resetCaches();
    }

    private function service(): TripDepositService
    {
        return app(TripDepositService::class);
    }

    private function storedValue(string $key): mixed
    {
        $raw = DB::table('business_settings')->where('key', $key)->value('value');

        return $raw === null ? null : json_decode($raw, true);
    }

    private function asAdmin(): static
    {
        return $this->actingAsRentalAdmin();
    }

    /** The booking setup form as the admin posts it; $extra is merged over the base fields. */
    private function saveBooking(array $extra)
    {
        return $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), $extra + [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 0],
        ]);
    }

    private function bookingPage(): string
    {
        $response = $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']));
        $response->assertOk();

        return $response->getContent();
    }

    /** The number input of the processing time field, as rendered. */
    private function daysInputTag(string $html): string
    {
        $this->assertSame(1, preg_match('/<input[^>]*name="deposit_processing_days"[^>]*>/', $html, $m), 'the processing time input is on the page');

        return $m[0];
    }

    private function customer(): User
    {
        return User::findOrFail($this->userId);
    }

    private function customerHeaders(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function vendorHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendorToken, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    /** A completed, fare-paid self-driven trip with a paid deposit: claimable. */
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

    /**
     * Every reader of the setting, as the apps and the admin see it. Returns the response bodies:
     * config block, customer deposit block, vendor deposit block, claim content.
     */
    private function readAllApps(): array
    {
        $config = $this->getJson('/api/v1/config', ['Accept' => 'application/json']);
        $config->assertOk();
        $block = $config->json('content.rental_trip_types.self_driven') ?? $config->json('rental_trip_types.self_driven');

        $trip = $this->claimableTrip();
        $customer = $this->actingAs($this->customer(), 'api')
            ->getJson('/api/v1/rental/user/trip/get-trip-details?trip_id='.$trip->id, $this->customerHeaders());
        $customer->assertOk();

        $vendor = $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, $this->vendorHeaders());
        $vendor->assertOk();

        $claim = $this->actingAs($this->customer(), 'api')
            ->postJson('/api/v1/rental/user/trip/deposit-claim', ['trip_id' => $trip->id, 'method' => 'wallet'], $this->customerHeaders());
        $claim->assertOk();

        return [
            'config' => $block,
            'customer' => $customer->json('content.deposit'),
            'vendor' => $vendor->json('content.deposit'),
            'claim' => $claim->json('content'),
        ];
    }

    /** The days every reader reports, in a fixed order. */
    private function daysEverywhere(): array
    {
        $apps = $this->readAllApps();

        return [
            'service' => $this->service()->processingDays(),
            'config' => $apps['config']['deposit_processing_days'] ?? 'missing',
            'customer' => $apps['customer']['processing_days'] ?? 'missing',
            'vendor' => $apps['vendor']['processing_days'] ?? 'missing',
            'claim' => $apps['claim']['processing_days'] ?? 'missing',
        ];
    }

    private function enableNotifications(): void
    {
        foreach ([['customer', 'customer_trip_notification'], ['provider', 'provider_trip_notification']] as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->where('module_type', 'rental')->delete();
            NotificationSetting::create(['type' => $type, 'key' => $key, 'module_type' => 'rental', 'title' => 'Processing hours test',
                'mail_status' => 'disable', 'push_notification_status' => 'active', 'sms_status' => 'disable']);
        }
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->storeId, 'key' => 'provider_trip_notification'],
            ['mail_status' => 'inactive', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );
        NotificationGate::flush();
    }

    /** The claimable-deposit push text sent to the customer for a fresh claimable trip. */
    private function claimablePushText(): string
    {
        $trip = $this->claimableTrip();
        Queue::fake();

        (new SendTripDepositClaimableNotification)->handle(new TripStatusChanged($trip));

        $pushes = Queue::pushed(RouteNotification::class)->filter(fn (RouteNotification $job) => $job->token === 'proc-customer-token')->values()->all();
        $this->assertCount(1, $pushes);

        return json_encode($pushes[0]->data);
    }

    // ------------------------------------------------------------------ AC14, AC14b, AC14c, AC14d, AC15

    public function test_hours_are_saved_and_converted_to_days(): void
    {
        $this->saveBooking(['deposit_processing_days' => 36, 'deposit_processing_unit' => 'hour'])->assertSessionHasNoErrors();

        $this->assertSame(36, (int) $this->storedValue(TripDepositService::PROCESSING_DAYS_KEY));
        $this->assertSame('hour', $this->storedValue('rental_deposit_processing_unit'));
        $this->assertSame(['value' => 36, 'unit' => 'hour'], $this->service()->processingTime());
        $this->assertSame(2, $this->service()->processingDays());
    }

    /** @return array<string, array{int, int}> */
    public static function hourBoundaries(): array
    {
        return ['1h' => [1, 1], '24h' => [24, 1], '25h' => [25, 2], '48h' => [48, 2], '49h' => [49, 3], '8760h' => [8760, 365]];
    }

    #[DataProvider('hourBoundaries')]
    public function test_hours_round_up_to_whole_days(int $hours, int $days): void
    {
        $this->storeSetting($hours, 'hour');

        $this->assertSame($days, $this->service()->processingDays());
        $this->assertSame(['value' => $hours, 'unit' => 'hour'], $this->service()->processingTime());
        $this->assertSame($days, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days']);
    }

    #[DataProvider('units')]
    public function test_clearing_the_value_clears_every_reader(string $unit): void
    {
        $this->storeSetting(5, $unit);
        $this->saveBooking(['deposit_processing_days' => '', 'deposit_processing_unit' => $unit])->assertSessionHasNoErrors();

        $this->assertNull($this->service()->processingTime());
        $this->assertNull($this->service()->processingDays());

        $apps = $this->readAllApps();
        $this->assertNull($apps['config']['deposit_processing_days']);
        $this->assertNull($apps['customer']['processing_days']);
        $this->assertNull($apps['vendor']['processing_days']);
        $this->assertNull($apps['claim']['processing_days']);

        $this->assertStringNotContainsString('The refund takes about', $this->claimablePushText());
    }

    /** @return array<string, array{string}> */
    public static function units(): array
    {
        return ['day' => ['day'], 'hour' => ['hour']];
    }

    /** @return array<string, array{mixed}> */
    public static function unknownStoredUnits(): array
    {
        return [
            'week' => ['week'], 'uppercase HOUR' => ['HOUR'], 'empty string' => [''], 'json null' => [null],
            'json number' => [7], 'missing row' => [self::NO_ROW],
        ];
    }

    #[DataProvider('unknownStoredUnits')]
    public function test_unknown_stored_unit_reads_as_days(mixed $stored): void
    {
        $this->storeSetting(40, $stored);

        $this->assertSame(['value' => 40, 'unit' => 'day'], $this->service()->processingTime());
        $this->assertSame(40, $this->service()->processingDays());
        $this->assertSame(40, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days'], 'no hour-to-day conversion for an unknown unit');
    }

    public function test_days_stay_days_and_missing_unit_means_days(): void
    {
        $this->storeSetting(3, 'day');
        $this->assertSame(3, $this->service()->processingDays());
        $this->assertSame(['value' => 3, 'unit' => 'day'], $this->service()->processingTime());

        $this->storeSetting(3, self::NO_ROW);
        $this->assertSame(3, $this->service()->processingDays());
        $this->assertSame(['value' => 3, 'unit' => 'day'], $this->service()->processingTime());

        $this->storeSetting(null, self::NO_ROW);
        $this->assertNull($this->service()->processingTime());
        $this->assertNull($this->service()->processingDays());
    }

    // ------------------------------------------------------------------ cache clearing on save

    public function test_saving_clears_the_caches_so_the_new_value_reads_back_at_once(): void
    {
        $this->storeSetting(2, 'day');
        // Warm every cache with the old value.
        $this->assertSame(2, $this->service()->processingDays());
        $this->assertSame(2, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days']);
        $this->assertSame('day', $this->service()->processingTime()['unit']);

        $this->saveBooking(['deposit_processing_days' => 5, 'deposit_processing_unit' => 'hour'])->assertSessionHasNoErrors();

        // No manual cache clearing here: the save has to do it.
        $this->assertSame(['value' => 5, 'unit' => 'hour'], $this->service()->processingTime());
        $this->assertSame(1, $this->service()->processingDays());
        $this->assertSame(1, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days']);

        $this->saveBooking(['deposit_processing_days' => 9, 'deposit_processing_unit' => 'day'])->assertSessionHasNoErrors();
        $this->assertSame(['value' => 9, 'unit' => 'day'], $this->service()->processingTime());
        $this->assertSame(9, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days']);
    }

    // ------------------------------------------------------------------ AC16: the app readers

    #[DataProvider('appCases')]
    public function test_every_app_reader_gets_days_for_both_units(int $value, string $unit, int $days): void
    {
        $this->storeSetting($value, $unit);
        $apps = $this->readAllApps();

        $this->assertSame($days, $apps['config']['deposit_processing_days']);
        $this->assertSame($value, $apps['config']['deposit_processing_time']);
        $this->assertSame($unit, $apps['config']['deposit_processing_unit']);

        foreach (['customer', 'vendor', 'claim'] as $reader) {
            $this->assertSame($days, $apps[$reader]['processing_days'], "$reader processing_days");
            $this->assertSame($value, $apps[$reader]['processing_time'], "$reader processing_time");
            $this->assertSame($unit, $apps[$reader]['processing_unit'], "$reader processing_unit");
        }
        $this->assertSame($days, $this->service()->processingDays());
    }

    /** @return array<string, array{int, string, int}> */
    public static function appCases(): array
    {
        return ['5 hours' => [5, 'hour', 1], '2 days' => [2, 'day', 2], '36 hours' => [36, 'hour', 2], '25 hours' => [25, 'hour', 2]];
    }

    public function test_the_same_wait_gives_the_same_days_in_both_units(): void
    {
        $this->storeSetting(48, 'hour');
        $inHours = $this->daysEverywhere();

        $this->storeSetting(2, 'day');
        $inDays = $this->daysEverywhere();

        $this->assertSame($inDays, $inHours);
        $this->assertSame(['service' => 2, 'config' => 2, 'customer' => 2, 'vendor' => 2, 'claim' => 2], $inDays);
    }

    // ------------------------------------------------------------------ AC17: the push text

    /** @return array<string, array{string, int, string, string}> */
    public static function pushSentences(): array
    {
        return [
            'hours 5' => ['hour', 5, 'The refund takes about 5 hours.', '5 days'],
            'hours 1' => ['hour', 1, 'The refund takes about 1 hour.', '1 hours'],
            'hours 24, as entered' => ['hour', 24, 'The refund takes about 24 hours.', '1 day'],
            'days 5' => ['day', 5, 'The refund takes about 5 days.', '5 hours'],
            'days 1' => ['day', 1, 'The refund takes about 1 day.', '1 days'],
        ];
    }

    #[DataProvider('pushSentences')]
    public function test_claimable_notification_names_the_unit(string $unit, int $value, string $sentence, string $forbidden): void
    {
        $this->storeSetting($value, $unit);

        $text = $this->claimablePushText();

        $this->assertStringContainsString('Claim your security deposit', $text);
        $this->assertStringContainsString($sentence, $text);
        $this->assertStringNotContainsString($forbidden, $text);
    }

    public function test_the_push_with_no_unit_stored_still_says_days(): void
    {
        $this->storeSetting(5, self::NO_ROW);

        $this->assertStringContainsString('The refund takes about 5 days.', $this->claimablePushText());
    }

    // ------------------------------------------------------------------ AC18: the admin page

    public function test_booking_page_shows_the_unit_select(): void
    {
        $this->storeSetting(36, 'hour');
        $html = $this->bookingPage();

        $this->assertStringContainsString('Security deposit request processing time', $html);
        $this->assertMatchesRegularExpression('/<div class="input-group-append">\s*<select[^>]*name="deposit_processing_unit"/', $html);
        $this->assertSame(1, preg_match('/<select[^>]*name="deposit_processing_unit"[^>]*>/', $html, $select));
        $this->assertStringContainsString('custom-select', $select[0]);
        $this->assertMatchesRegularExpression('/<option value="day"[^>]*>\s*Day\s*<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="hour"[^>]*selected[^>]*>\s*Hour\s*<\/option>/', $html);
        $this->assertDoesNotMatchRegularExpression('/<option value="day"[^>]*selected/', $html);
        $this->assertDoesNotMatchRegularExpression('/<div class="input-group-append">\s*<span class="input-group-text">\s*Day\s*<\/span>/', $html, 'the fixed Day suffix is replaced');

        $input = $this->daysInputTag($html);
        $this->assertStringContainsString('value="36"', $input);
        $this->assertStringContainsString('placeholder="Ex: 2"', $input);
        $this->assertStringContainsString('max="8760"', $input);
    }

    public function test_booking_page_defaults_to_day_with_a_365_max(): void
    {
        foreach (['day' => 'day', 'no unit row' => self::NO_ROW] as $label => $stored) {
            $this->storeSetting(3, $stored);
            $html = $this->bookingPage();

            $this->assertMatchesRegularExpression('/<option value="day"[^>]*selected/', $html, $label);
            $this->assertDoesNotMatchRegularExpression('/<option value="hour"[^>]*selected/', $html, $label);
            $input = $this->daysInputTag($html);
            $this->assertStringContainsString('max="365"', $input, $label);
            $this->assertStringContainsString('value="3"', $input, $label);
        }
    }

    public function test_the_page_shows_what_was_just_saved(): void
    {
        $this->saveBooking(['deposit_processing_days' => 72, 'deposit_processing_unit' => 'hour'])->assertSessionHasNoErrors();

        $html = $this->bookingPage();
        $this->assertMatchesRegularExpression('/<option value="hour"[^>]*selected/', $html);
        $this->assertStringContainsString('value="72"', $this->daysInputTag($html));
    }

    // ------------------------------------------------------------------ AC19: validation

    /**
     * [stored unit (NO_ROW = none), posted unit (null = not posted), days posted, error key or null,
     * unit expected after a good save]
     *
     * @return array<string, array{mixed, ?string, mixed, ?string, ?string}>
     */
    public static function validationCases(): array
    {
        $none = self::NO_ROW;

        return [
            'unknown unit' => ['day', 'week', 5, 'deposit_processing_unit', null],
            'day 365 ok' => ['day', 'day', 365, null, 'day'],
            'day 366 refused' => ['day', 'day', 366, 'deposit_processing_days', null],
            'hour 8760 ok' => ['day', 'hour', 8760, null, 'hour'],
            'hour 8761 refused' => ['day', 'hour', 8761, 'deposit_processing_days', null],
            'zero day' => ['day', 'day', 0, 'deposit_processing_days', null],
            'zero hour' => ['day', 'hour', 0, 'deposit_processing_days', null],
            'negative day' => ['day', 'day', -3, 'deposit_processing_days', null],
            'negative hour' => ['day', 'hour', -3, 'deposit_processing_days', null],
            'decimal day' => ['day', 'day', '2.5', 'deposit_processing_days', null],
            'decimal hour' => ['day', 'hour', '2.5', 'deposit_processing_days', null],
            'text hour' => ['day', 'hour', 'abc', 'deposit_processing_days', null],
            'posted day wins over stored hour' => ['hour', 'day', 400, 'deposit_processing_days', null],
            'posted hour wins over stored day' => ['day', 'hour', 400, null, 'hour'],
            'no unit posted, stored hour, 400' => ['hour', null, 400, null, 'hour'],
            'no unit posted, stored hour, 8760' => ['hour', null, 8760, null, 'hour'],
            'no unit posted, stored hour, 8761' => ['hour', null, 8761, 'deposit_processing_days', null],
            'no unit posted, stored day, 400' => ['day', null, 400, 'deposit_processing_days', null],
            'no unit posted, stored day, 365' => ['day', null, 365, null, 'day'],
            'no unit posted, none stored, 400' => [$none, null, 400, 'deposit_processing_days', null],
            'no unit posted, none stored, 365' => [$none, null, 365, null, 'day'],
            'no unit posted, stored hour, 0' => ['hour', null, 0, 'deposit_processing_days', null],
        ];
    }

    #[DataProvider('validationCases')]
    public function test_unit_and_range_are_validated(mixed $stored, ?string $postedUnit, mixed $days, ?string $errorKey, ?string $unitAfter): void
    {
        $this->storeSetting(7, $stored);
        $storedBefore = $this->storedValue('rental_deposit_processing_unit');

        $payload = ['deposit_processing_days' => $days] + ($postedUnit === null ? [] : ['deposit_processing_unit' => $postedUnit]);
        $response = $this->saveBooking($payload);

        if ($errorKey === null) {
            $response->assertSessionHasNoErrors();
            $this->assertSame((int) $days, (int) $this->storedValue(TripDepositService::PROCESSING_DAYS_KEY));
            $this->assertSame($unitAfter, $this->service()->processingTime()['unit']);
            if ($postedUnit === null && $stored !== self::NO_ROW) {
                $this->assertSame($storedBefore, $this->storedValue('rental_deposit_processing_unit'), 'no unit posted leaves the stored unit alone');
            }

            return;
        }

        $response->assertSessionHasErrors($errorKey);
        $this->assertSame(7, (int) $this->storedValue(TripDepositService::PROCESSING_DAYS_KEY), 'a refused post saves nothing');
        $this->assertSame($storedBefore, $this->storedValue('rental_deposit_processing_unit'), 'a refused post saves nothing');
    }

    public function test_a_post_without_a_unit_leaves_the_stored_unit_alone(): void
    {
        $this->storeSetting(7, 'hour');

        $this->saveBooking(['deposit_processing_days' => 10])->assertSessionHasNoErrors();

        $this->assertSame('hour', $this->storedValue('rental_deposit_processing_unit'));
        $this->assertSame(['value' => 10, 'unit' => 'hour'], $this->service()->processingTime());
    }
}
