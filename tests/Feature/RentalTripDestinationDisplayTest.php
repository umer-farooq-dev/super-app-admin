<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vendor;
use DOMDocument;
use DOMNodeList;
use DOMXPath;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Rental\Entities\Trips;
use Modules\Rental\Support\RentalTripTypes;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsRentalFixtures;
use Tests\TestCase;

/**
 * Trip details pages, admin and vendor panel: the destination row is drawn only when the trip has
 * a named destination (A10), and the vendor's fare note keeps a gap under the status dropdown (V5).
 * Markup checks only; the overlap itself (AC8b) is a manual browser check.
 */
class RentalTripDestinationDisplayTest extends TestCase
{
    use BuildsRentalFixtures;
    use DatabaseTransactions;

    private const DESTINATION_ICON = 'tio-navigate-outlined rotate-45 d-inline-block';

    private User $user;

    private Vendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildRentalFixtures();

        $this->user = User::forceCreate([
            'f_name' => 'Dest', 'l_name' => 'Display', 'phone' => '+88017'.random_int(10000000, 99999999),
            'email' => 'dest-display-'.Str::random(6).'@example.com', 'password' => bcrypt('secret'), 'status' => 1,
        ]);

        $this->vendor = Vendor::findOrFail(DB::table('stores')->where('id', $this->storeId)->value('vendor_id'));
        $this->vendor->forceFill(['login_remember_token' => Str::random(20), 'status' => 1])->save();
    }

    protected function tearDown(): void
    {
        RentalTripTypes::forget();
        parent::tearDown();
    }

    private function asVendor(): self
    {
        return $this->actingAs($this->vendor, 'vendor')->withSession([
            'login_remember_token' => $this->vendor->login_remember_token,
            'vendor_store_id' => $this->storeId,
        ]);
    }

    /** @param array<string, mixed>|null $destination null stores SQL NULL */
    private function trip(?array $destination, array $attributes = []): Trips
    {
        $drivenBy = $attributes['driven_by'] ?? 'driver';
        $type = $attributes['trip_type'] ?? 'hourly';
        $start = now()->addDay()->setTime(10, 0);
        $id = DB::table('trips')->insertGetId(array_merge([
            'provider_id' => $this->storeId, 'zone_id' => $this->zoneId, 'module_id' => $this->moduleId,
            'user_id' => $this->user->id, 'is_guest' => 0, 'trip_amount' => 100, 'tax_amount' => 0,
            'trip_status' => 'pending', 'payment_status' => 'unpaid', 'payment_method' => 'cash_payment',
            'trip_type' => $type, 'driven_by' => $drivenBy, 'quantity' => 1, 'estimated_hours' => 2,
            'schedule_at' => $start, 'estimated_trip_end_time' => $start->copy()->addHours(2),
            'created_at' => now(), 'updated_at' => now(),
            'user_info' => json_encode(['contact_person_name' => 'Dest', 'contact_person_number' => '1', 'contact_person_email' => 'd@x.y']),
            'pickup_location' => json_encode(['location_name' => 'Garage', 'lat' => (string) $this->lat, 'lng' => (string) $this->lng]),
            'destination_location' => $destination === null ? null : json_encode($destination),
        ], $attributes));
        DB::table('trip_details')->insert(['trip_id' => $id, 'vehicle_id' => $this->vehicleId, 'quantity' => 1,
            'price' => 100, 'calculated_price' => 100, 'original_price' => 100,
            'rental_type' => $type, 'driven_by' => $drivenBy, 'tax_status' => 'excluded', 'tax_percentage' => 0,
            'vehicle_details' => json_encode(['name' => 'Test sedan', 'hourly_price' => 100]), 'created_at' => now(), 'updated_at' => now()]);

        return Trips::findOrFail($id);
    }

    private function named(string $name = 'Test Destination X'): array
    {
        return ['location_name' => $name, 'lat' => '23.7', 'lng' => '90.4'];
    }

    private function adminHtml(Trips $trip): string
    {
        return $this->actingAsRentalAdmin()->get(route('admin.rental.trip.details', $trip->id))->assertOk()->getContent();
    }

    private function vendorHtml(Trips $trip): string
    {
        return $this->asVendor()->get(route('vendor.trip.details', $trip->id))->assertOk()->getContent();
    }

    /** Elements whose class list holds every given class token. */
    private function elements(string $html, string ...$classes): DOMNodeList
    {
        $dom = new DOMDocument;
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8"?>'.$html);
        libxml_clear_errors();

        $conditions = array_map(fn ($c) => "contains(concat(' ', normalize-space(@class), ' '), ' {$c} ')", $classes);

        return (new DOMXPath($dom))->query('//*['.implode(' and ', $conditions).']');
    }

    private function assertNoElement(string $html, string $class, string $message = ''): void
    {
        $this->assertSame(0, $this->elements($html, $class)->length, $message ?: "Unexpected .{$class} element");
    }

    // Admin: A10

    /** AC1 */
    public function test_admin_hides_destination_when_null(): void
    {
        $html = $this->adminHtml($this->trip(null));

        $this->assertNoElement($html, 'trip-route-destination');
        $this->assertStringNotContainsString(self::DESTINATION_ICON, $html);
    }

    /** AC2 */
    public function test_admin_hides_destination_when_name_empty(): void
    {
        $html = $this->adminHtml($this->trip(['location_name' => '', 'lat' => '23.7', 'lng' => '90.4']));

        $this->assertNoElement($html, 'trip-route-destination');
        $this->assertStringNotContainsString(self::DESTINATION_ICON, $html);
    }

    /** AC3 */
    public function test_admin_hides_destination_when_name_blank(): void
    {
        $html = $this->adminHtml($this->trip($this->named('   ')));

        $this->assertNoElement($html, 'trip-route-destination');
        $this->assertStringNotContainsString(self::DESTINATION_ICON, $html);
    }

    /** AC4 */
    public function test_admin_shows_destination_when_named(): void
    {
        $html = $this->adminHtml($this->trip($this->named(), ['trip_type' => 'one_way']));

        $rows = $this->elements($html, 'trip-route-destination');
        $this->assertGreaterThanOrEqual(1, $rows->length, 'Named destination row is missing');
        $this->assertStringContainsString('Test Destination X', $rows->item(0)->textContent);
        $this->assertStringContainsString(self::DESTINATION_ICON, $html);
    }

    /** A time-based trip (hourly/day wise/monthly) never has a destination leg, even if the draft
     *  left a stale destination_location (e.g. copied from pickup) with a real name on it. */
    public function test_admin_hides_destination_for_a_time_based_trip_even_when_named(): void
    {
        $html = $this->adminHtml($this->trip($this->named(), ['trip_type' => 'hourly']));

        $this->assertNoElement($html, 'trip-route-destination');
        $this->assertStringNotContainsString(self::DESTINATION_ICON, $html);
    }

    // Vendor: A10

    public static function missingDestinations(): array
    {
        return [
            'null' => [null],
            'empty name' => [['location_name' => '', 'lat' => '23.7', 'lng' => '90.4']],
            'blank name' => [['location_name' => '   ', 'lat' => '23.7', 'lng' => '90.4']],
        ];
    }

    /** AC5 */
    #[DataProvider('missingDestinations')]
    public function test_vendor_hides_destination_when_missing(?array $destination): void
    {
        $html = $this->vendorHtml($this->trip($destination));

        $this->assertNoElement($html, 'tdv-route__stop--drop');
        $this->assertGreaterThanOrEqual(1, $this->elements($html, 'tdv-route__stop--pickup')->length, 'Pickup stop must stay');
    }

    /** AC6 */
    public function test_vendor_shows_destination_when_named(): void
    {
        $html = $this->vendorHtml($this->trip($this->named(), ['trip_type' => 'one_way']));

        $drops = $this->elements($html, 'tdv-route__stop--drop');
        $this->assertGreaterThanOrEqual(1, $drops->length, 'Named drop stop is missing');
        $this->assertStringContainsString('Test Destination X', $drops->item(0)->textContent);
    }

    /** Same rule on the vendor panel: a time-based trip's stale destination_location must not
     *  surface as a drop stop. */
    public function test_vendor_hides_destination_for_a_time_based_trip_even_when_named(): void
    {
        $html = $this->vendorHtml($this->trip($this->named(), ['trip_type' => 'hourly']));

        $this->assertNoElement($html, 'tdv-route__stop--drop');
    }

    // Self-driven

    /** AC7 */
    public function test_self_driven_shows_store_location_only(): void
    {
        $trip = $this->trip(null, ['driven_by' => 'self', 'trip_type' => 'day_wise']);

        $admin = $this->adminHtml($trip);
        $this->assertStringContainsString('Store location', $admin);
        $this->assertNoElement($admin, 'trip-route-destination');

        $vendor = $this->vendorHtml($trip);
        $this->assertStringContainsString('Provider location', $vendor);
        $this->assertNoElement($vendor, 'tdv-route__stop--drop');
    }

    // Vendor: V5

    /** AC8 */
    public function test_vendor_fare_note_has_top_gap(): void
    {
        $html = $this->vendorHtml($this->trip(null, ['trip_status' => 'pending', 'payment_status' => 'unpaid']));

        $notes = [];
        foreach ($this->elements($html, 'odv-note') as $note) {
            if (str_contains($note->textContent, 'The customer pays the fare after the trip ends.')) {
                $notes[] = $note;
            }
        }
        $this->assertNotEmpty($notes, 'Fare note is missing on a pending, unpaid driver-driven trip');

        // The innermost wrapper that carries the note text is the note itself.
        $classes = preg_split('/\s+/', trim((string) end($notes)->getAttribute('class')));
        foreach (['odv-note', 'odv-note--info', 'mt-3', 'mb-3'] as $expected) {
            $this->assertContains($expected, $classes, "Fare note lacks class {$expected}");
        }
    }
}
