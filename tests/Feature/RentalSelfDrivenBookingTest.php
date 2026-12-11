<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Charges plan, step 5: self-driven opens with the admin's switch (C-D24). A signed-in customer
 * with documents books it end to end: the customer's pickup point finds providers serving it, the
 * trip starts at the provider's location (C-D25), deposit per vehicle, the documents kept on the
 * trip; the switch off, missing documents, or a provider not serving the point refuse it.
 */
class RentalSelfDrivenBookingTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake(config('filesystems.default'));
        $this->buildRentalFixtures();

        // The provider offers self-driven hourly; the car asks a $100 deposit.
        DB::table('store_configs')->updateOrInsert(['store_id' => $this->storeId], [
            'rental_self_driven_status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('stores')->where('id', $this->storeId)->update(['address' => 'Provider garage']);
        DB::table('vehicles')->where('id', $this->vehicleId)->update(['security_deposit_status' => 1, 'security_deposit' => 100]);
        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 1, 'types' => ['national_id', 'passport']]])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();

        $this->user = User::forceCreate([
            'f_name' => 'Self', 'l_name' => 'Driver', 'phone' => '+88019'.random_int(10000000, 99999999),
            'email' => 'self-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
        ]);
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId,
            'zoneId' => json_encode([$this->zoneId]), 'Accept' => 'application/json'];
    }

    private function uploadDocuments(): void
    {
        foreach (['driving_license', 'national_id'] as $type) {
            $this->actingAs($this->user, 'api')->post('/api/v1/rental/user/documents', [
                'type' => $type, 'number' => 'N-'.$type, 'expiry_date' => now()->addYear()->toDateString(),
                'images' => [UploadedFile::fake()->image('f.jpg'), UploadedFile::fake()->image('b.jpg')],
            ], $this->headers())->assertOk();
        }
    }

    private function addToCart(int $quantity = 2)
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/cart/add-to-cart', [
            'vehicle_id' => $this->vehicleId, 'quantity' => $quantity, 'driven_by' => 'self', 'rental_type' => 'hourly', 'duration' => 2,
            // The customer's own point: self-driven replaces it with the provider's location.
            'pickup_location' => ['lat' => $this->lat + 0.0001, 'lng' => $this->lng + 0.0001, 'location_name' => 'Customer home'],
            'pickup_time' => now()->addHour()->format('Y-m-d H:i:s'),
        ], $this->headers());
    }

    private function book()
    {
        return $this->actingAs($this->user, 'api')->postJson('/api/v1/rental/user/trip/trip-booking', [
            'trip_amount' => 1, 'trip_type' => 'hourly', 'driven_by' => 'self', 'provider_id' => $this->storeId, 'scheduled' => 0,
            'contact_person_name' => 'Self', 'contact_person_number' => '+8801700000009', 'contact_person_email' => 'self@example.com',
        ], $this->headers());
    }

    public function test_a_customer_with_documents_books_a_self_driven_trip(): void
    {
        $this->uploadDocuments();

        $cart = $this->addToCart()->assertOk()->json('content');
        $this->assertSame('Customer home', $cart['user_data']['pickup_location']['location_name'], 'the customer\'s point stays the search point');
        $this->assertSame('Provider garage', $cart['charges']['pickup_location']['location_name'], 'the trip starts at the provider');
        $this->assertEqualsWithDelta(200.0, $cart['charges']['security_deposit'], 0.001, '$100 × 2 vehicles');

        $this->book()->assertCreated();

        $trip = DB::table('trips')->where('user_id', $this->user->id)->latest('id')->first();
        $this->assertSame('self', $trip->driven_by);
        $deposit = DB::table('trip_deposits')->where('trip_id', $trip->id)->first();
        $this->assertSame('unpaid', $deposit->status);
        $this->assertEqualsWithDelta(200.0, (float) $deposit->amount, 0.001);
        $this->assertSame('unpaid', $trip->payment_status, 'no fare is taken at booking');
        $this->assertSame('Provider garage', json_decode($trip->pickup_location, true)['location_name']);
        $this->assertCount(2, json_decode($trip->customer_document_ids, true));
    }

    public function test_self_driven_needs_documents(): void
    {
        // The document check runs at booking, not when adding to cart.
        $this->addToCart(1)->assertOk();

        $this->book()->assertStatus(403)->assertJsonPath('errors.0.code', 'documents');
    }

    public function test_the_admin_switch_closes_self_driven_booking(): void
    {
        $this->uploadDocuments();
        DB::table('business_settings')->where('key', 'rental_self_driven')
            ->update(['value' => json_encode(['status' => 0, 'types' => RentalTripTypes::SELF_TYPES])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        RentalTripTypes::forget();

        $this->addToCart(1)->assertStatus(403);
        $this->assertFalse($this->getJson('/api/v1/config', ['Accept' => 'application/json'])->json('content.rental_trip_types.self_driven.bookable')
            ?? $this->getJson('/api/v1/config', ['Accept' => 'application/json'])->json('rental_trip_types.self_driven.bookable'));
    }

    public function test_a_provider_that_does_not_serve_the_pickup_point_is_refused(): void
    {
        $this->uploadDocuments();
        $this->addToCart(1)->assertOk();
        DB::table('stores')->where('id', $this->storeId)->update(['pickup_zone_id' => json_encode(['999999'])]);

        $this->book()->assertStatus(403)->assertJsonPath('errors.0.code', 'Zone');
    }
}
