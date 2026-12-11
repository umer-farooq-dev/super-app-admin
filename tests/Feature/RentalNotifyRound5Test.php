<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\NotificationSetting;
use App\Models\StoreNotificationSetting;
use App\Models\Vendor;
use App\Support\Notification\NotificationGate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\Concerns\InspectsNotifications;
use Tests\TestCase;

/**
 * Round 5: busy drivers (12) and trip notifications (18 a-d): customer push on unit / driver
 * assignment and on a pending-trip edit, provider push on a status change it didn't make, and the
 * cancel reason in the customer's status push.
 */
class RentalNotifyRound5Test extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;
    use InspectsNotifications;

    private Vendor $vendor;

    private int $customerId;

    private array $identityIds;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();
        config()->set('queue.default', 'database');

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1, 'auth_token' => Str::random(40), 'firebase_token' => 'r5-vendor-token'])->save();

        $this->customerId = DB::table('users')->insertGetId([
            'f_name' => 'Rita', 'l_name' => 'Round5', 'email' => 'r5-'.Str::random(6).'@example.com',
            'phone' => '+8801555'.random_int(100000, 999999), 'password' => bcrypt('secret'),
            'cm_firebase_token' => 'r5-customer-token', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->identityIds = DB::table('vehicle_identities')->where('vehicle_id', $this->vehicleId)->orderBy('id')->pluck('id')->all();

        foreach ([['customer', 'customer_trip_notification'], ['provider', 'provider_trip_notification']] as [$type, $key]) {
            NotificationSetting::where('type', $type)->where('key', $key)->where('module_type', 'rental')->delete();
            NotificationSetting::create(['type' => $type, 'key' => $key, 'module_type' => 'rental', 'title' => 'Round 5',
                'mail_status' => 'disable', 'push_notification_status' => 'active', 'sms_status' => 'disable']);
        }
        StoreNotificationSetting::updateOrCreate(
            ['store_id' => $this->storeId, 'key' => 'provider_trip_notification'],
            ['mail_status' => 'inactive', 'push_notification_status' => 'active', 'sms_status' => 'inactive'],
        );
        // The customer's status pushes come from the admin's message templates.
        foreach (['trip_confirm_message' => 'Your trip {orderId} is confirmed', 'trip_cancel_message' => 'Your trip {orderId} is canceled'] as $key => $message) {
            DB::table('notification_messages')->where(['module_type' => 'rental', 'key' => $key])->delete();
            DB::table('notification_messages')->insert(['module_type' => 'rental', 'key' => $key, 'message' => $message, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        }
        NotificationGate::flush();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        NotificationGate::flush();
        parent::tearDown();
    }

    private function trip(array $overrides = [], int $quantity = 1): Trips
    {
        $id = DB::table('trips')->insertGetId($overrides + [
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'pickup_zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->customerId, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'confirmed', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'hourly', 'driven_by' => 'driver', 'quantity' => $quantity, 'scheduled' => 1,
            'schedule_at' => '2026-12-01 10:00:00', 'estimated_trip_end_time' => '2026-12-01 14:00:00',
            'created_at' => now(), 'updated_at' => now(), 'checked' => 1,
        ]);
        DB::table('trip_details')->insert([
            'trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => $quantity,
            'vehicle_details' => json_encode(['name' => 'Test sedan']), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Trips::with('trip_details')->findOrFail($id);
    }

    private function unitRow(Trips $trip, int $identityIndex, ?int $driverId = null): int
    {
        return DB::table('trip_vehicle_details')->insertGetId([
            'trip_id' => $trip->id, 'vehicle_id' => $this->vehicleId, 'trip_details_id' => $trip->trip_details->first()->id,
            'vehicle_identity_id' => $this->identityIds[$identityIndex], 'vehicle_driver_id' => $driverId,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function driver(string $name): int
    {
        return DB::table('vehicle_drivers')->insertGetId(['provider_id' => $this->storeId, 'vendor_id' => DB::table('stores')->where('id', $this->storeId)->value('vendor_id'), 'zone_id' => DB::table('stores')->where('id', $this->storeId)->value('zone_id'), 'first_name' => $name, 'last_name' => 'Drv',
            'phone' => (string) random_int(1000, 9999), 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    private function vendorHeaders(): array
    {
        return ['Authorization' => 'Bearer '.$this->vendor->auth_token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    // ---- 12. Busy drivers ----

    public function test_a_driver_on_an_overlapping_open_trip_is_hidden_and_refused(): void
    {
        $busyTrip = $this->trip();
        $driver = $this->driver('Busyzq');
        $this->unitRow($busyTrip, 0, $driver);

        $overlapping = $this->trip(['schedule_at' => '2026-12-01 12:00:00', 'estimated_trip_end_time' => '2026-12-01 16:00:00']);
        $row = $this->unitRow($overlapping, 1);
        $later = $this->trip(['schedule_at' => '2026-12-02 10:00:00', 'estimated_trip_end_time' => '2026-12-02 12:00:00']);
        $laterRow = $this->unitRow($later, 1);

        $this->assertSame([$driver], app(TripService::class)->busyDriverIds($overlapping));
        $this->assertSame([], app(TripService::class)->busyDriverIds($later));

        // Panel modals hide the busy driver on the overlapping trip only.
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $overlapping->id))->assertOk()->assertDontSee('Busyzq');
        $this->asVendor()->get(route('vendor.trip.details', $overlapping->id))->assertOk()->assertDontSee('Busyzq');
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $later->id))->assertOk()->assertSee('Busyzq');

        // Refused in the admin panel, the vendor panel and the vendor API (403 driver).
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $overlapping->id, 'driver_ids' => [$row => $driver]])->assertRedirect();
        $this->asVendor()->post(route('vendor.trip.assign.driver'), ['trip_id' => $overlapping->id, 'driver_ids' => [$row => $driver]])->assertRedirect();
        $this->putJson('/api/v1/rental/vendor/trip/assign-driver', ['trip_id' => $overlapping->id, 'driver_ids' => json_encode([$row => $driver])], $this->vendorHeaders())
            ->assertStatus(403)->assertJsonPath('errors.0.code', 'driver');
        $this->assertNull(DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));

        // A trip that doesn't overlap takes them.
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $later->id, 'driver_ids' => [$laterRow => $driver]])->assertRedirect();
        $this->assertSame($driver, (int) DB::table('trip_vehicle_details')->where('id', $laterRow)->value('vehicle_driver_id'));

        // Once the first trip is over the driver is free again.
        DB::table('trips')->where('id', $busyTrip->id)->update(['trip_status' => 'completed']);
        $this->assertSame([], app(TripService::class)->busyDriverIds($overlapping));
    }

    public function test_a_driver_already_on_the_row_can_be_saved_again_and_stays_listed(): void
    {
        $other = $this->trip();
        $driver = $this->driver('Keptzq');
        $this->unitRow($other, 0, $driver);
        // Assigned before the rule (or both trips moved since): the row keeps them.
        $trip = $this->trip(['schedule_at' => '2026-12-01 11:00:00', 'estimated_trip_end_time' => '2026-12-01 13:00:00']);
        $row = $this->unitRow($trip, 1, $driver);

        $this->assertNull(app(TripService::class)->driverAssignmentRefusal($trip, [$row => $driver]));
        $this->putJson('/api/v1/rental/vendor/trip/assign-driver', ['trip_id' => $trip->id, 'driver_ids' => json_encode([$row => $driver])], $this->vendorHeaders())
            ->assertOk();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()->assertSee('Keptzq');
    }

    // ---- 18a. Assignment ----

    public function test_the_customer_hears_about_assigned_and_swapped_units_once(): void
    {
        $trip = $this->trip();
        $service = app(TripService::class);
        $assign = fn (int $index) => $service->assignVehicles($trip, ['vehicle_id' => $this->vehicleId, 'trip_details_id' => $trip->trip_details->first()->id, 'vehicle_identity_ids' => [$this->identityIds[$index]]]);

        Queue::fake();
        $assign(0);
        $this->assertCount(1, $this->devicePushesTo('r5-customer-token'));
        $this->assertStringContainsString(translate('messages.A vehicle has been assigned to your trip #:id', ['id' => $trip->id]), json_encode($this->firebasePushes()->all()));

        Queue::fake();
        $assign(0); // same unit again: nothing new
        $this->assertCount(0, $this->devicePushesTo('r5-customer-token'));

        Queue::fake();
        $assign(1);
        $this->assertCount(1, $this->devicePushesTo('r5-customer-token'));
        $this->assertStringContainsString(translate('messages.The vehicle of your trip #:id has been changed', ['id' => $trip->id]), json_encode($this->firebasePushes()->all()));
        // Admin gets no push for it; the provider made the change.
        $this->assertSame([], $this->pushedTopics());
        $this->assertCount(0, $this->devicePushesTo('r5-vendor-token'));
    }

    public function test_the_customer_hears_about_assigned_and_swapped_drivers(): void
    {
        $trip = $this->trip();
        $row = $this->unitRow($trip, 0);
        $first = $this->driver('Firstzq');
        $second = $this->driver('Secondzq');

        Queue::fake();
        $this->actingAsRentalAdmin()->post(route('admin.rental.trip.assign.driver'), ['trip_id' => $trip->id, 'driver_ids' => [$row => $first]])->assertRedirect();
        $this->assertSame($first, (int) DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));
        $this->assertCount(1, $this->devicePushesTo('r5-customer-token'));
        $this->assertStringContainsString(translate('messages.A driver has been assigned to your trip #:id', ['id' => $trip->id]), json_encode($this->firebasePushes()->all()));

        Queue::fake();
        $this->asVendor()->post(route('vendor.trip.assign.driver'), ['trip_id' => $trip->id, 'driver_ids' => [$row => $second]])->assertRedirect();
        $this->assertSame($second, (int) DB::table('trip_vehicle_details')->where('id', $row)->value('vehicle_driver_id'));
        $this->assertCount(1, $this->devicePushesTo('r5-customer-token'));
        $this->assertStringContainsString(translate('messages.The driver of your trip #:id has been changed', ['id' => $trip->id]), json_encode($this->firebasePushes()->all()));

        Queue::fake();
        $this->putJson('/api/v1/rental/vendor/trip/assign-driver', ['trip_id' => $trip->id, 'driver_ids' => json_encode([$row => $second])], $this->vendorHeaders())->assertOk();
        $this->assertCount(0, $this->devicePushesTo('r5-customer-token'));
    }

    public function test_the_customer_switch_silences_assignment_pushes(): void
    {
        $trip = $this->trip();
        NotificationSetting::where(['type' => 'customer', 'key' => 'customer_trip_notification', 'module_type' => 'rental'])->update(['push_notification_status' => 'inactive']);
        NotificationGate::flush();

        Queue::fake();
        app(TripService::class)->assignVehicles($trip, ['vehicle_id' => $this->vehicleId, 'trip_details_id' => $trip->trip_details->first()->id, 'vehicle_identity_ids' => [$this->identityIds[0]]]);
        $this->assertCount(0, $this->devicePushesTo('r5-customer-token'));
    }

    // ---- 18b. Edit ----

    public function test_an_edit_of_a_pending_trip_pushes_the_customer(): void
    {
        $headers = ['moduleId' => (string) $this->moduleId, 'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
        $this->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'guest_id' => '9100051', 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'driven_by' => 'driver', 'rental_type' => 'one_way', 'distance' => 10, 'destination_time' => 0.5,
            'pickup_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Pickup'],
            'destination_location' => ['lat' => $this->lat, 'lng' => $this->lng, 'location_name' => 'Drop'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $headers)->assertOk();
        $this->postJson('/api/v1/rental/user/trip/trip-booking', [
            'guest_id' => '9100051', 'trip_amount' => 1, 'trip_type' => 'one_way', 'driven_by' => 'driver', 'provider_id' => $this->storeId,
            'contact_person_name' => 'Guest', 'contact_person_number' => '+8801700000051', 'contact_person_email' => 'g51@example.com',
        ], $headers)->assertCreated();
        $trip = Trips::where('user_id', 9100051)->latest('id')->firstOrFail();
        // Belongs to a registered customer with a device, so the push is visible here.
        $trip->forceFill(['is_guest' => 0, 'user_id' => $this->customerId])->save();

        $admin = Admin::forceCreate([
            'f_name' => 'R5', 'l_name' => 'Admin', 'email' => 'r5-'.Str::random(6).'@example.com',
            'password' => bcrypt('secret'), 'role_id' => 1, 'is_logged_in' => 1, 'login_remember_token' => Str::random(20),
        ]);
        $edit = fn (int $save) => $this->actingAs($admin, 'admin')
            ->withSession(['current_module' => $this->moduleId, 'login_remember_token' => $admin->login_remember_token])
            ->postJson(route('admin.rental.trip.get-calculation'), [
                'trip_id' => $trip->id, 'vehicle_ids' => [$this->vehicleId], 'quantities' => [2], 'prices' => [20],
                'quantityUpdate' => $this->vehicleId, 'update' => $save,
            ])->assertOk();

        Queue::fake();
        $edit(0); // the price preview saves nothing and tells no one
        $this->assertCount(0, $this->devicePushesTo('r5-customer-token'));

        Queue::fake();
        $edit(1);
        $this->assertCount(1, $this->devicePushesTo('r5-customer-token'));
        $this->assertStringContainsString(translate('messages.Your trip #:id has been updated. Please check the new details.', ['id' => $trip->id]), json_encode($this->firebasePushes()->all()));
        $this->assertCount(0, $this->devicePushesTo('r5-vendor-token'));
    }

    // ---- 18c / 18d. Status ----

    public function test_a_customer_cancel_pushes_the_provider_and_both_carry_the_reason(): void
    {
        $trip = $this->trip(['trip_status' => 'pending']);
        Queue::fake();

        app(TripService::class)->cancel($trip, 'Plans changed');

        $vendorPushes = $this->devicePushesTo('r5-vendor-token');
        $this->assertCount(1, $vendorPushes);
        $this->assertStringContainsString((translate('messages.Trip #:id has been canceled by the customer', ['id' => $trip->id])), json_encode($vendorPushes[0]->payload));
        $this->assertStringContainsString('Plans changed', json_encode($vendorPushes[0]->payload));
        $this->assertContains("store_panel_{$this->storeId}_message", $this->pushedTopics());
        $this->assertNotContains('admin_message', $this->pushedTopics());

        $customerPushes = $this->devicePushesTo('r5-customer-token');
        $this->assertCount(1, $customerPushes);
        $this->assertStringContainsString('Plans changed', json_encode($customerPushes[0]->payload));
    }

    public function test_an_admin_status_change_pushes_the_provider_but_its_own_does_not(): void
    {
        $trip = $this->trip(['trip_status' => 'pending']);

        Queue::fake();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.status', [$trip->id, 'confirmed']))->assertRedirect();
        $this->assertSame('confirmed', $trip->fresh()->trip_status);
        $this->assertCount(1, $this->devicePushesTo('r5-vendor-token'));
        $this->assertStringContainsString((translate('messages.The admin changed trip #:id status to :status', ['id' => $trip->id, 'status' => translate('messages.confirmed')])), json_encode($this->firebasePushes()->all()));

        // The provider's own change (vendor API): the customer hears, the provider doesn't.
        DB::table('trip_cancel_reasons')->insert(['reason' => 'No car r5', 'user_type' => \Modules\Rental\Entities\TripCancelReason::PROVIDER, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Queue::fake();
        $this->getJson('/api/v1/rental/vendor/trip/status?'.http_build_query(['trip_id' => $trip->id, 'trip_status' => 'canceled', 'cancellation_reason' => 'No car r5']), $this->vendorHeaders())->assertOk();
        $this->assertSame('canceled', $trip->fresh()->trip_status);
        $this->assertCount(0, $this->devicePushesTo('r5-vendor-token'));
        $this->assertStringContainsString('No car r5', json_encode($this->devicePushesTo('r5-customer-token')));

        // Admin deny with a reason: the provider and the customer get it with the reason.
        $pending = $this->trip(['trip_status' => 'pending']);
        $reason = DB::table('trip_cancel_reasons')->insertGetId(['reason' => 'Out of service area r5', 'user_type' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Queue::fake();
        $this->actingAsRentalAdmin()->get(route('admin.rental.trip.status', [$pending->id, 'canceled']).'?cancellation_reason='.urlencode('Out of service area r5'))->assertRedirect();
        $this->assertSame('canceled', $pending->fresh()->trip_status);
        $this->assertStringContainsString('Out of service area r5', json_encode($this->devicePushesTo('r5-vendor-token')));
        $this->assertStringContainsString((translate('messages.Trip #:id has been canceled by the admin', ['id' => $pending->id])), json_encode($this->devicePushesTo('r5-vendor-token')));
        $this->assertStringContainsString('Out of service area r5', json_encode($this->devicePushesTo('r5-customer-token')));
        $this->assertNotContains('admin_message', $this->pushedTopics());
        $this->assertNotNull($reason);
    }
}
