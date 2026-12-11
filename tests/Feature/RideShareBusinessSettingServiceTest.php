<?php

namespace Tests\Feature;

use App\Models\DataSetting;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\RideShare\Entities\CancellationReason;
use Modules\RideShare\Entities\SafetyAlertReason;
use Modules\RideShare\Entities\SafetyPrecaution;
use Modules\RideShare\Services\Business\BusinessSettingService;
use Modules\RideShare\Services\Business\CancellationReasonService;
use Modules\RideShare\Services\Business\SafetyAlertReasonService;
use Modules\RideShare\Services\Business\SafetyPrecautionService;
use Tests\TestCase;

/**
 * Pins the BusinessManagement services after the repository teardown.
 *
 * Every write in BusinessSettingService is an upsert keyed on (key, type), which used to be a
 * find-then-update-or-create block copied into each method. The rules worth asserting are the
 * ones a reader would not guess from the call: a checkbox the form did not post means OFF, not
 * unchanged, and that is what stops switching a feature off from leaving the old value behind.
 */
class RideShareBusinessSettingServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function settings(): BusinessSettingService
    {
        return app(BusinessSettingService::class);
    }

    private function value(string $key): mixed
    {
        return DataSetting::where('key', $key)->where('type', RIDE_SHARE_BUSINESS_SETTINGS)->value('value');
    }

    public function test_saving_a_setting_creates_it_then_updates_it_in_place(): void
    {
        $key = 'probe_setting_'.uniqid();

        $first = $this->settings()->saveSetting($key, 'one');
        $this->assertSame('one', $this->value($key));

        $second = $this->settings()->saveSetting($key, 'two');
        $this->assertSame('two', $this->value($key));

        $this->assertSame($first->id, $second->id, 'the second save must reuse the row, not add one');
        $this->assertSame(1, DataSetting::where('key', $key)->count());
    }

    /**
     * An unposted checkbox means off.
     *
     * Every field on the driver settings form is written on every save, so a toggle the admin
     * cleared is stored as 0 rather than left at its previous value.
     */
    public function test_driver_settings_write_an_absent_toggle_as_zero(): void
    {
        $this->settings()->storeDriverSetting(['rider_tips_status' => 1, 'rider_referal_amount' => 25]);

        $this->assertEquals(1, $this->value('rider_tips_status'));
        $this->assertEquals(25, $this->value('rider_referal_amount'));
        $this->assertEquals(0, $this->value('rider_level_status'), 'a field the form omitted is off');

        // Re-save without the toggle: it must go back to 0, not stay at 1.
        $this->settings()->storeDriverSetting(['rider_referal_amount' => 25]);

        $this->assertEquals(0, $this->value('rider_tips_status'));
    }

    public function test_ride_settings_default_their_checkboxes_off(): void
    {
        $this->settings()->storeTripFareSetting(['type' => TRIP_SETTINGS, 'some_fare_key' => 7]);

        $this->assertEquals(7, $this->value('some_fare_key'));
        $this->assertEquals(0, $this->value('bidding_push_notification'));
        $this->assertEquals(0, $this->value('trip_push_notification'));
        $this->assertEquals(0, $this->value('ride_otp_confirmation'),
            'the OTP toggle is written as off when the form omits it');
    }

    public function test_the_safety_feature_toggle_defaults_off(): void
    {
        $this->settings()->storeSafetyFeature(['safety_alert_reason_status' => 1]);

        $this->assertEquals(1, $this->value('safety_alert_reason_status'));
        $this->assertEquals(0, $this->value('safety_feature_after_ride_complete_status'));
    }

    /** The vehicle-approval field list is one JSON column, not a row per field. */
    public function test_the_vehicle_approval_fields_are_stored_as_one_json_list(): void
    {
        $this->settings()->storeVehicleUpdateDriverSetting([
            'update_vehicle_approval' => ['vehicle_brand', 'license_plate_number'],
        ]);

        $this->assertSame(
            ['vehicle_brand', 'license_plate_number'],
            json_decode($this->value('update_vehicle_approval'), true)
        );
    }

    /**
     * The emergency form posts a repeating title/number pair and one chosen type.
     *
     * A row whose title was left blank is dropped rather than stored empty — that is how the
     * admin clears a line.
     */
    public function test_emergency_numbers_drop_blank_rows_and_follow_the_chosen_type(): void
    {
        $this->settings()->storeEmergencyNumberForCall([
            'emergency_number_type' => 'govt',
            'emergency_govt_number' => '999',
            'emergency_other_number_title' => ['Police', '', 'Fire'],
            'emergency_other_number' => ['111', '222', '333'],
        ]);

        $this->assertSame('999', $this->value('emergency_govt_number'));
        $this->assertSame('govt', $this->value('emergency_number_type'));

        $this->assertSame(
            [['title' => 'Police', 'number' => '111'], ['title' => 'Fire', 'number' => '333']],
            json_decode($this->value('emergency_other_number'), true),
            'the blank title is dropped and the numbers stay aligned with their titles'
        );
    }

    public function test_all_settings_is_scoped_to_ride_share(): void
    {
        $this->settings()->saveSetting('probe_scoped_'.uniqid(), 'x');

        $types = $this->settings()->allSettings()->pluck('type')->unique()->all();

        $this->assertSame([RIDE_SHARE_BUSINESS_SETTINGS], $types);
    }

    public function test_cancellation_reasons_are_scoped_to_a_side_and_a_moment(): void
    {
        CancellationReason::create(['title' => 'probe-a', 'cancellation_type' => 'ongoing_ride', 'user_type' => 'driver', 'is_active' => 1]);
        CancellationReason::create(['title' => 'probe-b', 'cancellation_type' => 'accepted_ride', 'user_type' => 'driver', 'is_active' => 1]);
        CancellationReason::create(['title' => 'probe-c', 'cancellation_type' => 'ongoing_ride', 'user_type' => 'customer', 'is_active' => 1]);
        CancellationReason::create(['title' => 'probe-off', 'cancellation_type' => 'ongoing_ride', 'user_type' => 'driver', 'is_active' => 0]);

        $titles = app(CancellationReasonService::class)->activeTitlesFor('driver', 'ongoing_ride');

        $this->assertContains('probe-a', $titles);
        $this->assertNotContains('probe-b', $titles, 'a different moment in the ride');
        $this->assertNotContains('probe-c', $titles, 'the other side of the ride');
        $this->assertNotContains('probe-off', $titles, 'switched off');
    }

    public function test_switching_a_reason_off_and_on(): void
    {
        $reason = CancellationReason::create(['title' => 'probe', 'cancellation_type' => 'ongoing_ride', 'user_type' => 'driver', 'is_active' => 1]);
        $service = app(CancellationReasonService::class);

        $service->setActive($reason->id, 0);
        $this->assertEquals(0, $reason->fresh()->is_active);

        $service->setActive($reason->id, 1);
        $this->assertEquals(1, $reason->fresh()->is_active);
    }

    public function test_safety_alert_reasons_are_scoped_to_one_audience(): void
    {
        SafetyAlertReason::create(['reason' => 'probe-driver', 'reason_for_whom' => DRIVER, 'is_active' => 1]);
        SafetyAlertReason::create(['reason' => 'probe-customer', 'reason_for_whom' => CUSTOMER, 'is_active' => 1]);
        SafetyAlertReason::create(['reason' => 'probe-off', 'reason_for_whom' => DRIVER, 'is_active' => 0]);

        $reasons = app(SafetyAlertReasonService::class)->activeFor(DRIVER)->pluck('reason')->all();

        $this->assertContains('probe-driver', $reasons);
        $this->assertNotContains('probe-customer', $reasons);
        $this->assertNotContains('probe-off', $reasons);
    }

    /**
     * for_whom holds both audiences in one column, so the match is a LIKE.
     *
     * A precaution meant for everyone names both sides, and must reach each of them.
     */
    public function test_a_precaution_for_both_sides_reaches_each_of_them(): void
    {
        SafetyPrecaution::create(['title' => 'probe-both', 'description' => 'd', 'for_whom' => DRIVER.','.CUSTOMER, 'is_active' => 1]);
        SafetyPrecaution::create(['title' => 'probe-driver', 'description' => 'd', 'for_whom' => DRIVER, 'is_active' => 1]);

        $service = app(SafetyPrecautionService::class);

        $forDriver = $service->activeFor(DRIVER)->pluck('title')->all();
        $forCustomer = $service->activeFor(CUSTOMER)->pluck('title')->all();

        $this->assertContains('probe-both', $forDriver);
        $this->assertContains('probe-both', $forCustomer);
        $this->assertContains('probe-driver', $forDriver);
        $this->assertNotContains('probe-driver', $forCustomer);
    }
}
