<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Store;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * The two panel screens that switch rental flows (13 Oct plan, step 5): the platform's Rental
 * Booking Setup with its both-off guard, and a provider's own rental options.
 */
class RentalFlowSettingsPanelTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private Admin $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->admin = Admin::forceCreate([
            'f_name' => 'Rental', 'l_name' => 'Admin', 'email' => 'rental-admin-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asAdmin(): self
    {
        return $this->actingAs($this->admin, 'admin')->withSession([
            'current_module' => $this->moduleId,
            'login_remember_token' => $this->admin->login_remember_token,
        ]);
    }

    public function test_booking_setup_is_a_business_settings_tab(): void
    {
        $response = $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']));

        $response->assertOk();
        // The shared tab bar, with this tab active, and the cancellation messages section.
        $response->assertSee(route('admin.business-settings.business-setup', ['tab' => 'order']), false);
        $response->assertSee('id="trip_cancellation_section"', false);
        $response->assertSee('name="documents[identity][types][]" value="passport"', false);
        $response->assertSee('name="driver[types][]" value="monthly"', false);
        $response->assertSee('name="self[types][]" value="hourly"', false);
        $response->assertDontSee('name="self[types][]" value="one_way"', false);
    }

    public function test_self_driven_documents_are_saved(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']],
            'self' => ['status' => 0],
            'documents' => ['driving_license' => 0, 'identity' => ['status' => 1, 'types' => ['passport']]],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            ['driving_license' => 0, 'identity' => ['status' => 1, 'types' => ['passport']]],
            json_decode(DB::table('business_settings')->where('key', 'rental_self_driven_documents')->value('value'), true)
        );
    }

    public function test_the_deposit_processing_time_is_saved_and_shown_to_the_apps(): void
    {
        $post = fn ($days) => $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 0],
            'deposit_processing_days' => $days,
        ]);

        \Illuminate\Support\Facades\DB::table('business_settings')->updateOrInsert(['key' => 'rental_deposit_processing_unit'], ['value' => json_encode('day')]);
        $post(3)->assertSessionHasNoErrors();
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        $this->assertSame(3, app(\Modules\Rental\Services\Trip\TripDepositService::class)->processingDays());
        $this->assertSame(3, RentalTripTypes::forConfig()['self_driven']['deposit_processing_days']);
        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']))
            ->assertOk()->assertSee('name="deposit_processing_days"', false)->assertSee('value="3"', false);

        $post(0)->assertSessionHasErrors('deposit_processing_days');
        $post('')->assertSessionHasNoErrors();
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        $this->assertNull(app(\Modules\Rental\Services\Trip\TripDepositService::class)->processingDays());
    }

    public function test_self_driven_can_not_be_switched_on_without_digital_payment(): void
    {
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven'], ['value' => json_encode(['status' => 0, 'types' => ['hourly']])]);
        DB::table('business_settings')->updateOrInsert(['key' => 'digital_payment'], ['value' => json_encode(['status' => 0])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        \App\Services\System\BusinessSettingService::forgetCache();
        RentalTripTypes::forget();

        $this->asAdmin()->get(route('admin.business-settings.business-setup', ['tab' => 'rental-booking']))
            ->assertOk()->assertSee('self_driven_digital_payment_note', false)->assertSee('Enable Digital Payment and at least one payment gateway to activate Self-Driven rentals');

        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 1, 'types' => ['hourly']],
        ])->assertSessionHasErrors('self.status');
        $this->assertSame(0, json_decode(DB::table('business_settings')->where('key', 'rental_self_driven')->value('value'), true)['status']);

        DB::table('business_settings')->where('key', 'digital_payment')->update(['value' => json_encode(['status' => 1])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        \App\Services\System\BusinessSettingService::forgetCache();

        // Digital payment on but every gateway off: still refused.
        $this->activatePaymentGateway(false);
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 1, 'types' => ['hourly']],
        ])->assertSessionHasErrors('self.status');

        $this->activatePaymentGateway();
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']], 'self' => ['status' => 1, 'types' => ['hourly']],
        ])->assertSessionHasNoErrors();
    }

    public function test_identity_on_needs_a_document(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly']],
            'self' => ['status' => 0],
            'documents' => ['driving_license' => 1, 'identity' => ['status' => 1]],
        ])->assertSessionHasErrors('documents.identity.types');
    }

    public function test_both_flows_off_is_refused(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 0], 'self' => ['status' => 0],
        ])->assertSessionHasErrors('driver.status');
    }

    public function test_booking_setup_saves_and_narrows_search(): void
    {
        $this->asAdmin()->post(route('admin.business-settings.rental.booking.update'), [
            'driver' => ['status' => 1, 'types' => ['hourly', 'one_way']],
            'self' => ['status' => 0, 'types' => ['hourly']],
        ])->assertSessionHasNoErrors();

        $saved = json_decode(DB::table('business_settings')->where('key', 'rental_driver_driven')->value('value'), true);
        $this->assertSame(['hourly', 'one_way'], $saved['types']);
        $this->assertNull(DB::table('business_settings')->where('key', 'rental_self_driven_documents')->value('value'), 'a post without documents leaves them alone');

        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();
        $this->assertFalse(RentalTripTypes::platformAllows('driver', 'monthly'));
    }

    public function test_provider_settings_tab_shows_rental_options_and_saves_them(): void
    {
        $this->asAdmin()->get(route('admin.rental.provider.details', [$this->storeId, 'settings']))
            ->assertOk()
            ->assertSee('id="rental_driver_driven_section"', false)
            ->assertSee('id="rental_self_driven_section"', false);

        $this->asAdmin()->post(route('admin.rental.provider.update_rental_options', [$this->storeId]), [
            'driver' => ['status' => 1, 'types' => ['hourly']],
            'self' => ['status' => 1, 'types' => ['hourly', 'day_wise']],
        ])->assertSessionHasNoErrors();

        $store = Store::with('storeConfig')->find($this->storeId);
        $this->assertTrue(RentalTripTypes::providerAllows($store, 'self', 'day_wise'));
        $this->assertFalse(RentalTripTypes::providerAllows($store, 'driver', 'monthly'));
    }

    public function test_provider_settings_form_saves_general_setup_and_flows_together(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.update_settings', [$this->storeId]), [
            'minimum_pickup_time' => 10, 'maximum_pickup_time' => 30, 'pickup_time_type' => 'min', 'schedule_order' => 1,
            'driver' => ['status' => 1, 'types' => ['day_wise']],
            'self' => ['status' => 0],
        ])->assertSessionHasNoErrors();

        $store = Store::with('storeConfig')->find($this->storeId);
        $this->assertSame('10-30 min', $store->delivery_time);
        $this->assertTrue(RentalTripTypes::providerAllows($store, 'driver', 'day_wise'));
        $this->assertFalse(RentalTripTypes::providerAllows($store, 'driver', 'hourly'));
    }

    public function test_provider_may_turn_both_flows_off(): void
    {
        $this->asAdmin()->post(route('admin.rental.provider.update_rental_options', [$this->storeId]), [
            'driver' => ['status' => 0], 'self' => ['status' => 0],
        ])->assertSessionHasNoErrors();

        $this->assertFalse(RentalTripTypes::providerAllows(Store::with('storeConfig')->find($this->storeId), 'driver', 'hourly'));
    }

    public function test_saving_keeps_what_the_platform_has_switched_off(): void
    {
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_driver_driven_status' => 1, 'rental_driver_driven_types' => json_encode(['hourly', 'monthly']),
        ]);
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_driver_driven'], ['value' => json_encode(['status' => 1, 'types' => ['hourly', 'one_way']])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();

        // The form can't post monthly (disabled), and the vendor unticks hourly.
        $this->asAdmin()->post(route('admin.rental.provider.update_rental_options', [$this->storeId]), [
            'driver' => ['status' => 1, 'types' => ['one_way']],
            'self' => ['status' => 0],
        ])->assertSessionHasNoErrors();

        $types = json_decode(DB::table('store_configs')->where('store_id', $this->storeId)->value('rental_driver_driven_types'), true);
        $this->assertEqualsCanonicalizing(['one_way', 'monthly'], $types);
    }

    public function test_dashboard_trip_type_chart_shows_new_types(): void
    {
        $this->asAdmin()->get(route('admin.rental.dashboard'))
            ->assertOk()
            ->assertSee(RentalTripTypes::label('monthly'));
    }
}
