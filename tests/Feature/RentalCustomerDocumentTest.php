<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Services\Trip\RentalCustomerDocumentService;
use Modules\Rental\Services\Trip\TripService;
use Modules\Rental\Support\RentalTripTypes;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Charges plan, step 4: a customer's driving licence and identity documents for self-driven trips —
 * uploaded through the API, required at booking, approved when a provider confirms the trip
 * (carrying over until expiry or replacement), and Deny = cancel with a reason.
 */
class RentalCustomerDocumentTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private User $user;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake(config('filesystems.default'));
        $this->buildRentalFixtures();

        DB::table('business_settings')->updateOrInsert(['key' => 'rental_self_driven_documents'],
            ['value' => json_encode(['driving_license' => 1, 'identity' => ['status' => 1, 'types' => ['national_id', 'passport']]])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();

        $this->user = User::forceCreate([
            'f_name' => 'Doc', 'l_name' => 'User', 'phone' => '+88018'.random_int(10000000, 99999999),
            'email' => 'docs-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'),
        ]);

        $vendorId = (int) DB::table('stores')->where('id', $this->storeId)->value('vendor_id');
        $this->token = Str::random(40);
        DB::table('vendors')->where('id', $vendorId)->update(['auth_token' => $this->token, 'status' => 1]);

        if (! DB::table('admins')->where('role_id', 1)->exists()) {
            \App\Models\Admin::forceCreate(['f_name' => 'Super', 'l_name' => 'Admin', 'email' => 'docs-'.Str::random(6).'@example.com',
                'password' => bcrypt('secret'), 'role_id' => 1]);
        }
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function upload(string $type, array $overrides = [])
    {
        return $this->actingAs($this->user, 'api')->post('/api/v1/rental/user/documents', $overrides + [
            'type' => $type, 'number' => 'N-'.$type, 'expiry_date' => now()->addYear()->toDateString(),
            'images' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')],
        ], $this->customerHeaders());
    }

    /** The guest-or-user middleware looks for an Authorization header before reading the user. */
    private function customerHeaders(): array
    {
        return ['Authorization' => 'Bearer test', 'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    private function selfTrip(string $status = 'pending'): Trips
    {
        $id = DB::table('trips')->insertGetId([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->user->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => $status, 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => 'day_wise', 'driven_by' => 'self', 'quantity' => 1,
            'schedule_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Trips::findOrFail($id);
    }

    private function headers(): array
    {
        return ['Authorization' => 'Bearer '.$this->token, 'vendorType' => 'owner', 'storeId' => (string) $this->storeId,
            'moduleId' => (string) $this->moduleId, 'Accept' => 'application/json'];
    }

    public function test_the_customer_uploads_documents_and_sees_what_is_missing(): void
    {
        $this->actingAs($this->user, 'api')->getJson('/api/v1/rental/user/documents', $this->customerHeaders())
            ->assertOk()->assertJsonPath('content.ready', false)->assertJsonPath('content.missing', ['driving_license', 'identity']);

        $this->upload('driving_license')->assertOk()->assertJsonPath('content.missing', ['identity']);

        // One file is enough (a passport has one page), pdf allowed; none, or more than four, is refused.
        $content = $this->upload('passport', ['images' => [UploadedFile::fake()->create('passport.pdf', 300, 'application/pdf')]])->assertOk()->json('content');
        $this->assertTrue($content['ready']);
        $passport = collect($content['documents'])->firstWhere('type', 'passport');
        $this->assertSame('pending', $passport['status']);
        $this->assertSame('pdf', $passport['images'][0]['type']);

        $this->upload('national_id', ['images' => []])->assertStatus(422);
        $this->upload('national_id', ['images' => array_fill(0, 5, UploadedFile::fake()->image('x.jpg'))])->assertStatus(422);
        $this->upload('national_id', ['images' => [UploadedFile::fake()->create('big.jpg', 3000, 'image/jpeg')]])->assertStatus(422);
        $this->upload('national_id', ['expiry_date' => now()->subDay()->toDateString()])->assertStatus(422);
    }

    public function test_an_update_keeps_the_files_the_customer_keeps(): void
    {
        $files = collect($this->upload('driving_license')->assertOk()->json('content.documents'))->firstWhere('type', 'driving_license')['images'];
        $this->assertCount(2, $files);

        // Keep the first, drop the second, add two: three files.
        $updated = collect($this->upload('driving_license', [
            'keep_images' => [$files[0]['name'], 'not-mine.png'],
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')],
        ])->assertOk()->json('content.documents'))->firstWhere('type', 'driving_license')['images'];
        $this->assertCount(3, $updated);
        $this->assertSame($files[0]['name'], $updated[0]['name']);
        $this->assertNotContains($files[1]['name'], array_column($updated, 'name'));

        // Keeping three and adding two would be five.
        $this->upload('driving_license', ['keep_images' => array_column($updated, 'name'),
            'images' => [UploadedFile::fake()->image('c.jpg'), UploadedFile::fake()->image('d.jpg')]])->assertStatus(422);
        // Only keeping is a valid update (number / expiry change).
        $this->upload('driving_license', ['keep_images' => array_column($updated, 'name'), 'images' => [], 'number' => 'DL-2'])->assertOk();
    }

    public function test_self_driven_booking_needs_valid_documents_and_a_signed_in_customer(): void
    {
        $service = app(TripService::class);

        $this->assertSame('documents', $service->selfDrivenDocumentsRefusal(['is_guest' => 1, 'user_id' => 5])['code']);
        $this->assertSame('documents', $service->selfDrivenDocumentsRefusal(['is_guest' => 0, 'user_id' => $this->user->id])['code']);

        $this->upload('driving_license');
        $this->upload('national_id');
        $this->assertNull($service->selfDrivenDocumentsRefusal(['is_guest' => 0, 'user_id' => $this->user->id]));

        DB::table('rental_customer_documents')->where(['user_id' => $this->user->id, 'type' => 'driving_license'])
            ->update(['expiry_date' => now()->subDay()->toDateString()]);
        $this->assertStringContainsString('Driving license', $service->selfDrivenDocumentsRefusal(['is_guest' => 0, 'user_id' => $this->user->id])['message']);
    }

    /**
     * A document that is on file but has expired must read as "renew" to the customer, not as
     * "you never uploaded this" — the two are indistinguishable from `missing` alone otherwise.
     */
    public function test_an_expired_document_is_told_apart_from_a_missing_one(): void
    {
        $documents = app(RentalCustomerDocumentService::class);
        $service = app(TripService::class);

        $this->upload('driving_license');
        $this->upload('national_id');

        // Both on file and valid: nothing missing, nothing expired.
        $readiness = $documents->readiness($this->user->id);
        $this->assertTrue($readiness['ready']);
        $this->assertSame([], $readiness['expired']);

        DB::table('rental_customer_documents')->where(['user_id' => $this->user->id, 'type' => 'driving_license'])
            ->update(['expiry_date' => now()->subDay()->toDateString()]);

        $readiness = $documents->readiness($this->user->id);
        $this->assertSame(['driving_license'], $readiness['missing']);
        $this->assertSame(['driving_license'], $readiness['expired']);

        $message = $service->selfDrivenDocumentsRefusal(['is_guest' => 0, 'user_id' => $this->user->id])['message'];
        $this->assertStringContainsStringIgnoringCase('has expired', $message);
        $this->assertStringNotContainsStringIgnoringCase('upload a valid', $message);

        // The documents endpoint surfaces the same distinction to the app.
        $this->actingAs($this->user, 'api')->getJson('/api/v1/rental/user/documents', $this->customerHeaders())
            ->assertOk()->assertJsonPath('content.missing', ['driving_license'])->assertJsonPath('content.expired', ['driving_license']);

        // A type that was genuinely never uploaded still reads as "upload", not "renew".
        DB::table('rental_customer_documents')->where(['user_id' => $this->user->id, 'type' => 'national_id'])->delete();
        $readiness = $documents->readiness($this->user->id);
        $this->assertSame(['driving_license', 'identity'], $readiness['missing']);
        $this->assertSame(['driving_license'], $readiness['expired']);

        $message = $documents->missingMessage($readiness['missing'], $readiness['expired']);
        $this->assertStringContainsStringIgnoringCase('upload a valid', $message);
        $this->assertStringContainsString('Identity document', $message);
        $this->assertStringContainsString('Driving license', $message);
        $this->assertStringContainsStringIgnoringCase('has expired', $message);
    }

    public function test_confirming_a_trip_approves_the_documents_and_the_approval_carries_over(): void
    {
        $this->upload('driving_license');
        $this->upload('national_id');
        $trip = $this->selfTrip();

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=confirmed', $this->headers())->assertOk();

        $this->assertSame(2, DB::table('rental_customer_documents')->where(['user_id' => $this->user->id, 'status' => 'approved', 'approved_by' => 'vendor'])->count());

        // A later trip finds them approved already; replacing one needs approval again.
        $readiness = app(RentalCustomerDocumentService::class)->readiness($this->user->id);
        $this->assertTrue($readiness['ready']);
        $this->upload('driving_license');
        $this->assertSame('pending', DB::table('rental_customer_documents')->where(['user_id' => $this->user->id, 'type' => 'driving_license'])->value('status'));
    }

    public function test_a_trip_cannot_be_confirmed_without_valid_documents(): void
    {
        $trip = $this->selfTrip();

        $this->getJson('/api/v1/rental/vendor/trip/status?trip_id='.$trip->id.'&trip_status=confirmed', $this->headers())
            ->assertStatus(403)->assertJsonFragment(['code' => 'documents']);
        $this->assertSame('pending', $trip->fresh()->trip_status);
    }

    public function test_deny_cancels_with_the_reason_and_note_and_the_page_shows_the_documents(): void
    {
        $this->upload('driving_license');
        $this->upload('national_id');
        $trip = $this->selfTrip();
        DB::table('trips')->where('id', $trip->id)->update([
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
            'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
        ]);
        $admin = \App\Models\Admin::where('role_id', 1)->first();

        $this->actingAsRentalAdmin($admin)->get(route('admin.rental.trip.details', $trip->id))
            ->assertOk()->assertSee('View required documents')->assertSee('Necessary identity document')->assertSee('N-driving_license')->assertSee('tripDenyModal', false);

        // A panel cancel takes one of the admin's active reasons.
        DB::table('trip_cancel_reasons')->insert(['reason' => 'Licence unclear', 'user_type' => 'admin', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAsRentalAdmin($admin)->post(route('admin.rental.trip.status', ['id' => $trip->id, 'status' => 'canceled']),
            ['cancellation_reason' => 'Licence unclear', 'cancellation_note' => 'Please re-upload'])->assertRedirect();

        $trip->refresh();
        $this->assertSame('canceled', $trip->trip_status);
        $this->assertSame('Licence unclear', $trip->cancellation_reason);
        $this->assertSame('Please re-upload', $trip->cancellation_note);
        $this->actingAsRentalAdmin($admin)->get(route('admin.rental.trip.details', $trip->id))->assertOk()->assertSee('Cancel note')->assertSee('Please re-upload');

        $documents = $this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, $this->headers())->assertOk()->json('content.customer_documents');
        $this->assertCount(2, $documents);
    }

    public function test_admin_customer_page_shows_documents_only_when_uploaded(): void
    {
        $admin = \App\Models\Admin::where('role_id', 1)->first();
        $page = fn () => $this->actingAsRentalAdmin($admin)
            ->get(route('admin.users.customer.rental.view', ['module' => true, 'user_id' => $this->user->id]));

        $page()->assertOk()->assertDontSee('Necessary identity document');

        $this->upload('driving_license');
        $page()->assertOk()->assertSee('Necessary identity document')->assertSee('N-driving_license')->assertSee('Not reviewed');

        // Replaced from the app: the page shows the new file and number.
        $this->upload('driving_license', ['number' => 'DL-NEW']);
        $page()->assertOk()->assertSee('DL-NEW')->assertDontSee('N-driving_license');
    }

    public function test_trip_pages_show_documents_only_when_the_trip_needed_them(): void
    {
        $this->upload('driving_license');
        $this->upload('national_id');
        $trip = $this->selfTrip();
        DB::table('trips')->where('id', $trip->id)->update([
            'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
            'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
            'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
        ]);
        $admin = \App\Models\Admin::where('role_id', 1)->first();
        $page = fn () => $this->actingAsRentalAdmin($admin)->get(route('admin.rental.trip.details', $trip->id));

        $page()->assertOk()->assertSee('View required documents');

        // Replaced from the app: the trip shows the current file.
        $this->upload('driving_license', ['number' => 'DL-NEW']);
        $page()->assertOk()->assertSee('DL-NEW');

        // A driver-driven trip, or a self-driven one when nothing is required and none was used: no section.
        DB::table('trips')->where('id', $trip->id)->update(['driven_by' => 'driver']);
        $page()->assertOk()->assertDontSee('View required documents');

        DB::table('trips')->where('id', $trip->id)->update(['driven_by' => 'self', 'customer_document_ids' => null]);
        DB::table('business_settings')->where('key', 'rental_self_driven_documents')
            ->update(['value' => json_encode(['driving_license' => 0, 'identity' => ['status' => 0, 'types' => []]])]);
        \App\CentralLogics\Helpers::clearBusinessSettingsCache();
        $page()->assertOk()->assertDontSee('View required documents');
        $this->assertNull($this->getJson('/api/v1/rental/vendor/trip/details?trip_id='.$trip->id, $this->headers())->json('content.customer_documents'));
    }

    public function test_the_customer_trip_list_reads_documents_and_zones_once_per_page(): void
    {
        $this->upload('driving_license');
        $this->upload('national_id');
        $ids = DB::table('rental_customer_documents')->where('user_id', $this->user->id)->pluck('id')->all();

        foreach ([$ids, null, null] as $documentIds) {
            $trip = $this->selfTrip('canceled');
            DB::table('trips')->where('id', $trip->id)->update([
                'customer_document_ids' => $documentIds ? json_encode($documentIds) : null,
                'user_info' => json_encode(['contact_person_name' => 'A', 'contact_person_number' => '1', 'contact_person_email' => 'a@b.c']),
                'pickup_location' => json_encode(['location_name' => 'A', 'lat' => '23.8', 'lng' => '90.4']),
                'destination_location' => json_encode(['location_name' => 'B', 'lat' => '23.9', 'lng' => '90.5']),
            ]);
            // A held deposit on a canceled trip is claimable, so its row asks for the zone's switches.
            DB::table('trip_deposits')->insert(['trip_id' => $trip->id, 'user_id' => $this->user->id, 'provider_id' => $this->storeId,
                'amount' => 100, 'status' => 'paid', 'created_at' => now(), 'updated_at' => now()]);
        }

        $trips = app(TripService::class)->getCustomerList(['user_id' => $this->user->id, 'is_guest' => 0]);

        DB::flushQueryLog();
        DB::enableQueryLog();
        $rows = \Modules\Rental\Http\Resources\Customer\Trip\TripResource::collection($trips->getCollection())->resolve();
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertCount(3, $rows);
        foreach ($rows as $row) {
            $this->assertCount(2, $row['customer_documents']);
            $this->assertNotNull($row['deposit']['claim_options']);
        }
        $this->assertFalse($queries->contains(fn ($sql) => str_contains($sql, 'rental_customer_documents')), $queries->implode("\n"));
        $this->assertFalse($queries->contains(fn ($sql) => preg_match('/from [`"]?zones[`"]?/', $sql)), $queries->implode("\n"));
    }
}
